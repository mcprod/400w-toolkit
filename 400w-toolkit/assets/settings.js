/* The Toolkit's settings screens. */
( function ( settings ) {
	var $ = function ( selector, root ) { return ( root || document ).querySelector( selector ); };
	var $$ = function ( selector, root ) { return Array.prototype.slice.call( ( root || document ).querySelectorAll( selector ) ); };
	var root = $( '.fwtk-set' );
	if ( ! root ) {
		return;
	}

	// Runs a search a moment after typing stops, and lists the results as buttons or links.
	function search( input, list, path, build ) {
		var timer;
		var latest = 0;
		input.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Enter' ) {
				event.preventDefault();
			}
		} );
		input.addEventListener( 'input', function () {
			clearTimeout( timer );
			var term = input.value.trim();
			var turn = ++latest;
			if ( term.length < 2 ) {
				list.textContent = '';
				return;
			}
			timer = setTimeout( function () {
				window.wp.apiFetch( { path: path + encodeURIComponent( term ) } ).then( function ( items ) {
					if ( turn !== latest ) {
						return;
					}
					list.textContent = '';
					items.forEach( function ( item ) {
						var li = document.createElement( 'li' );
						li.appendChild( build( item ) );
						list.appendChild( li );
					} );
					if ( ! items.length ) {
						list.appendChild( document.createElement( 'li' ) ).textContent = 'Nothing found';
					}
				} ).catch( function () {
					list.textContent = 'The search didn\'t work. Try again.';
				} );
			}, 250 );
		} );
	}
	function plain( html ) {
		return new DOMParser().parseFromString( html, 'text/html' ).body.textContent;
	}

	/* ---- Features ---- */
	var moved = $( '[name="on[loginurl]"]' );
	if ( moved ) {
		moved.addEventListener( 'change', function () { $( '.fwtk-slug' ).hidden = ! moved.checked; } );
	}

	/* ---- Branding ---- */
	var brand = $( '.fwtk-brand-form' );
	if ( brand ) {
		var preview = $( '.fwtk-preview' );
		var images = {};
		var fontNames = {};
		$$( '#fwtk-fonts option' ).forEach( function ( option ) {
			fontNames[ option.value.toLowerCase() ] = option.value;
		} );

		var value = function ( key ) { return $( '[data-key="' + key + '"]', brand ).value.trim(); };
		var hex = function ( text ) {
			text = text.replace( /^#?/, '#' );
			if ( /^#[0-9a-f]{3}$/i.test( text ) ) {
				text = '#' + text.slice( 1 ).replace( /./g, '$&$&' );
			}
			return /^#[0-9a-f]{6}$/i.test( text ) ? text.toLowerCase() : '';
		};
		var light = function ( color ) {
			return [ 0.2126, 0.7152, 0.0722 ].reduce( function ( sum, weight, i ) {
				var c = parseInt( color.substr( 1 + i * 2, 2 ), 16 ) / 255;
				return sum + weight * ( c <= 0.03928 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 ) );
			}, 0 );
		};
		var contrast = function ( a, b ) {
			var x = light( a ), y = light( b );
			return ( Math.max( x, y ) + 0.05 ) / ( Math.min( x, y ) + 0.05 );
		};
		var on = function ( color ) {
			var white = contrast( '#ffffff', color );
			return white >= 4.5 || white >= contrast( '#1a1a1a', color ) ? '#ffffff' : '#1a1a1a';
		};
		var loaded = {};
		var font = function ( key ) {
			var family = fontNames[ value( key ).toLowerCase() ] || '';
			if ( family && ! loaded[ family ] ) {
				loaded[ family ] = true;
				var link = document.createElement( 'link' );
				link.rel = 'stylesheet';
				link.href = 'https://fonts.googleapis.com/css2?family=' + family.replace( / /g, '+' ) + '&display=swap';
				document.head.appendChild( link );
			}
			return family ? '"' + family + '", system-ui, sans-serif' : 'system-ui, sans-serif';
		};

		var draw = function () {
			[ 'text', 'button', 'bar_bg', 'login_bg', 'login_panel', 'side_bg' ].forEach( function ( key ) {
				var color = hex( value( key ) );
				if ( color ) {
					preview.style.setProperty( '--pv-' + key, color );
					preview.style.setProperty( '--pv-on-' + key, on( color ) );
				}
			} );
			preview.style.setProperty( '--pv-head', font( 'font_head' ) );
			preview.style.setProperty( '--pv-body', font( 'font_body' ) );
			[ 'login_image', 'side_image' ].forEach( function ( key ) {
				preview.style.setProperty( '--pv-' + key, images[ key ] ? 'url("' + images[ key ] + '")' : 'none' );
			} );
			var layer = hex( value( 'login_overlay' ) ), strength = value( 'login_overlay_opacity' );
			$( '.fwtk-range output', brand ).textContent = strength + '%';
			if ( layer ) {
				preview.style.setProperty( '--pv-overlay', images.login_image ? 'color-mix(in srgb, ' + layer + ' ' + strength + '%, transparent)' : 'transparent' );
			}
			var name = value( 'name' ) || $( '.fwtk-pv-name', preview ).dataset.site;
			$$( '.fwtk-pv-name', preview ).forEach( function ( el ) { el.textContent = name; } );
			$( '.fwtk-pv-message', preview ).textContent = value( 'login_message' );
			$$( '.fwtk-pv-logo', preview ).forEach( function ( el, i ) {
				var src = i ? images.logo_light || images.logo : images.logo;
				el.textContent = '';
				if ( src ) {
					el.appendChild( new Image() ).src = src;
				}
				el.nextElementSibling.hidden = !! src && i === 1;
			} );
			var text = hex( value( 'text' ) ), panel = hex( value( 'login_panel' ) ), warn = [];
			if ( text && panel && contrast( text, panel ) < 4.5 ) {
				warn.push( 'The text is hard to read on the left side of the login box.' );
			}
			if ( text && contrast( text, '#ffffff' ) < 4.5 ) {
				warn.push( 'The text is hard to read on white. Pick a darker text color.' );
			}
			$( '.fwtk-warn', preview ).textContent = warn.join( ' ' );
		};

		$$( '.fwtk-color', brand ).forEach( function ( el ) {
			var picker = el.children[ 0 ], text = el.children[ 1 ];
			picker.addEventListener( 'input', function () { text.value = picker.value; draw(); } );
			text.addEventListener( 'input', function () { picker.value = hex( text.value ) || picker.value; } );
			text.addEventListener( 'change', function () { text.value = hex( text.value ) || picker.value; draw(); } );
		} );
		$$( '.fwtk-image', brand ).forEach( function ( el ) {
			var id = $( 'input', el ), img = $( 'img', el ), pick = $( '.fwtk-pick', el ), clear = $( '.fwtk-clear', el ), frame;
			var set = function ( attachment ) {
				var url = attachment ? ( attachment.sizes && attachment.sizes.medium || attachment ).url : '';
				id.value = attachment ? attachment.id : 0;
				img.hidden = clear.hidden = ! url;
				if ( url ) {
					img.src = url;
				}
				pick.textContent = url ? 'Change' : 'Choose image';
				images[ el.dataset.key ] = url;
				draw();
			};
			images[ el.dataset.key ] = img.hidden ? '' : img.src;
			pick.addEventListener( 'click', function () {
				frame = frame || window.wp.media( { title: 'Choose an image', library: { type: 'image' }, multiple: false } ).on( 'select', function () {
					set( frame.state().get( 'selection' ).first().toJSON() );
				} );
				frame.open();
			} );
			clear.addEventListener( 'click', function () { set( null ); pick.focus(); } );
		} );
		$( '.fwtk-default-colors', brand ).addEventListener( 'click', function () {
			var colors = JSON.parse( this.dataset.colors );
			Object.keys( colors ).forEach( function ( key ) {
				var text = $( '[data-key="' + key + '"]', brand );
				text.value = text.parentNode.children[ 0 ].value = colors[ key ];
			} );
			draw();
		} );
		brand.addEventListener( 'input', draw );
		draw();
	}

	/* ---- User access ---- */
	var access = $( '.fwtk-access-form' );
	if ( access ) {
		var tree = $( '.fwtk-tree', access );
		var boxes = $$( 'input', tree );
		// A parent and its children follow each other.
		var sync = function ( box ) {
			var item = box.closest( '.fwtk-tree > li' );
			var parent = $( 'input', item );
			var children = $$( 'ul input', item );
			if ( box === parent ) {
				children.forEach( function ( child ) { child.checked = parent.checked; } );
			} else {
				parent.checked = children.some( function ( child ) { return child.checked; } );
			}
			parent.indeterminate = false;
		};
		tree.addEventListener( 'change', function ( event ) { sync( event.target ); } );
		$$( '[data-all]', access ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				boxes.forEach( function ( box ) { box.checked = button.dataset.all === '1'; } );
			} );
		} );

		var more = $( '.fwtk-more button', access );
		if ( more ) {
			more.addEventListener( 'click', function () {
				var open = tree.classList.toggle( 'fwtk-show' );
				more.setAttribute( 'aria-expanded', open );
				more.textContent = more.textContent.replace( /^(Show|Hide)/, open ? 'Hide' : 'Show' );
			} );
		}

		var editor = $( '.fwtk-dash-edit', access );
		$$( '[name="dash_mode"]', access ).forEach( function ( radio ) {
			radio.addEventListener( 'change', function () { editor.hidden = radio.value !== '1'; } );
		} );
		editor.addEventListener( 'change', function ( event ) {
			if ( event.target.dataset.part === 'place' ) {
				var other = event.target.nextElementSibling;
				other.hidden = event.target.value !== 'other';
				var label = $( '[data-part="label"]', event.target.closest( 'li' ) );
				if ( ! label.value && event.target.value && other.hidden ) {
					label.value = event.target.selectedOptions[ 0 ].textContent;
				}
				if ( ! other.hidden ) {
					other.focus();
				}
			}
		} );
		editor.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( 'button' );
			if ( ! button ) {
				return;
			}
			if ( button.dataset.add ) {
				var list = $( '[data-list="' + button.dataset.add + '"]', editor );
				list.appendChild( $( 'template[data-for="' + button.dataset.add + '"]', editor ).content.cloneNode( true ) );
				$( 'input', list.lastElementChild ).focus();
				return;
			}
			var row = button.closest( 'li' );
			if ( button.dataset.do === 'remove' ) {
				var next = row.nextElementSibling || row.previousElementSibling;
				row.remove();
				if ( next ) {
					$( 'input', next ).focus();
				}
			} else if ( button.dataset.do === 'up' && row.previousElementSibling ) {
				row.parentNode.insertBefore( row, row.previousElementSibling );
				button.focus();
			} else if ( button.dataset.do === 'down' && row.nextElementSibling ) {
				row.parentNode.insertBefore( row.nextElementSibling, row );
				button.focus();
			}
		} );

		access.addEventListener( 'submit', function ( event ) {
			if ( event.submitter && event.submitter.name === 'reset' ) {
				return;
			}
			var links = function ( key ) {
				return $$( '[data-list="' + key + '"] > li', editor ).map( function ( row ) {
					var link = {};
					$$( '[data-part]', row ).forEach( function ( field ) { link[ field.dataset.part ] = field.value.trim(); } );
					if ( link.place !== 'other' ) {
						link.url = link.place;
					}
					delete link.place;
					return link;
				} );
			};
			var checked = function ( selector ) {
				return $$( selector, editor ).filter( function ( box ) { return box.checked; } ).map( function ( box ) { return box.value; } );
			};
			access.elements.state.value = JSON.stringify( {
				known: boxes.map( function ( box ) { return box.value; } ),
				hidden: boxes.filter( function ( box ) { return ! box.checked; } ).map( function ( box ) { return box.value; } ),
				dash: $( '[name="dash_mode"]:checked', access ).value === '1' ? {
					tiles: links( 'tiles' ),
					shortcuts: links( 'shortcuts' ),
					recent: $( '[data-recent]', editor ).checked ? 1 : 0,
					widgets: checked( '[data-widget]' )
				} : null
			} );
		} );

		search( $( '#fwtk-find-user' ), $( '#fwtk-found-users' ), '/wp/v2/users?context=edit&per_page=8&search=', function ( user ) {
			var a = document.createElement( 'a' );
			a.href = settings.accessUrl + user.id;
			a.textContent = user.name + ( user.roles && user.roles.length ? ' (' + user.roles.join( ', ' ) + ')' : '' );
			return a;
		} );
	}

	/* ---- Code snippets ---- */
	$$( '.fwtk-delete' ).forEach( function ( link ) {
		// The first press asks, the second deletes.
		link.addEventListener( 'click', function ( event ) {
			if ( ! link.dataset.sure ) {
				event.preventDefault();
				link.dataset.sure = '1';
				link.textContent = 'Press again to delete';
			}
		} );
	} );
	var snippet = $( '.fwtk-snippet' );
	if ( snippet ) {
		if ( settings.codeEditor && window.wp.codeEditor ) {
			var options = settings.codeEditor;
			options.codemirror = Object.assign( {}, options.codemirror, { mode: 'application/x-httpd-php-open', lint: false, gutters: [], autoCloseTags: false } );
			var code = window.wp.codeEditor.initialize( 'fwtk-code', options );
			snippet.addEventListener( 'submit', function () { code.codemirror.save(); } );
		}
		var pages = $( '.fwtk-pages', snippet ), chosen = $( '#fwtk-chosen' ), run = $( '#fwtk-run' );
		var update = function () {
			var scope = snippet.elements.scope.value;
			pages.hidden = scope !== 'specific';
			[ 'before', 'after' ].forEach( function ( key ) { $( '[value="' + key + '"]', run ).disabled = scope === 'admin'; } );
			if ( run.selectedOptions[ 0 ] && run.selectedOptions[ 0 ].disabled ) {
				run.value = 'now';
			}
		};
		snippet.addEventListener( 'change', update );
		update();
		chosen.addEventListener( 'click', function ( event ) {
			if ( event.target.closest( 'button' ) ) {
				event.target.closest( 'li' ).remove();
				$( '#fwtk-find-page' ).focus();
			}
		} );
		search( $( '#fwtk-find-page' ), $( '#fwtk-found-pages' ), '/wp/v2/search?type=post&per_page=8&search=', function ( post ) {
			var button = document.createElement( 'button' );
			button.type = 'button';
			button.className = 'button-link';
			button.textContent = plain( post.title ) + ' (' + post.subtype + ')';
			button.addEventListener( 'click', function () {
				if ( $( 'input[value="' + post.id + '"]', chosen ) ) {
					return;
				}
				var li = document.createElement( 'li' );
				var id = document.createElement( 'input' );
				id.type = 'hidden';
				id.name = 'ids[]';
				id.value = post.id;
				var remove = document.createElement( 'button' );
				remove.type = 'button';
				remove.className = 'button-link button-link-delete';
				remove.textContent = 'Remove';
				li.append( id, plain( post.title ) + ' ', remove );
				chosen.appendChild( li );
			} );
			return button;
		} );
	}
} )( window.fwtkSettings );
