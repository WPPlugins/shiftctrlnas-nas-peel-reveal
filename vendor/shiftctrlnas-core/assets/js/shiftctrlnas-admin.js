/**
 * ShiftCtrlNas shared admin script (kernel): the dismiss buttons of
 *   - the Getting Started cards (OnboardingEngine)       [data-nas-dismiss="onboarding"]
 *   - the sidebar boxes (NativeUI\SidebarMetaBox)          [data-nas-dismiss="sidebar"]
 *   - the Pro panel of a plugin screen (Admin\ProPanel)   [data-nas-dismiss="pro-panel"]
 * Each hides its box at once and saves the choice for this user.
 * Settings come from shiftctrlnasAdmin (Assets::register_shared()). Vanilla JS, no dependencies.
 */
( function () {
	'use strict';

	var config = window.shiftctrlnasAdmin || {};
	var routes = {
		onboarding: { action: 'shiftctrlnas_dismiss_onboarding', nonce: 'onboarding', box: '.nas-onboarding-cards, .postbox' },
		sidebar: { action: 'shiftctrlnas_dismiss_sidebar_metabox', nonce: 'sidebar', box: '.postbox' },
		'pro-panel': { action: 'shiftctrlnas_dismiss_pro_panel', nonce: 'proPanel', box: '.nas-pro-panel' }
	};

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '[data-nas-dismiss]' );
		if ( !btn ) {
			return;
		}
		var route = routes[ btn.getAttribute( 'data-nas-dismiss' ) ];
		var key = btn.getAttribute( 'data-dismiss-key' );
		if ( !route || !key ) {
			return;
		}
		var box = btn.closest( route.box );
		if ( box ) {
			box.hidden = true;
			box.style.display = 'none';
		}
		var data = new FormData();
		data.append( 'action', route.action );
		data.append( 'dismiss_key', key );
		data.append( '_wpnonce', ( config.nonces || {} )[ route.nonce ] || '' );
		fetch( config.ajaxUrl || window.ajaxurl, { method: 'POST', body: data, credentials: 'same-origin' } );
	} );
} )();
