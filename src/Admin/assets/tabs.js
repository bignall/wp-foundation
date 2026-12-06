/**
 * Tabs for admin forms, printed by WP Foundation's Tabs class.
 *
 * Sets up every `[data-wpf-tabs]` container not set up yet, so several prefixed copies of the
 * library can share a screen. Other scripts talk to a container through DOM events (see Tabs.php).
 */
( function () {
	'use strict';

	var STORE = 'wpf-tabs:';
	var STORE_FOR = 10 * 60 * 1000; // A saved tab is used if the page comes back within ten minutes.

	function setUp( box ) {
		if ( box.hasAttribute( 'data-wpf-tabs-ready' ) ) {
			return;
		}
		box.setAttribute( 'data-wpf-tabs-ready', '' );

		var form = box.closest( 'form' );
		var strip = box.querySelector( '.wpf-tabs__strip' );
		var tabs = strip ? Array.prototype.slice.call( strip.querySelectorAll( '.wpf-tabs__tab' ) ) : [];
		var panels = Array.prototype.slice.call( box.querySelectorAll( '.wpf-tabs__panel' ) ).filter( function ( panel ) {
			return panel.closest( '[data-wpf-tabs]' ) === box;
		} );
		var saved = {};
		var active = '';
		var submitting = false;

		function emit( name, detail ) {
			box.dispatchEvent( new CustomEvent( name, { bubbles: true, detail: detail } ) );
		}

		function tabFor( id ) {
			return tabs.filter( function ( tab ) {
				return tab.getAttribute( 'aria-controls' ) === id;
			} )[ 0 ];
		}

		function has( id ) {
			return panels.some( function ( panel ) {
				return panel.id === id;
			} );
		}

		// The form's own fields in a panel, not ones that belong to another form.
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

		// ----- Switching ---------------------------------------------------------------------

		function activate( id, focus ) {
			if ( ! id || ! has( id ) ) {
				id = panels.length ? panels[ 0 ].id : '';
			}
			var changed = id !== active;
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
			if ( changed ) {
				emit( 'wpf-tabs:show', { id: id } );
			}
		}

		function remember() {
			if ( tabs.length && window.history && history.replaceState ) {
				history.replaceState( history.state, '', location.pathname + location.search + '#' + active );
			}
		}

		// The tab holding the address's #anchor, if it's in this box.
		function fromHash() {
			var target = null;
			if ( location.hash.length > 1 ) {
				try {
					target = document.getElementById( decodeURIComponent( location.hash.slice( 1 ) ) );
				} catch ( e ) {
					target = null;
				}
			}
			var panel = target && target.closest ? target.closest( '.wpf-tabs__panel' ) : null;
			return panel && has( panel.id ) ? { panel: panel, target: target } : null;
		}

		function scrollTo( found ) {
			if ( found.target === found.panel && strip ) {
				strip.scrollIntoView( { block: 'start' } );
				window.scrollBy( 0, -46 ); // Below the admin bar.
			} else {
				found.target.scrollIntoView( { block: 'center' } );
			}
		}

		// The tab saved when the form was last submitted, if the page came back soon after.
		function fromSave() {
			try {
				var raw = window.sessionStorage.getItem( STORE + box.id );
				window.sessionStorage.removeItem( STORE + box.id );
				var item = raw ? JSON.parse( raw ) : null;
				return item && Date.now() - item.at < STORE_FOR && has( item.tab ) ? item.tab : '';
			} catch ( e ) {
				return '';
			}
		}

		if ( tabs.length ) {
			box.classList.add( 'wpf-tabs--ready' );
			var start = fromHash();
			var back = fromSave();
			activate( start ? start.panel.id : back, false );
			// After the browser's own jump to the #anchor, which comes once the page has loaded.
			window.addEventListener( 'load', function () {
				setTimeout( function () {
					if ( ! start && back ) {
						remember(); // Show the tab in the address, once the page has finished loading.
						return;
					}
					var found = fromHash();
					if ( found ) {
						activate( found.panel.id, false );
						scrollTo( found );
					}
				} );
			} );
			window.addEventListener( 'hashchange', function () {
				var found = fromHash();
				if ( found ) {
					activate( found.panel.id, false );
					scrollTo( found );
				}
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

		box.addEventListener( 'wpf-tabs:open', function ( e ) {
			if ( e.target === box && e.detail && has( e.detail.id ) ) {
				activate( e.detail.id, false );
				remember();
			}
		} );

		// ----- Unsaved changes -----------------------------------------------------------------

		function check() {
			var changed = [];
			panels.forEach( function ( panel ) {
				var dirty = snapshot( panel ) !== saved[ panel.id ];
				var tab = tabFor( panel.id );
				if ( tab ) {
					tab.classList.toggle( 'wpf-tabs__tab--changed', dirty );
				}
				if ( dirty ) {
					changed.push( panel.getAttribute( 'data-wpf-label' ) || '' );
				}
			} );
			emit( 'wpf-tabs:change', { changed: changed } );
			return changed.length > 0;
		}

		function reset() {
			panels.forEach( function ( panel ) {
				saved[ panel.id ] = snapshot( panel );
			} );
			check();
		}

		reset();
		box.addEventListener( 'input', check );
		box.addEventListener( 'change', check );
		box.addEventListener( 'wpf-tabs:check', function ( e ) {
			if ( e.target === box ) {
				check();
			}
		} );
		box.addEventListener( 'wpf-tabs:reset', function ( e ) {
			if ( e.target === box ) {
				reset();
			}
		} );

		// ----- Saving ----------------------------------------------------------------------------

		if ( form ) {
			form.addEventListener( 'submit', function () {
				// A preview opens in another window: the page stays, so it isn't a save.
				var target = form.getAttribute( 'target' );
				if ( target && '_self' !== target ) {
					return;
				}
				submitting = true;
				if ( tabs.length && active ) {
					try {
						window.sessionStorage.setItem( STORE + box.id, JSON.stringify( { tab: active, at: Date.now() } ) );
					} catch ( e ) {}
				}
			} );
		}

		if ( box.hasAttribute( 'data-wpf-tabs-warn' ) ) {
			window.addEventListener( 'beforeunload', function ( e ) {
				if ( ! submitting && check() ) {
					e.preventDefault();
					e.returnValue = '';
					return '';
				}
			} );
		}
	}

	function setUpAll() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-wpf-tabs]' ), setUp );
	}

	setUpAll();
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', setUpAll );
	}
} )();
