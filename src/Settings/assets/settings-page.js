/**
 * Tabbed settings page for plugins built on WP Foundation.
 *
 * This file is a function expression; PHP appends the config and the call:
 * `(function (config) { ... })({ ...config });`
 */
( function ( config ) {
	'use strict';

	var form = document.getElementById( config.form );
	if ( ! form ) {
		return;
	}
	var strings = config.strings || {};
	var box = document.getElementById( config.tabs );
	var bar = form.querySelector( '.wpf-settings__bar' );
	var status = form.querySelector( '.wpf-settings__status' );

	// The tabs, their switching, deep links and unsaved-change dots are WP Foundation's Tabs
	// (tabs.js), which runs first. This script adds what's particular to a settings page.

	function check() {
		if ( box ) {
			box.dispatchEvent( new CustomEvent( 'wpf-tabs:check' ) );
		}
	}

	// ----- Unsaved changes, listed in the save bar ---------------------------------------------

	if ( box ) {
		box.addEventListener( 'wpf-tabs:change', function ( e ) {
			var changed = ( e.detail && e.detail.changed ) || [];
			bar.classList.toggle( 'wpf-settings__bar--changed', changed.length > 0 );
			status.textContent = changed.length
				? ( strings.unsaved || '%s' ).replace( '%s', changed.filter( Boolean ).join( ', ' ) )
				: '';
		} );
	}

	// ----- Fields browsers and password managers must not fill in ---------------------------
	//
	// Only typing, pasting, cutting, dropping or other text input from the browser may change
	// them. Anything else, such as LastPass or Chrome filling them in, is put back, and again
	// just before saving.

	var noEdit = [ 'Tab', 'Shift', 'Control', 'Alt', 'Meta', 'CapsLock', 'Escape', 'Enter', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End', 'PageUp', 'PageDown' ];
	var guarded = Array.prototype.slice.call( form.querySelectorAll( '[data-wpf-guard]' ) );

	guarded.forEach( function ( field ) {
		field.wpfGood = field.defaultValue;
		field.wpfEditing = false;
		[ 'keydown', 'paste', 'cut', 'drop' ].forEach( function ( type ) {
			field.addEventListener( type, function ( e ) {
				if ( e.isTrusted && ( 'keydown' !== type || -1 === noEdit.indexOf( e.key ) ) ) {
					field.wpfEditing = true;
				}
			} );
		} );
		field.addEventListener( 'input', function ( e ) {
			// Typing, dictation, undo and so on come from the browser with an inputType; a
			// script's value has none, and browser autofill is a "replacement".
			var typed = e.isTrusted && e.inputType && 'insertReplacementText' !== e.inputType;
			if ( field.wpfEditing || typed ) {
				field.wpfGood = field.value;
				field.wpfEditing = false;
			}
		}, true );
	} );

	function restore() {
		var changed = false;
		guarded.forEach( function ( field ) {
			if ( field.value !== field.wpfGood ) {
				field.value = field.wpfGood;
				changed = true;
			}
		} );
		return changed;
	}

	restore();
	// After the field has noted what was typed. Tabs has counted the change by then, so if a
	// value was put back, have it look again.
	function restoreAndCheck() {
		if ( restore() ) {
			check();
		}
	}
	form.addEventListener( 'input', restoreAndCheck );
	form.addEventListener( 'change', restoreAndCheck );
	if ( guarded.length ) {
		// Some fill fields without any event, so look again now and then.
		setInterval( function () {
			if ( restore() ) {
				check();
			}
		}, 400 );
	}

	// ----- Saving ----------------------------------------------------------------------------

	// Save comes back to the same tab, and Cmd/Ctrl+S saves.
	form.addEventListener( 'submit', function () {
		restore();
		var tab = box ? box.querySelector( '.wpf-tabs__tab[aria-selected="true"]' ) : null;
		var active = tab ? tab.getAttribute( 'aria-controls' ) : '';
		var referer = form.querySelector( 'input[name="_wp_http_referer"]' );
		if ( referer && active ) {
			var search = location.search.replace( /([?&])settings-updated=[^&]*&?/, '$1' ).replace( /[?&]$/, '' );
			referer.value = location.pathname + search + '#' + active;
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( ( e.metaKey || e.ctrlKey ) && ! e.altKey && 's' === String( e.key ).toLowerCase() ) {
			e.preventDefault();
			var button = form.querySelector( '.wpf-settings__bar [type="submit"]' );
			if ( button ) {
				button.click();
			}
		}
	} );

	// ----- Colour and media pickers ------------------------------------------------------------

	if ( window.jQuery && window.jQuery.fn.wpColorPicker ) {
		window.jQuery( form ).find( '.wpf-settings-color' ).wpColorPicker( {
			change: function () {
				setTimeout( check );
			},
			clear: function () {
				setTimeout( check );
			},
		} );
	}

	Array.prototype.forEach.call( form.querySelectorAll( '.wpf-settings-media' ), function ( box ) {
		var value = box.querySelector( '.wpf-settings-media__value' );
		var preview = box.querySelector( '.wpf-settings-media__preview' );
		var choose = box.querySelector( '.wpf-settings-media__choose' );
		var remove = box.querySelector( '.wpf-settings-media__remove' );
		var frame;

		function changed() {
			value.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}

		choose.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			if ( ! window.wp || ! window.wp.media ) {
				return;
			}
			if ( ! frame ) {
				var type = box.getAttribute( 'data-type' );
				frame = window.wp.media( {
					title: choose.textContent,
					button: { text: strings.choose || choose.textContent },
					library: type ? { type: type } : {},
					multiple: false,
				} );
				frame.on( 'select', function () {
					var item = frame.state().get( 'selection' ).first().toJSON();
					var size = item.sizes && item.sizes.thumbnail ? item.sizes.thumbnail : item;
					value.value = String( item.id );
					preview.src = size.url || item.icon || '';
					preview.hidden = false;
					remove.hidden = false;
					changed();
				} );
			}
			frame.open();
		} );
		remove.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			value.value = '0';
			preview.hidden = true;
			remove.hidden = true;
			changed();
		} );
	} );

	// What "unchanged" means, now that the pickers have set up their fields.
	if ( box ) {
		box.dispatchEvent( new CustomEvent( 'wpf-tabs:reset' ) );
	}

	// "Settings saved." is at the top of the page, maybe out of sight: repeat it in the bar.
	var done = document.querySelector( '#setting-error-settings_updated p' );
	if ( done ) {
		status.textContent = done.textContent;
	}
} )
