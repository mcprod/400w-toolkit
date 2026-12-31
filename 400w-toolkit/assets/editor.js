/* Opens the block editor with the site menu in view, and adds a link back to the list. */
( function ( wp, settings ) {
	var prefs = wp.data.dispatch( 'core/preferences' );
	var read = wp.data.select( 'core/preferences' );
	var link;

	function addBackLink() {
		if ( link && link.isConnected ) {
			return;
		}
		var header = document.querySelector( '.editor-header' );
		if ( ! header || header.contains( link ) ) {
			return;
		}
		if ( ! link ) {
			var a = document.createElement( 'a' );
			a.href = settings.url;
			a.innerHTML = settings.icon;
			a.appendChild( document.createTextNode( settings.back ) );
			link = document.createElement( 'div' );
			link.className = 'editor-header__back-button fwtk-back';
			link.appendChild( a );
		}
		header.insertBefore( link, header.firstChild );
	}

	wp.domReady( function () {
		if ( read.get( 'core/edit-post', 'fullscreenMode' ) ) {
			prefs.set( 'core/edit-post', 'fullscreenMode', false );
		}
		if ( read.get( 'core/edit-post', 'welcomeGuide' ) ) {
			prefs.set( 'core/edit-post', 'welcomeGuide', false );
		}
		addBackLink();
		var root = document.getElementById( 'editor' );
		if ( root ) {
			// The editor draws its header late, and again when a panel or mode changes.
			new MutationObserver( addBackLink ).observe( root, { childList: true, subtree: true } );
		}
	} );
} )( window.wp, window.fwtkEditor );
