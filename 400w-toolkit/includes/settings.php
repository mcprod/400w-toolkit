<?php
/**
 * The Toolkit's own screens: Features, Branding, User access, and Code snippets.
 *
 * @package FourWestToolkit
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	static function () {
		add_menu_page( '400 West Toolkit', '400 West Toolkit', fwtk_cap(), FWTK_PAGE, 'fwtk_render_page', 'dashicons-admin-generic', 81 );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( FWTK_FILE ),
	static fn( $links ) => array_merge( array( '<a href="' . esc_url( fwtk_url() ) . '">' . esc_html__( 'Settings' ) . '</a>' ), $links )
);

/**
 * The tabs, in order.
 */
function fwtk_tabs() {
	return array(
		'features' => 'Features',
		'branding' => 'Branding',
		'access'   => 'User access',
		'snippets' => 'Code snippets',
	);
}

/**
 * The open tab.
 */
function fwtk_tab() {
	$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Picks a screen.
	return isset( fwtk_tabs()[ $tab ] ) ? $tab : 'features';
}

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( 'toplevel_page_' . FWTK_PAGE !== $hook ) {
			return;
		}
		$tab = fwtk_tab();
		if ( 'branding' === $tab ) {
			wp_enqueue_media();
		}
		$editor = 'snippets' === $tab ? wp_enqueue_code_editor( array( 'type' => 'text/x-php' ) ) : false;
		fwtk_enqueue_fonts();
		wp_enqueue_style( 'fwtk-settings', FWTK_URL . 'assets/settings.css', array(), FWTK_VERSION );
		if ( ! fwtk_on( 'dashboard' ) ) {
			wp_add_inline_style( 'fwtk-settings', fwtk_css_vars() );
		}
		wp_enqueue_script( 'fwtk-settings', FWTK_URL . 'assets/settings.js', array( 'wp-api-fetch' ), FWTK_VERSION, true );
		wp_localize_script(
			'fwtk-settings',
			'fwtkSettings',
			array(
				'codeEditor' => $editor,
				'accessUrl'  => fwtk_url( 'access', array( 'subject' => 'user:' ) ),
			)
		);
	},
	101
);

/* ------------------------------------------------------------------------- *
 * Saving
 * ------------------------------------------------------------------------- */

/**
 * Checks that a form was sent by someone who may change the Toolkit.
 *
 * @param string $action Nonce action.
 */
function fwtk_guard( $action ) {
	if ( ! current_user_can( fwtk_cap() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.' ), 403 );
	}
	check_admin_referer( $action );
}

/**
 * Goes back to a tab with a message.
 *
 * @param string $tab  Tab.
 * @param string $done Message key.
 * @param array  $args Extra query arguments.
 */
function fwtk_back( $tab, $done, $args = array() ) {
	wp_safe_redirect( fwtk_url( $tab, $args + array( 'done' => $done ) ) );
	exit;
}

add_action(
	'admin_post_fwtk_features',
	static function () {
		fwtk_guard( 'fwtk_features' );
		$on = array();
		foreach ( array_keys( fwtk_features() ) as $key ) {
			$on[ $key ] = empty( $_POST['on'][ $key ] ) ? 0 : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in fwtk_guard().
		}
		// The login only moves to an address that works.
		$slug    = isset( $_POST['login_slug'] ) && is_string( $_POST['login_slug'] ) ? sanitize_title( wp_unslash( $_POST['login_slug'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in fwtk_guard().
		$problem = $on['loginurl'] ? fwtk_login_slug_problem( $slug ) : '';
		if ( $problem ) {
			$on['loginurl'] = '' === fwtk_login_slug() || ! fwtk_on( 'loginurl' ) ? 0 : 1; // Keeps the address that is in use.
		} elseif ( $on['loginurl'] ) {
			update_option( 'fwtk_login_slug', $slug );
		}
		update_option( 'fwtk_features', $on );
		fwtk_add_options();
		if ( $problem ) {
			fwtk_back( 'features', strlen( $slug ) < 5 || 0 === strpos( $problem, 'Pick' ) ? 'slugweak' : 'slugused' );
		}
		fwtk_back( 'features', 'saved' );
	}
);

add_action(
	'admin_post_fwtk_brand',
	static function () {
		fwtk_guard( 'fwtk_brand' );
		$sent  = isset( $_POST['brand'] ) ? (array) wp_unslash( $_POST['brand'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Checked in fwtk_guard(), sanitized below.
		$brand = fwtk_brand();
		$wrong = false;
		foreach ( fwtk_brand_defaults() as $key => $default ) {
			$value = isset( $sent[ $key ] ) && is_scalar( $sent[ $key ] ) ? trim( (string) $sent[ $key ] ) : '';
			if ( is_int( $default ) ) {
				$brand[ $key ] = 'login_overlay_opacity' === $key ? min( 100, absint( $value ) ) : absint( $value );
			} elseif ( '#' === substr( $default, 0, 1 ) ) {
				$color         = sanitize_hex_color( $value );
				$brand[ $key ] = $color ? $color : $brand[ $key ];
			} elseif ( 0 === strpos( $key, 'font_' ) ) {
				$match = '';
				foreach ( array_keys( fwtk_fonts() ) as $family ) {
					$match = 0 === strcasecmp( $family, $value ) ? $family : $match;
				}
				$wrong         = $wrong || ( '' !== $value && '' === $match );
				$brand[ $key ] = '' === $value ? '' : ( $match ? $match : $brand[ $key ] );
			} elseif ( 'support_url' === $key ) {
				$value         = is_email( $value ) ? 'mailto:' . $value : $value;
				$brand[ $key ] = '' === $value ? '' : esc_url_raw( $value, array( 'http', 'https', 'mailto', 'tel' ) );
			} else {
				$brand[ $key ] = 'login_message' === $key ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			}
		}
		update_option( 'fwtk_brand', $brand );
		update_option( 'fwtk_font_weights', array_intersect_key( fwtk_fonts(), array_flip( array( $brand['font_head'], $brand['font_body'] ) ) ) );
		$drawn = fwtk_draw_pattern( $brand );
		fwtk_back( 'branding', $wrong ? 'font' : ( $drawn ? 'saved' : 'pattern' ) );
	}
);

/**
 * Makes the repeating logo pattern and stores it with the site's uploads.
 *
 * @param array $brand Branding settings.
 * @return bool False when a pattern was asked for but could not be made.
 */
function fwtk_draw_pattern( $brand ) {
	if ( ! $brand['login_pattern'] && ! $brand['side_pattern'] ) {
		return true;
	}
	$id   = $brand['logo_light'] ? $brand['logo_light'] : $brand['logo'];
	$file = $id ? get_attached_file( $id ) : '';
	$size = $id ? image_get_intermediate_size( $id, 'medium' ) : false;
	if ( $size && $file && is_readable( path_join( dirname( $file ), $size['file'] ) ) ) {
		$file = path_join( dirname( $file ), $size['file'] );
	}
	// The logo is drawn 44px wide, so a small copy is enough and keeps every page light.
	$small = '';
	$mime  = (string) get_post_mime_type( $id );
	$image = $file && is_readable( $file ) ? wp_get_image_editor( $file ) : new WP_Error();
	if ( ! is_wp_error( $image ) ) {
		$image->resize( 132, 132 );
		$temp = wp_tempnam( 'fwtk' );
		$copy = $image->save( $temp, $mime ); // The same format, so transparency is kept.
		wp_delete_file( $temp ); // The copy gets its own name, with the right extension.
		if ( ! is_wp_error( $copy ) ) {
			$small = $copy['path'];
			$mime  = $copy['mime-type'];
			$file  = $small;
		}
	}
	if ( ! $file || ! is_readable( $file ) || filesize( $file ) > 100 * KB_IN_BYTES ) {
		update_option( 'fwtk_pattern', '' );
		return false;
	}
	$data = 'data:' . esc_attr( $mime ) . ';base64,' . base64_encode( file_get_contents( $file ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions, WordPress.WP.AlternativeFunctions -- Embeds a local image.
	$svg  = '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="120" viewBox="0 0 120 120"><image id="a" x="8" y="8" width="44" height="44" preserveAspectRatio="xMidYMid meet" href="' . $data . '"/><use href="#a" x="60" y="60"/></svg>';
	if ( $small ) {
		wp_delete_file( $small );
	}

	$uploads = wp_upload_dir();
	$path    = '/400w-toolkit/pattern-' . substr( md5( $svg ), 0, 10 ) . '.svg';
	if ( ! wp_mkdir_p( $uploads['basedir'] . '/400w-toolkit' ) || false === file_put_contents( $uploads['basedir'] . $path, $svg ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Writes to uploads.
		return false;
	}
	$old = (string) get_option( 'fwtk_pattern', '' );
	if ( $old && $old !== $path && preg_match( '#^/400w-toolkit/pattern-[0-9a-f]{10}\.svg$#', $old ) ) {
		wp_delete_file( $uploads['basedir'] . $old );
	}
	update_option( 'fwtk_pattern', $path );
	return true;
}

/**
 * Checks a subject such as "role:editor" or "user:12".
 *
 * @param string $subject Subject.
 * @return string The subject, or '' when it doesn't exist.
 */
function fwtk_valid_subject( $subject ) {
	list( $kind, $id ) = array_pad( explode( ':', (string) $subject, 2 ), 2, '' );
	if ( 'role' === $kind ) {
		return isset( wp_roles()->roles[ $id ] ) ? $subject : '';
	}
	return 'user' === $kind && ctype_digit( $id ) && get_userdata( (int) $id ) ? $subject : '';
}

/**
 * Cleans a list of dashboard links.
 *
 * @param mixed $links Links from the form.
 */
function fwtk_clean_links( $links ) {
	$out = array();
	foreach ( array_slice( is_array( $links ) ? $links : array(), 0, 30 ) as $link ) {
		$link  = array_map( static fn( $value ) => is_scalar( $value ) ? (string) $value : '', (array) $link ) + fwtk_link( array( '', '', '', '' ) );
		$label = sanitize_text_field( $link['label'] );
		$url   = trim( $link['url'] );
		if ( ! preg_match( '/^fwtk-edit:\d+$/', $url ) ) {
			$url = preg_match( '#^[\w-]+\.php(\?|$)#', $url ) ? sanitize_text_field( $url ) : esc_url_raw( $url );
		}
		if ( '' !== $label && '' !== $url ) {
			$out[] = fwtk_link( array( $label, sanitize_text_field( $link['desc'] ), $url, isset( fwtk_icons()[ $link['icon'] ] ) ? $link['icon'] : 'link' ) );
		}
	}
	return $out;
}

add_action(
	'admin_post_fwtk_access',
	static function () {
		fwtk_guard( 'fwtk_access' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Checked in fwtk_guard(), sanitized below.
		$subject = fwtk_valid_subject( isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '' );
		$state   = json_decode( isset( $_POST['state'] ) && is_string( $_POST['state'] ) ? wp_unslash( $_POST['state'] ) : '', true );
		$reset   = ! empty( $_POST['reset'] );
		// phpcs:enable
		if ( '' === $subject || ( ! $reset && ( ! is_array( $state ) || ! isset( $state['known'], $state['hidden'] ) ) ) ) {
			fwtk_back( 'access', 'failed' );
		}
		$all = (array) get_option( 'fwtk_access', array() );
		if ( $reset ) {
			unset( $all[ $subject ] );
			update_option( 'fwtk_access', $all );
			fwtk_back( 'access', 'reset', array( 'subject' => $subject ) );
		}
		$clean  = static fn( $keys ) => array_values( array_unique( array_map( 'wp_kses_no_null', array_filter( (array) $keys, 'is_string' ) ) ) );
		$hidden = $clean( $state['hidden'] );
		// Keep choices about menu items that aren't there now, such as those of a plugin that is off.
		if ( isset( $all[ $subject ] ) ) {
			$hidden = array_values( array_unique( array_merge( $hidden, array_diff( $all[ $subject ]['hidden'], $clean( $state['known'] ) ) ) ) );
		}
		$dash = isset( $state['dash'] ) && is_array( $state['dash'] ) ? $state['dash'] : null;

		$all[ $subject ] = array(
			'hidden' => $hidden,
			'dash'   => $dash ? array(
				'tiles'     => fwtk_clean_links( isset( $dash['tiles'] ) ? $dash['tiles'] : array() ),
				'recent'    => empty( $dash['recent'] ) ? 0 : 1,
				'shortcuts' => fwtk_clean_links( isset( $dash['shortcuts'] ) ? $dash['shortcuts'] : array() ),
				'widgets'   => array_map( 'sanitize_text_field', $clean( isset( $dash['widgets'] ) ? $dash['widgets'] : array() ) ),
			) : null,
		);
		update_option( 'fwtk_access', $all );
		fwtk_back( 'access', 'saved', array( 'subject' => $subject ) );
	}
);

add_action(
	'admin_post_fwtk_snippet',
	static function () {
		fwtk_guard( 'fwtk_snippet' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Checked in fwtk_guard(). Code is kept exactly as typed.
		$sent = wp_unslash( $_POST );
		// phpcs:enable
		$all = fwtk_snippets();
		$sent = array_filter( $sent, static fn( $value, $key ) => 'ids' === $key || is_string( $value ), ARRAY_FILTER_USE_BOTH );
		$id   = isset( $sent['id'] ) && isset( $all[ $sent['id'] ] ) ? $sent['id'] : 's' . strtolower( wp_generate_password( 8, false ) );
		$one = static fn( $key, $allowed ) => isset( $sent[ $key ] ) && isset( $allowed[ $sent[ $key ] ] ) ? $sent[ $key ] : key( $allowed );

		$code  = isset( $sent['code'] ) ? str_replace( "\r\n", "\n", (string) $sent['code'] ) : '';
		$title = isset( $sent['title'] ) ? sanitize_text_field( $sent['title'] ) : '';
		$error = fwtk_snippet_check( $code );

		$all[ $id ] = array(
			'title'  => '' !== $title ? $title : __( 'Untitled snippet', '400w-toolkit' ),
			'code'   => $code,
			'active' => '' === $error && ! empty( $sent['active'] ) ? 1 : 0,
			'scope'  => $one( 'scope', fwtk_snippet_scopes() ),
			'ids'    => array_values( array_filter( array_map( 'absint', isset( $sent['ids'] ) ? (array) $sent['ids'] : array() ) ) ),
			'run'    => $one( 'run', fwtk_snippet_runs() ),
			'error'  => $error,
		);
		if ( 'admin' === $all[ $id ]['scope'] && in_array( $all[ $id ]['run'], array( 'before', 'after' ), true ) ) {
			$all[ $id ]['run'] = 'now';
		}
		update_option( 'fwtk_snippets', $all );
		fwtk_back( 'snippets', $error ? 'syntax' : 'saved', array( 'edit' => $id ) );
	}
);

add_action(
	'admin_post_fwtk_snippet_do',
	static function () {
		$id = isset( $_REQUEST['id'] ) ? sanitize_key( $_REQUEST['id'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked next.
		$do = isset( $_REQUEST['do'] ) ? sanitize_key( $_REQUEST['do'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked next.
		fwtk_guard( 'fwtk_snippet_' . $id );
		$all = fwtk_snippets();
		if ( isset( $all[ $id ] ) && 'delete' === $do ) {
			unset( $all[ $id ] );
		} elseif ( isset( $all[ $id ] ) && 'toggle' === $do ) {
			$error = fwtk_snippet_check( $all[ $id ]['code'] );

			$all[ $id ]['active'] = ! $error && ! $all[ $id ]['active'] ? 1 : 0;
			$all[ $id ]['error']  = $error;
		}
		update_option( 'fwtk_snippets', $all );
		fwtk_back( 'snippets', 'delete' === $do ? 'deleted' : 'saved' );
	}
);

/* ------------------------------------------------------------------------- *
 * Screens
 * ------------------------------------------------------------------------- */

/**
 * Prints the page.
 */
function fwtk_render_page() {
	$tab      = fwtk_tab();
	$done     = isset( $_GET['done'] ) ? sanitize_key( $_GET['done'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Picks a message.
	$messages = array(
		'saved'   => array( 'success', 'Your changes are saved.' ),
		'reset'   => array( 'success', 'Custom settings removed. The defaults apply again.' ),
		'deleted' => array( 'success', 'The snippet was deleted.' ),
		'failed'  => array( 'error', 'Nothing was saved because the form did not arrive complete. Reload the page and try again.' ),
		'slugweak' => array( 'error', 'The login address was not changed. Pick one that has at least 5 characters and isn\'t easy to guess. The other switches are saved.' ),
		'slugused' => array( 'error', 'The login address was not changed because something on this site already uses it. The other switches are saved.' ),
		'font'    => array( 'warning', 'Saved, except for a font that isn\'t in Google Fonts. Pick one from the list.' ),
		'pattern' => array( 'warning', 'Saved, but the logo pattern couldn\'t be made. Add a logo smaller than 100 KB and save again.' ),
		'syntax'  => array( 'error', 'Saved, but switched off because the code has an error. See below.' ),
	);
	echo '<div class="wrap fwtk-set"><h1>400 West Toolkit</h1>';
	echo '<nav class="fwtk-tabs" aria-label="Toolkit sections">';
	foreach ( fwtk_tabs() as $key => $label ) {
		echo '<a href="' . esc_url( fwtk_url( $key ) ) . '"' . ( $key === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
	}
	echo '</nav><hr class="wp-header-end">';
	if ( isset( $messages[ $done ] ) ) {
		wp_admin_notice(
			esc_html( $messages[ $done ][1] ),
			array(
				'type'        => $messages[ $done ][0],
				'dismissible' => true,
			)
		);
	}
	call_user_func( 'fwtk_render_' . $tab );
	echo '</div>';
}

/**
 * Opens a settings form.
 *
 * @param string $action Admin action.
 * @param string $class  Class name.
 */
function fwtk_form( $action, $class = '' ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $class ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	wp_nonce_field( $action );
}

/**
 * Says that a feature is off, with a link to turn it on.
 *
 * @param string $feature Feature key.
 */
function fwtk_off_note( $feature ) {
	if ( ! fwtk_on( $feature ) ) {
		echo '<p class="fwtk-note">' . esc_html( fwtk_features()[ $feature ][0] ) . ' is turned off, so nothing here takes effect yet. <a href="' . esc_url( fwtk_url() ) . '">Turn it on under Features</a>.</p>';
	}
}

/**
 * Features tab.
 */
function fwtk_render_features() {
	fwtk_form( 'fwtk_features', 'fwtk-narrow' );
	echo '<ul class="fwtk-features">';
	foreach ( fwtk_features() as $key => $feature ) {
		echo '<li><label class="fwtk-switch"><input type="checkbox" role="switch" name="on[' . esc_attr( $key ) . ']" value="1"' . checked( fwtk_on( $key ), true, false ) . '><span class="fwtk-switch-text"><strong>' . esc_html( $feature[0] ) . '</strong><span>' . esc_html( $feature[1] ) . '</span></span></label>';
		if ( $feature[2] ) {
			echo '<a href="' . esc_url( fwtk_url( $feature[2] ) ) . '" aria-label="' . esc_attr( 'Settings for ' . $feature[0] ) . '">Settings</a>';
		}
		if ( 'loginurl' === $key ) {
			fwtk_render_login_slug();
		} elseif ( 'usernames' === $key && fwtk_on( 'usernames' ) ) {
			fwtk_render_username_notes();
		}
		echo '</li>';
	}
	echo '</ul><p class="fwtk-save"><button class="button button-primary button-hero">Save changes</button></p></form>';
}

/**
 * What the Hide usernames switch can't fix by itself.
 */
function fwtk_render_username_notes() {
	global $wpdb;
	$people = $wpdb->get_results( "SELECT ID, display_name FROM $wpdb->users WHERE display_name = user_login ORDER BY ID LIMIT 10" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Only on this screen.
	if ( $people ) {
		$links = array();
		foreach ( $people as $person ) {
			$links[] = '<a href="' . esc_url( get_edit_user_link( $person->ID ) ) . '">' . esc_html( $person->display_name ) . '</a>';
		}
		echo '<p class="fwtk-slug">These people show their username as their public name: ' . implode( ', ', $links ) . '. Open each one and change "Display name publicly as".</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
	}
	if ( false !== strpos( (string) get_option( 'permalink_structure' ), '%author%' ) ) {
		echo '<p class="fwtk-slug">Your post addresses include the author\'s username. Change that in <a href="' . esc_url( admin_url( 'options-permalink.php' ) ) . '">Permalinks</a>.</p>';
	}
}

/**
 * The address field under the Custom login address switch.
 */
function fwtk_render_login_slug() {
	$slug = fwtk_login_slug();
	$base = str_replace( 'fwtk-slug', '', untrailingslashit( fwtk_login_address( 'fwtk-slug' ) ) );
	echo '<div class="fwtk-slug"' . ( fwtk_on( 'loginurl' ) ? '' : ' hidden' ) . '><label for="fwtk-slug">Login address</label><span><span>' . esc_html( $base ) . '</span><input type="text" id="fwtk-slug" name="login_slug" value="' . esc_attr( '' !== $slug ? $slug : 'team-' . strtolower( wp_generate_password( 5, false ) ) ) . '" maxlength="60" spellcheck="false" autocomplete="off" aria-describedby="fwtk-slug-help"></span>';
	if ( fwtk_login_moved() ) {
		echo '<p>Log in at <a href="' . esc_url( fwtk_login_address() ) . '">' . esc_html( fwtk_login_address() ) . '</a></p>';
	}
	echo '<p class="description" id="fwtk-slug-help">Bookmark the new address and tell everyone who logs in. If you lose it, add define( \'FWTK_DEFAULT_LOGIN\', true ); to wp-config.php to bring wp-login.php back.</p></div>';
}

/**
 * Prints one branding field.
 *
 * @param string $key   Setting.
 * @param string $label Label.
 * @param string $type  color, range, image, font, text, textarea, or check.
 * @param string $help  Hint.
 */
function fwtk_field( $key, $label, $type, $help = '' ) {
	$value = fwtk_brand( $key );
	$id    = 'fwtk-' . $key;
	$name  = 'brand[' . $key . ']';
	$hint  = '' === $help ? '' : ' aria-describedby="' . $id . '-help"';
	echo '<div class="fwtk-field fwtk-field-' . esc_attr( $type ) . '">';
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- IDs and names are fixed; values are escaped.
	if ( 'check' === $type ) {
		echo "<label><input type='checkbox' id='$id' name='$name' value='1'$hint" . checked( $value, 1, false ) . '> ' . esc_html( $label ) . '</label>';
	} elseif ( 'image' === $type ) {
		$url = $value ? wp_get_attachment_image_url( $value, 'medium' ) : '';
		echo "<span class='fwtk-label' id='$id-label'>" . esc_html( $label ) . "</span><div class='fwtk-image' data-key='" . esc_attr( $key ) . "' role='group' aria-labelledby='$id-label'><input type='hidden' name='$name' value='" . (int) $value . "'><img src='" . esc_url( $url ) . "' alt=''" . ( $url ? '' : ' hidden' ) . "><button type='button' class='button fwtk-pick'>" . ( $url ? 'Change' : 'Choose image' ) . "</button><button type='button' class='button-link fwtk-clear'" . ( $url ? '' : ' hidden' ) . '>Remove</button></div>';
	} else {
		echo "<label for='$id'>" . esc_html( $label ) . '</label>';
		if ( 'color' === $type ) {
			echo "<span class='fwtk-color'><input type='color' value='" . esc_attr( $value ) . "' aria-label='" . esc_attr( $label ) . " picker' tabindex='-1'><input type='text' id='$id' name='$name' value='" . esc_attr( $value ) . "' pattern='#?[0-9a-fA-F]{3}([0-9a-fA-F]{3})?' maxlength='7' spellcheck='false' data-key='" . esc_attr( $key ) . "'$hint></span>";
		} elseif ( 'range' === $type ) {
			echo "<span class='fwtk-range'><input type='range' id='$id' name='$name' min='0' max='100' step='5' value='" . (int) $value . "' data-key='" . esc_attr( $key ) . "'$hint><output for='$id'>" . (int) $value . '%</output></span>';
		} elseif ( 'textarea' === $type ) {
			echo "<textarea id='$id' name='$name' rows='2' data-key='" . esc_attr( $key ) . "'$hint>" . esc_textarea( $value ) . '</textarea>';
		} else {
			$extra = 'font' === $type ? " list='fwtk-fonts' placeholder='Start typing a font name' autocomplete='off'" : '';
			echo "<input type='text' id='$id' name='$name' value='" . esc_attr( $value ) . "' data-key='" . esc_attr( $key ) . "'$extra$hint>";
		}
	}
	if ( '' !== $help ) {
		echo "<p class='description' id='$id-help'>" . esc_html( $help ) . '</p>';
	}
	// phpcs:enable
	echo '</div>';
}

/**
 * Branding tab.
 */
function fwtk_render_branding() {
	if ( ! fwtk_on( 'login' ) && ! fwtk_on( 'dashboard' ) ) {
		echo '<p class="fwtk-note">White-label login and dashboard are both turned off, so nothing here takes effect yet. <a href="' . esc_url( fwtk_url() ) . '">Turn them on under Features</a>.</p>';
	}
	fwtk_form( 'fwtk_brand', 'fwtk-brand-form' );
	echo '<div class="fwtk-brand-fields">';
	$groups = array(
		'Logo'                   => array(
			array( 'logo', 'Logo', 'image', 'Shown on the left side of the login box. A transparent PNG works best.' ),
			array( 'logo_light', 'Logo for dark backgrounds (optional)', 'image', 'A white or light version for the sidebar.' ),
			array( 'name', 'Name', 'text', 'Shown on the login screen, and in the sidebar until there is a logo. Leave empty to use the site title.' ),
		),
		'Colors and fonts'       => array(
			array( 'text', 'Text', 'color' ),
			array( 'button', 'Buttons and links', 'color' ),
			array( 'bar_bg', 'Admin bar', 'color' ),
			array( 'font_head', 'Primary font (headings)', 'font' ),
			array( 'font_body', 'Secondary font (everything else)', 'font', 'Any font from Google Fonts.' ),
		),
		'Login screen'           => array(
			array( 'login_bg', 'Background color', 'color' ),
			array( 'login_image', 'Background image (optional)', 'image', 'Covers the background color.' ),
			array( 'login_overlay', 'Image overlay color', 'color', 'A layer of color over the background image.' ),
			array( 'login_overlay_opacity', 'Image overlay opacity', 'range' ),
			array( 'login_pattern', 'Repeat the logo as a faint pattern on the background', 'check', 'Used when there is no background image. Shows after you save.' ),
			array( 'login_panel', 'Left side of the login box', 'color' ),
			array( 'login_message', 'Message (optional)', 'textarea' ),
		),
		'Dashboard sidebar'      => array(
			array( 'side_bg', 'Background color', 'color' ),
			array( 'side_image', 'Background image (optional)', 'image', 'The background color stays over the image as a tint, so the menu is easy to read.' ),
			array( 'side_pattern', 'Repeat the logo as a faint pattern on the sidebar', 'check', 'Used when there is no background image. Shows after you save.' ),
		),
		'Support and admin bar'  => array(
			array( 'support_label', 'Support link text (optional)', 'text', 'For example, "Contact 400 West". Appears on the login screen and at the bottom of the sidebar.' ),
			array( 'support_url', 'Support link', 'text', 'A web address, email address, or tel: number.' ),
			array( 'bar_plugins', 'Show other plugins\' admin bar items to everyone', 'check', 'When off, only administrators see them.' ),
		),
	);
	foreach ( $groups as $title => $fields ) {
		echo '<fieldset><legend>' . esc_html( $title ) . '</legend>';
		foreach ( $fields as $field ) {
			fwtk_field( ...$field );
		}
		echo '</fieldset>';
	}
	$colors = array_filter( fwtk_brand_defaults(), static fn( $value ) => is_string( $value ) && '#' === substr( $value, 0, 1 ) );
	echo '<p><button type="button" class="button fwtk-default-colors" data-colors="' . esc_attr( wp_json_encode( $colors ) ) . '">Use the default gray colors</button> <small>Nothing changes until you save.</small></p>';
	echo '<datalist id="fwtk-fonts">';
	foreach ( array_keys( fwtk_fonts() ) as $family ) {
		echo '<option value="' . esc_attr( $family ) . '">';
	}
	echo '</datalist><p class="fwtk-save"><button class="button button-primary button-hero">Save changes</button></p></div>';
	?>
	<aside class="fwtk-preview" aria-label="Preview">
		<h2>Preview</h2>
		<div class="fwtk-pv-login" aria-hidden="true">
			<div class="fwtk-pv-card">
				<div class="fwtk-pv-panel"><span class="fwtk-pv-logo"></span><b class="fwtk-pv-name" data-site="<?php echo esc_attr( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?>"></b><span class="fwtk-pv-message"></span></div>
				<div class="fwtk-pv-form"><i></i><i></i><u>Log In</u></div>
			</div>
		</div>
		<div class="fwtk-pv-dash" aria-hidden="true">
			<div class="fwtk-pv-bar"></div>
			<div class="fwtk-pv-side"><span class="fwtk-pv-logo"></span><b class="fwtk-pv-name"></b><em>Dashboard</em><span>Posts</span><span>Pages</span></div>
			<div class="fwtk-pv-main"><b>Hello, Maria</b><div><s></s><s></s><s></s></div><p>Pick up where you left off</p></div>
		</div>
		<p class="fwtk-warn" role="status"></p>
		<p><a href="<?php echo esc_url( wp_login_url() ); ?>">Open the login screen</a> in a private window to see it without logging out.</p>
	</aside>
	</form>
	<?php
}

/**
 * Plain text of a menu label, without count bubbles.
 *
 * @param string $label Label from WordPress.
 */
function fwtk_menu_text( $label ) {
	$label = preg_replace( '#<span[^>]*(?:count|awaiting|update-plugins|screen-reader)[^>]*>.*#s', '', (string) $label );
	return trim( html_entity_decode( wp_strip_all_tags( $label ), ENT_QUOTES, 'UTF-8' ) );
}

/**
 * The whole menu as the administrator sees it: key, label, capability, address, children.
 */
function fwtk_menu_tree() {
	list( $menu, $submenu ) = isset( $GLOBALS['fwtk_full_menu'] ) ? $GLOBALS['fwtk_full_menu'] : array( array(), array() );
	ksort( $menu, SORT_NUMERIC );
	$tree = array();
	$old  = in_array( 'elementor-home', array_column( $menu, 2 ), true ) ? FWTK_ELEMENTOR_OLD : array();
	foreach ( $menu as $item ) {
		$label = fwtk_menu_text( $item[0] );
		if ( '' === $label || ! current_user_can( $item[1] ) || false !== strpos( isset( $item[4] ) ? $item[4] : '', 'wp-menu-separator' ) || in_array( $item[2], array_merge( array( 'index.php', FWTK_PAGE ), $old ), true ) ) {
			continue;
		}
		$key      = fwtk_menu_key( $item[2] );
		$children = array();
		foreach ( isset( $submenu[ $item[2] ] ) ? $submenu[ $item[2] ] : array() as $child ) {
			$text = fwtk_menu_text( $child[0] );
			if ( '' !== $text && current_user_can( $child[1] ) && 'profile.php' !== $child[2] ) {
				$children[ fwtk_menu_key( $child[2] ) ] = array( // By key, because some plugins list a page twice.
					'key'   => $key . '>' . fwtk_menu_key( $child[2] ),
					'label' => $text,
					'cap'   => $child[1],
					'url'   => fwtk_menu_link( $child[2], $item[2] ),
				);
			}
		}
		$tree[] = array(
			'key'      => $key,
			'label'    => $label,
			'cap'      => $item[1],
			'url'      => fwtk_menu_link( $item[2], '' ),
			'children' => array_values( $children ),
		);
	}
	return $tree;
}

/**
 * The address a menu item opens, relative to wp-admin.
 *
 * @param string $slug   Menu slug.
 * @param string $parent Parent slug.
 */
function fwtk_menu_link( $slug, $parent ) {
	$key = fwtk_menu_key( $slug );
	if ( ! get_plugin_page_hook( $slug, $parent ? $parent : 'admin.php' ) ) {
		return $key;
	}
	$file = strtok( $parent, '?' );
	if ( $parent && 'admin.php' !== $file && is_file( ABSPATH . 'wp-admin/' . $file ) ) {
		return $parent . ( false === strpos( $parent, '?' ) ? '?' : '&' ) . 'page=' . $key;
	}
	return 'admin.php?page=' . $key;
}

/**
 * Loads the names of all dashboard widgets.
 */
function fwtk_known_widgets() {
	require_once ABSPATH . 'wp-admin/includes/dashboard.php';
	$screen = get_current_screen();
	set_current_screen( 'dashboard' );
	ob_start();
	wp_dashboard_setup(); // Stores the names, in fwtk_filter_widgets().
	ob_end_clean();
	$GLOBALS['current_screen'] = $screen; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Puts back the real screen.
	return array_filter( (array) get_option( 'fwtk_widgets', array() ) );
}

/**
 * A stand-in person who has only one role's permissions.
 *
 * @param WP_Role $role Role.
 */
function fwtk_role_user( $role ) {
	$user          = new WP_User();
	$user->roles   = array( $role->name );
	$user->caps    = array( $role->name => true );
	$user->allcaps = array( $role->name => true ) + $role->capabilities;
	return $user;
}

/**
 * User access tab.
 */
function fwtk_render_access() {
	$subject = fwtk_valid_subject( isset( $_GET['subject'] ) ? sanitize_text_field( wp_unslash( $_GET['subject'] ) ) : 'role:editor' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Picks what to show.
	if ( '' === $subject ) {
		$subject = 'role:' . key( wp_roles()->roles );
	}
	list( $kind, $id ) = explode( ':', $subject, 2 );

	$saved   = fwtk_access_get( $subject );
	$hidden  = $saved ? $saved['hidden'] : array();
	$is_user = 'user' === $kind;
	$user    = $is_user ? get_userdata( (int) $id ) : null;
	$role    = $is_user ? null : get_role( $id );
	$name    = $is_user ? $user->display_name : translate_user_role( wp_roles()->roles[ $id ]['name'] );
	$can     = $is_user ? $user : fwtk_role_user( $role );
	$can     = static fn( $cap ) => user_can( $can, $cap );
	$roles   = array();
	if ( $is_user ) {
		foreach ( $user->roles as $slug ) {
			$roles[] = translate_user_role( wp_roles()->roles[ $slug ]['name'] );
			$from    = fwtk_access_get( 'role:' . $slug );
			if ( ! $saved && $from ) {
				$hidden = array_merge( $hidden, $from['hidden'] ); // Start from what the person has now.
			}
		}
	}

	fwtk_off_note( 'access' );
	echo '<div class="fwtk-access"><nav class="fwtk-subjects" aria-label="Roles and people"><h2>Roles</h2><ul>';
	$link = static function ( $key, $label ) use ( $subject ) {
		echo '<li><a href="' . esc_url( fwtk_url( 'access', array( 'subject' => $key ) ) ) . '"' . ( $key === $subject ? ' aria-current="true"' : '' ) . '>' . esc_html( $label ) . ( fwtk_access_get( $key ) ? '<span class="fwtk-tag">Customized</span>' : '' ) . '</a></li>';
	};
	foreach ( wp_roles()->roles as $slug => $data ) {
		$link( 'role:' . $slug, translate_user_role( $data['name'] ) );
	}
	echo '</ul><h2>People</h2><ul>';
	$people = array_filter( array_keys( (array) get_option( 'fwtk_access', array() ) ), static fn( $key ) => 0 === strpos( $key, 'user:' ) );
	foreach ( array_unique( array_merge( $people, $is_user ? array( $subject ) : array() ) ) as $key ) {
		$person = get_userdata( (int) substr( $key, 5 ) );
		if ( $person ) {
			$link( $key, $person->display_name );
		}
	}
	echo '</ul><label for="fwtk-find-user">Add a person</label><input type="search" id="fwtk-find-user" placeholder="Name or email" autocomplete="off"><ul id="fwtk-found-users" aria-live="polite"></ul></nav>';

	fwtk_form( 'fwtk_access', 'fwtk-access-form' );
	echo '<input type="hidden" name="subject" value="' . esc_attr( $subject ) . '"><input type="hidden" name="state" value="">';
	echo '<h2 class="fwtk-title">' . esc_html( $name ) . '</h2><p class="description">';
	if ( $is_user ) {
		echo esc_html( sprintf( 'Role: %s. ', $roles ? implode( ', ', $roles ) : 'none' ) ) . ( $saved ? 'These settings replace those of the role.' : 'This person follows their role now. Saving here gives them settings of their own.' );
	} else {
		echo 'Applies to everyone with this role, except people with settings of their own.';
	}
	echo '</p>';

	echo '<h3>Menu</h3><p class="description">Clear a box to hide that item. The page behind it is blocked too. Dashboard and Profile always stay.</p>';
	echo '<p class="fwtk-all"><button type="button" class="button-link" data-all="1">Check all</button><button type="button" class="button-link" data-all="0">Clear all</button></p><ul class="fwtk-tree">';
	$tree = fwtk_menu_tree();
	$box  = static function ( $item, $gone ) use ( $hidden ) {
		echo '<label><input type="checkbox" value="' . esc_attr( $item['key'] ) . '"' . checked( ! $gone && ! in_array( $item['key'], $hidden, true ), true, false ) . '><span>' . esc_html( $item['label'] ) . '</span></label>';
	};
	$more = false;
	foreach ( $tree as $item ) {
		$gone = in_array( $item['key'], $hidden, true );
		$open = $can( $item['cap'] ) || array_filter( $item['children'], static fn( $child ) => $can( $child['cap'] ) );
		$more = $more || ! $open;
		echo $open ? '<li>' : '<li class="fwtk-nocap">';
		$box( $item, false );
		if ( $item['children'] ) {
			echo '<ul>';
			foreach ( $item['children'] as $child ) {
				$more = $more || ! $can( $child['cap'] );
				echo $can( $child['cap'] ) ? '<li>' : '<li class="fwtk-nocap">';
				$box( $child, $gone );
				echo '</li>';
			}
			echo '</ul>';
		}
		echo '</li>';
	}
	echo '</ul>';
	if ( $more ) {
		echo '<p class="fwtk-more"><button type="button" class="button-link" aria-expanded="false">Show items ' . esc_html( $name ) . ' has no WordPress permission for</button></p>';
	}

	fwtk_render_dash_editor( $saved ? $saved['dash'] : null, $is_user ? $user : null, $role, $tree, $name );

	echo '<p class="fwtk-save"><button class="button button-primary button-hero">Save for ' . esc_html( $name ) . '</button>';
	if ( $saved ) {
		echo '<button class="button-link button-link-delete" name="reset" value="1" formnovalidate>Remove custom settings</button>';
	}
	echo '</p></form></div>';
}

/**
 * The dashboard part of the User access tab.
 *
 * @param array|null   $dash Saved dashboard.
 * @param WP_User|null $user Person, when editing one.
 * @param WP_Role|null $role Role, when editing one.
 * @param array        $tree Menu tree.
 * @param string       $name Name of the person or role.
 */
function fwtk_render_dash_editor( $dash, $user, $role, $tree, $name ) {
	$custom = null !== $dash;
	if ( ! $custom ) {
		if ( ! $user ) {
			$user = fwtk_role_user( $role );
		}
		$own  = $user->ID ? fwtk_access_for( $user )['dash'] : null;
		$dash = $own ? $own : array(
			'tiles'     => fwtk_default_tiles( $user ),
			'recent'    => 1,
			'shortcuts' => fwtk_default_shortcuts( $user ),
			'widgets'   => array(),
		);
	}

	$places = array( 'Menu' => array() );
	foreach ( $tree as $item ) {
		foreach ( $item['children'] ? $item['children'] : array( $item ) as $child ) {
			$places['Menu'][ $child['url'] ] = $child['label'] === $item['label'] ? $item['label'] : $item['label'] . ': ' . $child['label'];
		}
	}
	$pages = get_posts(
		array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'numberposts' => 200,
			'orderby'     => 'title',
			'order'       => 'ASC',
		)
	);
	foreach ( $pages as $page ) {
		$places['Edit a page']['fwtk-edit:' . $page->ID] = wp_strip_all_tags( get_the_title( $page ) );
	}

	$select = static function ( $url ) use ( $places ) {
		$found = false;
		$html  = '';
		foreach ( $places as $group => $options ) {
			$html .= '<optgroup label="' . esc_attr( $group ) . '">';
			foreach ( $options as $value => $label ) {
				$found = $found || (string) $value === $url;
				$html .= '<option value="' . esc_attr( $value ) . '"' . selected( (string) $value, $url, false ) . '>' . esc_html( $label ) . '</option>';
			}
			$html .= '</optgroup>';
		}
		$other = ! $found && '' !== $url;
		return '<select data-part="place" aria-label="Opens"><option value="">Choose where it goes</option>' . $html . '<option value="other"' . selected( $other, true, false ) . '>Another address</option></select><input type="text" data-part="url" aria-label="Address" placeholder="https://" value="' . esc_attr( $other ? $url : '' ) . '"' . ( $other ? '' : ' hidden' ) . '>';
	};
	$row = static function ( $link, $tile ) use ( $select ) {
		echo '<li class="fwtk-link"><input type="text" data-part="label" aria-label="Label" placeholder="Label" value="' . esc_attr( $link['label'] ) . '">';
		if ( $tile ) {
			echo '<input type="text" data-part="desc" aria-label="Short description" placeholder="Short description" value="' . esc_attr( $link['desc'] ) . '">';
		}
		echo $select( $link['url'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		if ( $tile ) {
			echo '<select data-part="icon" aria-label="Icon">';
			foreach ( array_diff( array_keys( fwtk_icons() ), array( 'chevron' ) ) as $icon ) {
				echo '<option value="' . esc_attr( $icon ) . '"' . selected( $icon, $link['icon'], false ) . '>' . esc_html( ucfirst( $icon ) ) . '</option>';
			}
			echo '</select>';
		}
		echo '<span class="fwtk-link-tools"><button type="button" class="button-link" data-do="up" aria-label="Move up">&uarr;</button><button type="button" class="button-link" data-do="down" aria-label="Move down">&darr;</button><button type="button" class="button-link button-link-delete" data-do="remove">Remove</button></span></li>';
	};
	$list = static function ( $key, $links, $add ) use ( $row ) {
		echo '<ul class="fwtk-links" data-list="' . esc_attr( $key ) . '">';
		foreach ( $links as $link ) {
			$row( $link, 'tiles' === $key );
		}
		echo '</ul><template data-for="' . esc_attr( $key ) . '">';
		$row( fwtk_link( array( '', '', '', 'star' ) ), 'tiles' === $key );
		echo '</template><p><button type="button" class="button" data-add="' . esc_attr( $key ) . '">' . esc_html( $add ) . '</button></p>';
	};

	echo '<h3>Dashboard</h3>';
	echo '<p class="fwtk-radio"><label><input type="radio" name="dash_mode" value="0"' . checked( $custom, false, false ) . '> Standard, based on what they can edit</label><label><input type="radio" name="dash_mode" value="1"' . checked( $custom, true, false ) . '> Choose what\'s on it</label></p>';
	echo '<div class="fwtk-dash-edit"' . ( $custom ? '' : ' hidden' ) . '>';
	if ( ! fwtk_on( 'dashboard' ) ) {
		echo '<p class="fwtk-note">Quick links and shortcuts need the White-label dashboard feature. Widgets work without it.</p>';
	}
	echo '<h4>Quick links</h4><p class="description">The large tiles at the top. Four fit on one row.</p>';
	$list( 'tiles', $dash['tiles'], 'Add a quick link' );
	echo '<h4>Shortcuts</h4>';
	$list( 'shortcuts', $dash['shortcuts'], 'Add a shortcut' );
	echo '<h4>Also show</h4><ul class="fwtk-checks"><li><label><input type="checkbox" data-recent' . checked( ! empty( $dash['recent'] ), true, false ) . '> "Pick up where you left off" list</label></li>';
	foreach ( fwtk_known_widgets() as $id => $title ) {
		echo '<li><label><input type="checkbox" data-widget value="' . esc_attr( $id ) . '"' . checked( in_array( (string) $id, $dash['widgets'], true ), true, false ) . '> ' . esc_html( $title ) . ' <small>Widget</small></label></li>';
	}
	echo '</ul></div>';
}

/**
 * Where a snippet can run.
 */
function fwtk_snippet_scopes() {
	return array(
		'front'    => 'The whole website',
		'specific' => 'Only on certain pages or posts',
		'admin'    => 'Only in the dashboard (wp-admin)',
		'all'      => 'Everywhere, website and dashboard',
	);
}

/**
 * When a snippet can run.
 */
function fwtk_snippet_runs() {
	return array(
		'now'    => 'Right away (for functions, hooks and filters)',
		'head'   => 'In the page head',
		'before' => 'Before the page content',
		'after'  => 'After the page content',
		'footer' => 'In the footer',
	);
}

/**
 * Code snippets tab.
 */
function fwtk_render_snippets() {
	$all  = fwtk_snippets();
	$edit = isset( $_GET['edit'] ) ? sanitize_key( $_GET['edit'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Picks what to show.
	fwtk_off_note( 'snippets' );
	if ( defined( 'FWTK_SAFE_MODE' ) && FWTK_SAFE_MODE ) {
		echo '<p class="fwtk-note">Safe mode is on in wp-config.php (FWTK_SAFE_MODE), so no snippets run.</p>';
	}
	if ( 'new' === $edit || isset( $all[ $edit ] ) ) {
		fwtk_render_snippet( 'new' === $edit ? '' : $edit, 'new' === $edit ? array() : $all[ $edit ] );
		return;
	}
	echo '<p><a class="button button-primary button-hero" href="' . esc_url( fwtk_url( 'snippets', array( 'edit' => 'new' ) ) ) . '">Add a snippet</a></p>';
	if ( ! $all ) {
		echo '<p>No snippets yet.</p>';
		return;
	}
	echo '<table class="widefat fwtk-table"><thead><tr><th scope="col">Name</th><th scope="col">Runs on</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead><tbody>';
	foreach ( $all as $id => $snippet ) {
		$do    = static fn( $what ) => wp_nonce_url( admin_url( 'admin-post.php?action=fwtk_snippet_do&do=' . $what . '&id=' . $id ), 'fwtk_snippet_' . $id );
		$where = fwtk_snippet_scopes()[ $snippet['scope'] ];
		if ( 'specific' === $snippet['scope'] ) {
			$where = implode( ', ', array_map( static fn( $post ) => wp_strip_all_tags( get_the_title( $post ) ), $snippet['ids'] ) );
			$where = '' === $where ? 'No pages chosen yet' : $where;
		}
		echo '<tr><td><a href="' . esc_url( fwtk_url( 'snippets', array( 'edit' => $id ) ) ) . '"><strong>' . esc_html( $snippet['title'] ) . '</strong></a></td><td>' . esc_html( $where ) . '</td><td>' . ( $snippet['error'] ? '<span class="fwtk-bad">Off because of an error</span>' : ( $snippet['active'] ? 'On' : 'Off' ) ) . '</td><td class="fwtk-actions"><a href="' . esc_url( fwtk_url( 'snippets', array( 'edit' => $id ) ) ) . '">Edit</a><a href="' . esc_url( $do( 'toggle' ) ) . '">' . ( $snippet['active'] ? 'Turn off' : 'Turn on' ) . '</a><a class="fwtk-delete" href="' . esc_url( $do( 'delete' ) ) . '">Delete</a></td></tr>';
	}
	echo '</tbody></table>';
}

/**
 * The form for one snippet.
 *
 * @param string $id      Snippet ID, or '' for a new one.
 * @param array  $snippet Snippet settings.
 */
function fwtk_render_snippet( $id, $snippet ) {
	$snippet += array(
		'title'  => '',
		'code'   => '',
		'active' => 1,
		'scope'  => 'front',
		'ids'    => array(),
		'run'    => 'now',
		'error'  => '',
	);
	echo '<p><a href="' . esc_url( fwtk_url( 'snippets' ) ) . '">&larr; All snippets</a></p>';
	fwtk_form( 'fwtk_snippet', 'fwtk-snippet' );
	echo '<input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
	echo '<div class="fwtk-field"><label for="fwtk-title">Name</label><input type="text" id="fwtk-title" name="title" value="' . esc_attr( $snippet['title'] ) . '" required></div>';
	if ( $snippet['error'] ) {
		echo '<p class="fwtk-bad" role="alert">' . esc_html( $snippet['error'] ) . '</p>';
	}
	echo '<div class="fwtk-field"><label for="fwtk-code">PHP code</label><textarea id="fwtk-code" name="code" rows="16" spellcheck="false">' . esc_textarea( $snippet['code'] ) . '</textarea><p class="description">The opening &lt;?php is optional. A snippet that causes an error is switched off automatically.</p></div>';
	echo '<fieldset class="fwtk-radio"><legend>Runs on</legend>';
	foreach ( fwtk_snippet_scopes() as $key => $label ) {
		echo '<label><input type="radio" name="scope" value="' . esc_attr( $key ) . '"' . checked( $key, $snippet['scope'], false ) . '> ' . esc_html( $label ) . '</label>';
	}
	echo '</fieldset><div class="fwtk-field fwtk-pages"' . ( 'specific' === $snippet['scope'] ? '' : ' hidden' ) . '><label for="fwtk-find-page">Pages and posts</label><ul id="fwtk-chosen">';
	foreach ( $snippet['ids'] as $post ) {
		echo '<li><input type="hidden" name="ids[]" value="' . (int) $post . '">' . esc_html( wp_strip_all_tags( get_the_title( $post ) ) ) . ' <button type="button" class="button-link button-link-delete">Remove</button></li>';
	}
	echo '</ul><input type="search" id="fwtk-find-page" placeholder="Search by title" autocomplete="off"><ul id="fwtk-found-pages" aria-live="polite"></ul></div>';
	echo '<div class="fwtk-field"><label for="fwtk-run">When</label><select id="fwtk-run" name="run">';
	foreach ( fwtk_snippet_runs() as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $key, $snippet['run'], false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></div>';
	echo '<p class="fwtk-save"><label class="fwtk-switch"><input type="checkbox" role="switch" name="active" value="1"' . checked( ! empty( $snippet['active'] ) || $snippet['error'], true, false ) . '><span class="fwtk-switch-text"><strong>Active</strong></span></label><button class="button button-primary button-hero">Save snippet</button></p></form>';
}
