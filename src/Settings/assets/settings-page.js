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
	var panels = Array.prototype.slice.call( form.querySelectorAll( '.wpf-settings__panel' ) );
	var tabs = Array.prototype.slice.call( form.querySelectorAll( '.wpf-settings__tab' ) );
	var strip = form.querySelector( '.wpf-settings__tabs' );
	var bar = form.querySelector( '.wpf-settings__bar' );
	var status = form.querySelector( '.wpf-settings__status' );
	var saved = {};
	var submitting = false;
	var active = '';

	function tabFor( id ) {
		return tabs.filter( function ( tab ) {
			return tab.getAttribute( 'aria-controls' ) === id;
		} )[ 0 ];
	}

	// The settings form's own fields in a panel, not ones that belong to another form.
	function snapshot( panel ) {
		var parts = [];
		Array.prototype.forEach.call( panel.querySelectorAll( '[name]' ), function ( field ) {
			if ( field.form !== form || ! field.name || field.disabled ) {
				return;
			}
			if ( ( 'checkbox' === field.type || 'radio' === field.type ) && ! field.checked ) {
				return;
			}
			if ( 'SELECT' === field.tagName && field.multiple ) {
				Array.prototype.forEach.call( field.selectedOptions, function ( option ) {
					parts.push( field.name + '=' + option.value );
				} );
				return;
			}
			parts.push( field.name + '=' + field.value );
		} );
		return parts.join( '&' );
	}

	// ----- Tabs ------------------------------------------------------------------------------

	function activate( id, focus ) {
		if ( ! id || ! panels.some( function ( panel ) {
			return panel.id === id;
		} ) ) {
			id = panels.length ? panels[ 0 ].id : '';
		}
		active = id;
		if ( ! tabs.length ) {
			return;
		}
		panels.forEach( function ( panel ) {
			panel.hidden = panel.id !== id;
		} );
		tabs.forEach( function ( tab ) {
			var on = tab.getAttribute( 'aria-controls' ) === id;
			tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			tab.setAttribute( 'tabindex', on ? '0' : '-1' );
			if ( on ) {
				// On narrow screens the tabs scroll sideways: keep the chosen one in view.
				if ( tab.offsetLeft < strip.scrollLeft || tab.offsetLeft + tab.offsetWidth > strip.scrollLeft + strip.clientWidth ) {
					strip.scrollLeft = tab.offsetLeft - 24;
				}
				if ( focus ) {
					tab.focus();
				}
			}
		} );
	}

	function remember() {
		if ( tabs.length && window.history && history.replaceState ) {
			history.replaceState( null, '', '#' + active );
		}
	}

	// Open the tab holding the address's #anchor, and scroll to it.
	function fromHash( scroll ) {
		var target = null;
		if ( location.hash.length > 1 ) {
			try {
				target = document.getElementById( decodeURIComponent( location.hash.slice( 1 ) ) );
			} catch ( e ) {
				target = null;
			}
		}
		var panel = target && target.closest ? target.closest( '.wpf-settings__panel' ) : null;
		if ( panel && ! form.contains( panel ) ) {
			panel = null;
		}
		activate( panel ? panel.id : '', false );
		if ( scroll && panel ) {
			if ( target === panel && strip ) {
				strip.scrollIntoView( { block: 'start' } );
				window.scrollBy( 0, -46 ); // Below the admin bar.
			} else {
				target.scrollIntoView( { block: 'center' } );
			}
		}
	}

	if ( tabs.length ) {
		form.classList.add( 'wpf-settings--tabs' );
		fromHash( false );
		// After the browser's own jump to the #anchor, which comes once the page has loaded.
		window.addEventListener( 'load', function () {
			setTimeout( function () {
				fromHash( true );
			} );
		} );
		window.addEventListener( 'hashchange', function () {
			fromHash( true );
		} );

		tabs.forEach( function ( tab ) {
			tab.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				activate( tab.getAttribute( 'aria-controls' ), false );
				remember();
			} );
		} );
		strip.addEventListener( 'keydown', function ( e ) {
			var keys = { ArrowLeft: -1, ArrowRight: 1, Home: 'first', End: 'last' };
			if ( ! ( e.key in keys ) ) {
				return;
			}
			e.preventDefault();
			var i = tabs.indexOf( tabFor( active ) );
			var step = keys[ e.key ];
			i = 'first' === step ? 0 : 'last' === step ? tabs.length - 1 : ( i + step + tabs.length ) % tabs.length;
			activate( tabs[ i ].getAttribute( 'aria-controls' ), true );
			remember();
		} );
	} else {
		activate( '', false );
	}

	// ----- Unsaved changes -------------------------------------------------------------------

	function check() {
		var changed = [];
		panels.forEach( function ( panel ) {
			var dirty = snapshot( panel ) !== saved[ panel.id ];
			var tab = tabFor( panel.id );
			if ( tab ) {
				tab.classList.toggle( 'wpf-settings__tab--changed', dirty );
			}
			if ( dirty ) {
				changed.push( tab ? tab.firstChild.textContent : '' );
			}
		} );
		bar.classList.toggle( 'wpf-settings__bar--changed', changed.length > 0 );
		status.textContent = changed.length
			? ( strings.unsaved || '%s' ).replace( '%s', changed.filter( Boolean ).join( ', ' ) )
			: '';
		return changed.length > 0;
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
	form.addEventListener( 'input', function () {
		restore();
		check();
	} );
	form.addEventListener( 'change', function () {
		restore();
		check();
	} );
	if ( guarded.length ) {
		// Some fill fields without any event, so look again now and then.
		setInterval( function () {
			if ( restore() ) {
				check();
			}
		}, 400 );
	}

	// ----- Saving ----------------------------------------------------------------------------

	window.addEventListener( 'beforeunload', function ( e ) {
		if ( ! submitting && check() ) {
			e.preventDefault();
			e.returnValue = '';
			return '';
		}
	} );

	// Save comes back to the same tab, and Cmd/Ctrl+S saves.
	form.addEventListener( 'submit', function () {
		restore();
		submitting = true;
		var referer = form.querySelector( 'input[name="_wp_http_referer"]' );
		if ( referer && active && tabs.length ) {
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

	// "Settings saved." is at the top of the page, maybe out of sight: repeat it in the bar.
	var done = document.querySelector( '#setting-error-settings_updated p' );
	if ( done ) {
		status.textContent = done.textContent;
	}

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
	panels.forEach( function ( panel ) {
		saved[ panel.id ] = snapshot( panel );
	} );
} )
