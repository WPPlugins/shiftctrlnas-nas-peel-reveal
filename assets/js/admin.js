/**
 * Nas Peel Reveal — reveal editor (shiftctrlnas_peel edit screen).
 *
 *   1. Effect: shows the fields of the chosen effect (peel / comparison) and
 *      the custom size fields when the width is Custom.
 *   2. Live preview: the kernel preview frame reloads with the editor's
 *      current values (rendered by the shortcode, as on a page).
 *
 * @package ShiftCtrlNas\NasPeelReveal
 */
document.addEventListener( 'DOMContentLoaded', function () {
    'use strict';

    var editor = document.querySelector( '.nas-peel-editor' );
    var frame  = document.querySelector( '[data-nas-preview]' );
    var meta   = window.shiftctrlnasPeelMeta || { fields: [] };
    if ( ! editor ) {
        return;
    }

    /* ── 1. Effect and size fields ───────────────────── */
    function showFields() {
        // No Effect field without the Pro add-on: then it is always a peel.
        var layout    = document.getElementById( 'shiftctrlnas_peel_layout' );
        var isCompare = !! layout && layout.value === 'compare';
        editor.querySelectorAll( '.nas-peel-only' ).forEach( function ( el ) { el.hidden = isCompare; } );
        editor.querySelectorAll( '.nas-compare-only' ).forEach( function ( el ) { el.hidden = ! isCompare; } );
        var custom = document.getElementById( 'shiftctrlnas_peel_width' ).value === 'custom';
        editor.querySelectorAll( '.nas-custom-dims' ).forEach( function ( el ) { el.hidden = ! custom; } );
    }

    /* ── 2. Live preview ─────────────────────────────── */
    var base  = frame ? frame.getAttribute( 'src' ) : '';
    var timer = null;

    function refreshPreview() {
        if ( ! frame ) {
            return;
        }
        var url = new URL( base, window.location.href );
        meta.fields.forEach( function ( name ) {
            var el = document.getElementById( name );
            if ( el && ! el.disabled ) {
                url.searchParams.set( name, el.value );
            }
        } );
        frame.setAttribute( 'src', url.toString() );
    }

    editor.addEventListener( 'change', function () {
        showFields();
        clearTimeout( timer );
        timer = setTimeout( refreshPreview, 150 );
    } );
    editor.addEventListener( 'input', function () {
        clearTimeout( timer );
        timer = setTimeout( refreshPreview, 500 );
    } );
    showFields();
} );
