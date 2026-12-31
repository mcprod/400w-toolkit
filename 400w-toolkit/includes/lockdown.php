<?php
/**
 * Two switches that close ways around the login screen: blocking xmlrpc.php, and hiding usernames from visitors.
 *
 * @package FourWestToolkit
 */

defined( 'ABSPATH' ) || exit;

if ( fwtk_on( 'xmlrpc' ) ) {
	// xmlrpc.php sets this before it loads WordPress, so nothing it offers can run.
	if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
		status_header( 403 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		exit( 'Forbidden' );
	}
	remove_action( 'wp_head', 'rsd_link' );
	add_filter( 'pings_open', '__return_false', PHP_INT_MAX );
	add_filter( 'bloginfo_url', static fn( $value, $show ) => 'pingback_url' === $show ? '' : $value, 10, 2 );
	add_filter(
		'wp_headers',
		static function ( $headers ) {
			unset( $headers['X-Pingback'] );
			return $headers;
		}
	);
}

if ( ! fwtk_on( 'usernames' ) ) {
	return;
}

/**
 * Whether the current person works on the site, and so may look up other people.
 */
function fwtk_is_staff() {
	return current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' ) || current_user_can( 'list_users' );
}

// The list of users in the REST API.
add_filter(
	'rest_request_before_callbacks',
	static function ( $response, $handler, $request ) {
		if ( ! preg_match( '#^/wp/v2/users(?:/(\w+))?#i', $request->get_route(), $found ) || fwtk_is_staff() ) {
			return $response;
		}
		$who = isset( $found[1] ) ? strtolower( $found[1] ) : '';
		if ( 'me' === $who || ( is_user_logged_in() && (string) get_current_user_id() === $who ) ) {
			return $response;
		}
		return new WP_Error( 'rest_user_cannot_view', 'Sorry, you are not allowed to list users.', array( 'status' => rest_authorization_required_code() ) );
	},
	10,
	3
);

// Author pages use the person's number instead of their username.
add_filter(
	'author_link',
	static function ( $link, $id ) {
		$pattern = $GLOBALS['wp_rewrite']->get_author_permastruct();
		return $pattern ? home_url( user_trailingslashit( str_replace( '%author%', (string) (int) $id, $pattern ) ) ) : $link;
	},
	1000,
	2
);
add_filter(
	'request',
	static function ( $query ) {
		if ( is_admin() || ! isset( $query['author_name'] ) || '' === $query['author_name'] ) {
			return $query;
		}
		// Post addresses on this site include the author, so posts need it.
		if ( ( ! empty( $query['name'] ) || ! empty( $query['p'] ) ) && false !== strpos( (string) get_option( 'permalink_structure' ), '%author%' ) ) {
			return $query;
		}
		if ( ! is_string( $query['author_name'] ) || ! ctype_digit( $query['author_name'] ) ) {
			return array( 'error' => '404' ); // The same answer whether or not the username exists.
		}
		$query['author'] = $query['author_name'];
		unset( $query['author_name'] );
		return $query;
	},
	1000
);

// CSS classes on comments and author pages.
add_filter( 'comment_class', static fn( $classes ) => array_filter( (array) $classes, static fn( $name ) => 0 !== strpos( (string) $name, 'comment-author-' ) ), 1000 );
add_filter(
	'body_class',
	static function ( $classes ) {
		$author = is_author() ? get_queried_object() : null;
		return $author instanceof WP_User ? array_diff( $classes, array( 'author-' . sanitize_html_class( $author->user_nicename, $author->ID ) ) ) : $classes;
	},
	1000
);

/**
 * Error codes that say whether an account exists.
 */
const FWTK_ACCOUNT_ERRORS = array( 'invalid_username', 'invalid_email', 'incorrect_password', 'application_passwords_disabled', 'application_passwords_disabled_for_user' );

// The login screen gives one answer for a wrong username and a wrong password.
add_filter(
	'wp_login_errors',
	static function ( $errors ) {
		if ( ! is_wp_error( $errors ) ) {
			return $errors;
		}
		if ( array_intersect( $errors->get_error_codes(), FWTK_ACCOUNT_ERRORS ) ) {
			return new WP_Error( 'fwtk_login', '<strong>Error:</strong> The username or password is incorrect. <a href="' . esc_url( wp_lostpassword_url() ) . '">Lost your password?</a>' );
		}
		if ( in_array( 'confirm', $errors->get_error_codes(), true ) ) {
			$errors->remove( 'confirm' );
			$errors->add( 'confirm', 'If that account exists, an email with a link to reset the password is on its way.', 'message' );
		}
		return $errors;
	},
	1000
);
add_filter( 'shake_error_codes', static fn( $codes ) => array_merge( (array) $codes, array( 'fwtk_login' ) ) );

// WordPress answers faster when there is no such account, because it has no password to check. This takes as long.
add_action(
	'wp_login_failed',
	static function ( $username, $error = null ) {
		if ( is_wp_error( $error ) && array_intersect( $error->get_error_codes(), array( 'invalid_username', 'invalid_email' ) ) ) {
			wp_hash_password( 'no such account' );
		}
	},
	10,
	2
);

// Lost password: the same answer whether or not the account exists.
add_action(
	'lost_password',
	static function ( $errors ) {
		$sent = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
		if ( $sent && is_wp_error( $errors ) && $errors->has_errors() && ! array_diff( $errors->get_error_codes(), array( 'invalid_email', 'invalidcombo', 'no_password_reset', 'retrieve_password_email_failure' ) ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- WordPress does the same, and only goes to this site.
			wp_safe_redirect( ! empty( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ? wp_unslash( $_REQUEST['redirect_to'] ) : 'wp-login.php?checkemail=confirm' );
			exit;
		}
	},
	PHP_INT_MAX
);

// Application passwords, which apps use with the REST API.
add_filter(
	'rest_authentication_errors',
	static function ( $result ) {
		return is_wp_error( $result ) && array_intersect( $result->get_error_codes(), FWTK_ACCOUNT_ERRORS ) ? new WP_Error( 'fwtk_login', 'The username or application password is incorrect.', array( 'status' => 401 ) ) : $result;
	},
	1000
);
