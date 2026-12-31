/* Moves each row's links into the Actions column. Without this script they stay under the title. */
( function () {
	var body = document.getElementById( 'the-list' );
	if ( ! body ) {
		return;
	}
	function move() {
		body.querySelectorAll( '.column-primary > .row-actions' ).forEach( function ( actions ) {
			var cell = actions.closest( 'tr' ).querySelector( 'td.column-fwtk_actions' );
			if ( cell && getComputedStyle( cell ).display !== 'none' ) {
				cell.textContent = '';
				cell.appendChild( actions );
			}
		} );
	}
	move();
	new MutationObserver( move ).observe( body, { childList: true } );
} )();
