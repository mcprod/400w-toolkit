<?php
/**
 * Custom login address. Moves the login screen and hides wp-login.php and wp-admin from visitors.
 *
 * Locked out? Add define( 'FWTK_DEFAULT_LOGIN', true ); to wp-config.php to get wp-login.php back.
 *
 * @package FourWestToolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the custom address is in use.
 */
function fwtk_login_moved() {
	return fwtk_on( 'loginurl' ) && '' !== fwtk_login_slug() && ! ( defined( 'FWTK_DEFAULT_LOGIN' ) && FWTK_DEFAULT_LOGIN );
}

/**
 * The last part of the login address.
 */
function fwtk_login_slug() {
	return (string) get_option( 'fwtk_login_slug', '' );
}

/**
 * The full login address.
 *
 * @param string|null $slug Defaults to the saved one.
 */
function fwtk_login_address( $slug = null ) {
	$slug  = null === $slug ? fwtk_login_slug() : $slug;
	$links = (string) get_option( 'permalink_structure', '' );
	if ( '' === $links ) {
		return home_url( '/?' . $slug );
	}
	$index = 0 === strpos( $links, '/index.php/' ) ? '/index.php/' : '/';
	return home_url( $index . $slug . ( '/' === substr( $links, -1 ) ? '/' : '' ) );
}

/**
 * Whether this request is for the custom login address.
 */
function fwtk_login_requested() {
	if ( '' === (string) get_option( 'permalink_structure', '' ) ) {
		return isset( $_GET[ fwtk_login_slug() ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only looks at the address.
	}
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? strtok( (string) $_SERVER['REQUEST_URI'], '?' ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared.
	$want = (string) wp_parse_url( fwtk_login_address(), PHP_URL_PATH );
	return rtrim( rawurldecode( (string) $uri ), '/' ) === rtrim( $want, '/' );
}

/**
 * Whether the web server started a given file, whatever is added to its address.
 *
 * @param string[] $files File names.
 */
function fwtk_started_from( $files ) {
	$script = isset( $_SERVER['SCRIPT_FILENAME'] ) ? basename( (string) $_SERVER['SCRIPT_FILENAME'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared.
	return in_array( $script, $files, true ) || in_array( basename( (string) current( get_included_files() ) ), $files, true );
}

/**
 * Sends a visitor to the theme's "not found" page.
 */
function fwtk_login_hide() {
	nocache_headers();
	wp_safe_redirect( home_url( '/404/' ) );
	exit;
}

/**
 * Points links to wp-login.php at the custom address.
 *
 * @param string $url Any address.
 */
function fwtk_login_swap( $url ) {
	// The form on password-protected pages is public, so it must not give the address away.
	if ( false === strpos( $url, 'wp-login.php' ) || false !== strpos( $url, 'action=postpass' ) ) {
		return $url;
	}
	$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
	$login = fwtk_login_address();
	if ( '' !== $query ) {
		$login .= ( false === strpos( $login, '?' ) ? '?' : '&' ) . $query;
	}
	return 0 === strpos( $url, 'https:' ) ? set_url_scheme( $login, 'https' ) : $login;
}

/**
 * Stops other pages from sending visitors to the custom address. The sign-up page does, for example.
 *
 * @param string $location Where the visitor is being sent.
 */
function fwtk_login_keep_secret( $location ) {
	$login = untrailingslashit( (string) preg_replace( '#^https?:#', '', fwtk_login_address() ) );
	return is_string( $location ) && false !== strpos( $location, $login ) && ! is_user_logged_in() ? home_url( '/404/' ) : $location;
}

add_action(
	'plugins_loaded',
	static function () {
		if ( ! fwtk_login_moved() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		add_filter( 'site_url', static fn( $url, $path ) => false !== strpos( (string) $path, 'wp-login.php' ) ? fwtk_login_swap( $url ) : $url, 100, 2 );
		add_filter( 'network_site_url', static fn( $url, $path ) => false !== strpos( (string) $path, 'wp-login.php' ) ? fwtk_login_swap( $url ) : $url, 100, 2 );
		// WordPress checks its recovery link before plugins load, so that link only works on wp-login.php.
		add_filter( 'recovery_mode_begin_url', static fn( $url ) => (string) get_option( 'siteurl' ) . '/wp-login.php?' . wp_parse_url( $url, PHP_URL_QUERY ) );
		// Addresses such as /login and /admin would otherwise lead visitors to the custom one.
		remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );

		if ( fwtk_started_from( array( 'wp-login.php' ) ) ) {
			// phpcs:disable WordPress.Security.NonceVerification -- Only looks at which form was sent.
			$sent = array_merge( $_GET, $_POST );
			$form = isset( $sent['action'] ) && 'postpass' === $sent['action'] && ! isset( $_GET['key'] ) && ! isset( $_GET['checkemail'] );
			// phpcs:enable
			if ( ! $form && wp_is_recovery_mode() ) {
				// Someone opened the link WordPress emails when a plugin breaks the site, and WordPress has checked it.
				wp_safe_redirect( add_query_arg( 'action', 'entered_recovery_mode', fwtk_login_address() ) );
				exit;
			} elseif ( ! $form ) {
				fwtk_login_hide();
			}
			return;
		}

		if ( ! is_admin() && fwtk_login_requested() ) {
			$GLOBALS['pagenow']     = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress and other plugins check it.
			$_SERVER['SCRIPT_NAME'] = (string) wp_parse_url( fwtk_login_address(), PHP_URL_PATH ); // Used by is_login().
			// Only here, so that no other page can be made to reveal the address.
			add_filter( 'wp_redirect', 'fwtk_login_swap', 100 );
			add_action( 'wp_loaded', 'fwtk_login_show', PHP_INT_MAX );
			defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true );
			return;
		}
		add_filter( 'wp_redirect', 'fwtk_login_keep_secret', PHP_INT_MAX );
	},
	1
);

/**
 * Shows the login screen at the custom address.
 */
function fwtk_login_show() {
	global $error, $interim_login, $action, $user_login; // wp-login.php expects these to be global.
	require ABSPATH . 'wp-login.php';
	exit;
}

/**
 * Hides wp-admin from people who aren't logged in.
 */
function fwtk_login_hide_admin() {
	if ( is_admin() && fwtk_login_moved() && ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! is_user_logged_in() && ! fwtk_started_from( array( 'admin-ajax.php', 'admin-post.php' ) ) ) {
		fwtk_login_hide();
	}
}
add_action( 'wp_loaded', 'fwtk_login_hide_admin', 0 );
// The Customizer sends visitors to the login screen earlier than the rest of wp-admin does.
add_action(
	'setup_theme',
	static function () {
		if ( isset( $GLOBALS['wp_customize'] ) ) {
			fwtk_login_hide_admin();
		}
	},
	0
);

/**
 * Checks a wanted address.
 *
 * @param string $slug Last part of the address.
 * @return string What is wrong with it, or ''.
 */
function fwtk_login_slug_problem( $slug ) {
	if ( strlen( $slug ) < 5 || in_array( $slug, array( 'login', 'log-in', 'signin', 'sign-in', 'admin', 'dashboard', 'wp-login', 'wp-admin', 'administrator' ), true ) ) {
		return 'Pick a login address that is at least 5 characters long and not easy to guess, such as "login" or "admin".';
	}
	if ( 0 === strpos( $slug, 'wp-' ) || file_exists( ABSPATH . $slug ) || in_array( $slug, $GLOBALS['wp']->public_query_vars, true ) || get_page_by_path( $slug, OBJECT, array_values( get_post_types( array( 'public' => true ) ) ) ) || get_term_by( 'slug', $slug, 'category' ) ) {
		return 'That login address is already used by something on this site. Pick another.';
	}
	// Archive pages, such as /events/.
	foreach ( array_merge( get_post_types( array( 'public' => true ), 'objects' ), get_taxonomies( array( 'public' => true ), 'objects' ) ) as $type ) {
		$base = is_array( $type->rewrite ) && ! empty( $type->rewrite['slug'] ) ? $type->rewrite['slug'] : $type->name;
		if ( in_array( $slug, array( $type->name, trim( $base, '/' ), isset( $type->has_archive ) ? $type->has_archive : '' ), true ) ) {
			return 'That login address is already used by something on this site. Pick another.';
		}
	}
	return '';
}
