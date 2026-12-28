/**
 * Nas UI: the behaviour shared by every Nas admin screen (AdminTheme).
 *
 *   1. Light / Dark switch: flips the page at once, then saves the choice
 *      for this user (the next page load prints it server-side).
 *   2. Copy buttons ([data-nas-copy]).
 *   3. Colour fields ([data-nas-color]): the WordPress colour picker, when
 *      the page loaded it; a change fires a bubbling `nas:colorchange` event.
 *   4. Live preview frames ([data-nas-preview], EditScreen::preview_frame()):
 *      sized to their content, reloaded on Refresh or a `nas:preview-refresh`
 *      event dispatched on the document.
 *   5. Sliders ([data-nas-range], EditorFields::range()): the value shown next to them.
 *   6. Image address fields ([data-nas-media-url], EditorFields::image_url()): filled
 *      from the media library, then a bubbling `change` event on the field.
 *
 * Vanilla JS, no dependencies (jQuery only for WordPress's colour picker).
 */
( function () {
	'use strict';

	var config = window.shiftctrlnasUi || {};

	/* ── 1. Light / Dark ─────────────────────────────── */
	function setTheme( theme ) {
		document.body.classList.toggle( 'nas-ui--dark', theme === 'dark' );
		document.querySelectorAll( '[data-nas-theme]' ).forEach( function ( btn ) {
			btn.setAttribute( 'aria-pressed', btn.getAttribute( 'data-nas-theme' ) === theme ? 'true' : 'false' );
		} );

		var body = new FormData();
		body.append( 'action', config.action );
		body.append( 'nonce', config.nonce );
		body.append( 'theme', theme );
		fetch( config.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } );
	}

	/* ── 4. Live preview frames ──────────────────────── */
	function fitFrame( frame ) {
		var doc = frame.contentDocument;
		if ( !doc || !doc.body ) {
			return;
		}
		var style = doc.defaultView.getComputedStyle( doc.body );
		frame.style.height = Math.ceil( doc.body.getBoundingClientRect().height
			+ parseFloat( style.marginTop ) + parseFloat( style.marginBottom ) ) + 'px';
	}

	function watchFrame( frame ) {
		var observe = function () {
			fitFrame( frame );
			var win = frame.contentWindow;
			if ( win && win.ResizeObserver && frame.contentDocument.body ) {
				new win.ResizeObserver( function () { fitFrame( frame ); } ).observe( frame.contentDocument.body );
			}
		};
		frame.addEventListener( 'load', observe );
		if ( frame.contentDocument && frame.contentDocument.readyState === 'complete' && frame.contentDocument.body ) {
			observe();
		}
	}

	function reloadFrames() {
		document.querySelectorAll( '[data-nas-preview]' ).forEach( function ( frame ) {
			frame.contentWindow.location.reload();
		} );
	}

	document.addEventListener( 'nas:preview-refresh', reloadFrames );

	/* ── 5. Sliders ([data-nas-range]): show the value ── */
	document.addEventListener( 'input', function ( e ) {
		var range = e.target.closest( '[data-nas-range]' );
		var output = range && range.parentNode.querySelector( 'output' );
		if ( output ) {
			output.textContent = range.value + ( range.getAttribute( 'data-unit' ) || '' );
		}
	} );

	/* ── Clicks: theme, copy, preview refresh ────────── */
	document.addEventListener( 'click', function ( e ) {
		var themeBtn = e.target.closest( '[data-nas-theme]' );
		if ( themeBtn ) {
			if ( themeBtn.getAttribute( 'aria-pressed' ) !== 'true' ) {
				setTheme( themeBtn.getAttribute( 'data-nas-theme' ) );
			}
			return;
		}

		/* ── 2. Copy ─────────────────────────────────── */
		var copyBtn = e.target.closest( '[data-nas-copy]' );
		if ( copyBtn && navigator.clipboard ) {
			var label = copyBtn.textContent;
			navigator.clipboard.writeText( copyBtn.getAttribute( 'data-nas-copy' ) ).then( function () {
				copyBtn.textContent = config.copied || label;
				setTimeout( function () { copyBtn.textContent = label; }, 1500 );
			} );
			return;
		}

		if ( e.target.closest( '[data-nas-preview-refresh]' ) ) {
			reloadFrames();
			return;
		}

		/* ── 6. Image address from the media library ─── */
		var mediaBtn = e.target.closest( '[data-nas-media-url]' );
		if ( mediaBtn && window.wp && wp.media ) {
			e.preventDefault();
			var target = document.getElementById( mediaBtn.getAttribute( 'data-nas-media-url' ) );
			var frame = wp.media( { title: mediaBtn.textContent.trim(), library: { type: 'image' }, multiple: false } );
			frame.on( 'select', function () {
				target.value = frame.state().get( 'selection' ).first().toJSON().url;
				target.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} );
			frame.open();
		}
	} );

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( '[data-nas-preview]' ).forEach( watchFrame );

		/* ── 3. Colour fields ────────────────────────── */
		if ( typeof jQuery === 'undefined' || !jQuery.fn.wpColorPicker ) {
			return;
		}
		jQuery( '[data-nas-color]:not(:disabled)' ).each( function () {
			var input = this;
			if ( input.closest( '.wp-picker-container' ) ) {
				return;
			}
			// The picker sets the value without an input event: announce it as nas:colorchange.
			var announce = function () {
				setTimeout( function () {
					input.dispatchEvent( new CustomEvent( 'nas:colorchange', { bubbles: true } ) );
				} );
			};
			jQuery( input ).wpColorPicker( { change: announce, clear: announce } );
		} );
	} );
} )();
