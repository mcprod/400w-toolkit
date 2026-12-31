<?php
/**
 * White-label login screen.
 *
 * @package FourWestToolkit
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'login_enqueue_scripts',
	static function () {
		fwtk_enqueue_fonts();
		wp_enqueue_style( 'fwtk-login', FWTK_URL . 'assets/login.css', array( 'login' ), FWTK_VERSION );
		wp_add_inline_style( 'fwtk-login', fwtk_css_vars() );
	},
	20
);

add_filter( 'login_headerurl', static fn() => home_url( '/' ) );
add_filter( 'login_headertext', static fn() => esc_html( fwtk_brand_name() ) );

add_filter(
	'login_body_class',
	static function ( $classes ) {
		$classes[] = 'fwtk-login';
		$brand     = fwtk_brand();
		if ( $brand['login_image'] ) {
			$classes[] = 'fwtk-has-image';
		} elseif ( $brand['login_pattern'] && get_option( 'fwtk_pattern' ) ) {
			$classes[] = 'fwtk-has-pattern';
		}
		return $classes;
	}
);

// "Site Name < Log In - WordPress" becomes "Log In - Site Name".
add_filter(
	'login_title',
	static function ( $title, $page ) {
		return $page . ' &#8211; ' . esc_html( fwtk_brand_name() );
	},
	10,
	2
);

/**
 * Opens the card and prints its left side.
 */
function fwtk_login_open() {
	if ( isset( $GLOBALS['interim_login'] ) && $GLOBALS['interim_login'] ) {
		return; // The small "session expired" pop-up keeps a single column.
	}
	$brand = fwtk_brand();
	echo '<div class="fwtk-card"><div class="fwtk-panel">';
	echo '<div class="fwtk-panel-logo">' . fwtk_logo() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() escapes.
	echo '<div class="fwtk-panel-text"><p class="fwtk-panel-name">' . esc_html( fwtk_brand_name() ) . '</p>';
	if ( '' !== $brand['login_message'] ) {
		echo '<p class="fwtk-panel-message">' . nl2br( esc_html( $brand['login_message'] ) ) . '</p>';
	}
	echo '</div>';
	if ( '' !== $brand['support_label'] ) {
		echo '<div class="fwtk-panel-help"><span>' . esc_html__( 'Need a hand with your site?', '400w-toolkit' ) . '</span>' . fwtk_support_link() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in fwtk_support_link().
	}
	echo '</div><div class="fwtk-form">';
	add_action( 'login_footer', 'fwtk_login_close', 1 );
}
add_action( 'login_header', 'fwtk_login_open' );

/**
 * Closes the card.
 */
function fwtk_login_close() {
	echo '</div></div>';
}
