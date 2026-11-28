/* WP Foundation share links: "Copy link", and the phone's share sheet where the browser has one. */
( function () {
	function setUp( box ) {
		if ( box.getAttribute( 'data-wpf-ready' ) ) {
			return;
		}
		box.setAttribute( 'data-wpf-ready', '1' );
		var url = box.getAttribute( 'data-wpf-share-url' );
		var title = box.getAttribute( 'data-wpf-share-title' );
		var status = box.querySelector( '.wpf-share__copied' );
		var native = box.querySelector( '[data-wpf-share-native]' );

		if ( native && navigator.share ) {
			native.hidden = false;
			native.addEventListener( 'click', function () {
				navigator.share( { title: title, url: url } ).catch( function () {} );
			} );
		}

		var copy = box.querySelector( '[data-wpf-copy]' );
		if ( ! copy ) {
			return;
		}
		copy.addEventListener( 'click', function () {
			var done = function () {
				if ( status ) {
					status.textContent = copy.getAttribute( 'data-copied' ) || 'Link copied';
					setTimeout( function () { status.textContent = ''; }, 2500 );
				}
			};
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( url ).then( done, function () { window.prompt( 'Copy this link:', url ); } );
			} else {
				window.prompt( 'Copy this link:', url );
			}
		} );
	}
	function run() {
		document.querySelectorAll( '.wpf-share' ).forEach( setUp );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', run );
	} else {
		run();
	}
} )();
