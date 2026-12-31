/* The admin bar is 40px tall instead of 32px. Some themes and plugins place their own fixed bars exactly 32px from the top,
   so this points those rules at the real height. */
( function () {
	var bar = 'var(--wp-admin--admin-bar--height, 32px)';
	var done = [];
	function pinned( rule ) {
		if ( /^(fixed|sticky)$/.test( rule.style.position ) || /admin-bar|wp-toolbar/.test( rule.selectorText ) ) {
			return true;
		}
		try {
			return Array.prototype.some.call( document.querySelectorAll( rule.selectorText ), function ( el ) {
				return /^(fixed|sticky)$/.test( getComputedStyle( el ).position );
			} );
		} catch ( e ) {
			return false;
		}
	}
	function fix( rules ) {
		Array.prototype.forEach.call( rules, function ( rule ) {
			if ( rule.style && rule.selectorText && rule.selectorText.indexOf( '#wpadminbar' ) < 0 ) {
				if ( rule.style.top === '32px' && pinned( rule ) ) {
					rule.style.setProperty( 'top', bar, rule.style.getPropertyPriority( 'top' ) );
				}
				[ 'height', 'min-height', 'max-height' ].forEach( function ( name ) {
					var value = rule.style.getPropertyValue( name );
					if ( /^calc\(100d?vh - 32px\)$/.test( value ) ) {
						rule.style.setProperty( name, value.replace( '32px', bar ), rule.style.getPropertyPriority( name ) );
					}
				} );
			}
			if ( rule.cssRules && rule.cssRules.length ) {
				fix( rule.cssRules );
			}
		} );
	}
	function run() {
		Array.prototype.forEach.call( document.styleSheets, function ( sheet ) {
			if ( done.indexOf( sheet ) < 0 ) {
				done.push( sheet );
				try {
					fix( sheet.cssRules );
				} catch ( e ) {} // Styles from another website can't be read.
			}
		} );
	}
	run();
	window.addEventListener( 'load', run );
}() );
