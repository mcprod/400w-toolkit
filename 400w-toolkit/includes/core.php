<?php
/**
 * Settings, colors, fonts, and icons shared by every feature.
 *
 * @package FourWestToolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * The features that can be switched on and off.
 */
function fwtk_features() {
	return array(
		'login'     => array( 'White-label login', 'Replaces the WordPress login screen with your client\'s logo, colors and fonts.', 'branding' ),
		'loginurl'  => array( 'Custom login address', 'Moves the login screen to an address you choose, and hides wp-login.php and wp-admin from visitors.', '' ),
		'xmlrpc'    => array( 'Block xmlrpc.php', 'Closes a second way to log in that bots use to guess passwords. Leave it off if the site uses Jetpack or an app that needs it.', '' ),
		'usernames' => array( 'Hide usernames', 'Stops visitors from finding out usernames. Author page addresses change to a number, so old links to them stop working.', '' ),
		'dashboard' => array( 'White-label dashboard', 'Restyles the sidebar, admin bar, dashboard, posts, pages, editor and profile to match the login screen.', 'branding' ),
		'access'    => array( 'User access', 'Chooses which menu items and dashboard links each role or person sees.', 'access' ),
		'snippets'  => array( 'Code snippets', 'Runs small pieces of PHP across the site or on the pages you pick.', 'snippets' ),
		'emails'    => array( 'Email protection', 'Hides email addresses on the website from spam bots. Visitors see and click them as normal.', '' ),
	);
}

/**
 * Default branding: neutral grays with a black admin bar.
 */
function fwtk_brand_defaults() {
	return array(
		'logo'          => 0,
		'logo_light'    => 0,
		'name'          => '',
		'text'          => '#222222',
		'button'        => '#3d3d3d',
		'bar_bg'        => '#000000',
		'font_head'     => 'Outfit',
		'font_body'     => 'Outfit',
		'login_bg'      => '#4d4d4d',
		'login_image'   => 0,
		'login_overlay' => '#000000',
		'login_overlay_opacity' => 0,
		'login_pattern' => 0,
		'login_panel'   => '#ebebeb',
		'login_message' => '',
		'support_label' => '',
		'support_url'   => '',
		'side_bg'       => '#333333',
		'side_image'    => 0,
		'side_pattern'  => 0,
		'bar_plugins'   => 0,
	);
}

/**
 * Creates the settings that don't exist yet. WordPress looks up a missing setting in the database on every page.
 */
function fwtk_add_options() {
	foreach ( array( 'fwtk_features', 'fwtk_brand', 'fwtk_access', 'fwtk_snippets', 'fwtk_font_weights' ) as $option ) {
		add_option( $option, array() );
	}
	add_option( 'fwtk_pattern', '' );
	add_option( 'fwtk_login_slug', '' );
}
register_activation_hook( FWTK_FILE, 'fwtk_add_options' );

/**
 * Whether a feature is switched on.
 *
 * @param string $feature Feature key.
 */
function fwtk_on( $feature ) {
	$on = get_option( 'fwtk_features', array() );
	return is_array( $on ) && ! empty( $on[ $feature ] );
}

/**
 * Returns the branding settings, or one of them.
 *
 * @param string|null $key Setting name.
 */
function fwtk_brand( $key = null ) {
	$saved = (array) get_option( 'fwtk_brand', array() );
	$brand = wp_parse_args( $saved, fwtk_brand_defaults() );
	if ( isset( $saved['button'] ) && ! isset( $saved['bar_bg'] ) ) {
		$brand['bar_bg'] = fwtk_mix( $saved['button'], '#000000', 0.26 ); // Saved before the admin bar had its own color.
	}
	return null === $key ? $brand : $brand[ $key ];
}

/**
 * The name shown beside the logo.
 */
function fwtk_brand_name() {
	$name = fwtk_brand( 'name' );
	return '' !== $name ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
}

/**
 * Splits a #rrggbb color into its three channels.
 *
 * @param string $hex Color.
 */
function fwtk_rgb( $hex ) {
	$hex = ltrim( (string) sanitize_hex_color( $hex ), '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	return array_map( 'hexdec', str_split( str_pad( $hex, 6, '0' ), 2 ) );
}

/**
 * Mixes two colors. $amount is how much of $b to use, from 0 to 1.
 *
 * @param string $a      First color.
 * @param string $b      Second color.
 * @param float  $amount Share of the second color.
 */
function fwtk_mix( $a, $b, $amount ) {
	$a   = fwtk_rgb( $a );
	$b   = fwtk_rgb( $b );
	$out = '#';
	foreach ( $a as $i => $channel ) {
		$out .= str_pad( dechex( (int) round( $channel * ( 1 - $amount ) + $b[ $i ] * $amount ) ), 2, '0', STR_PAD_LEFT );
	}
	return $out;
}

/**
 * Contrast ratio between two colors, as defined by WCAG.
 *
 * @param string $a First color.
 * @param string $b Second color.
 */
function fwtk_contrast( $a, $b ) {
	$light = array();
	foreach ( array( $a, $b ) as $color ) {
		$sum = 0;
		foreach ( fwtk_rgb( $color ) as $i => $channel ) {
			$channel /= 255;
			$channel  = $channel <= 0.03928 ? $channel / 12.92 : pow( ( $channel + 0.055 ) / 1.055, 2.4 );
			$sum     += $channel * array( 0.2126, 0.7152, 0.0722 )[ $i ];
		}
		$light[] = $sum;
	}
	return ( max( $light ) + 0.05 ) / ( min( $light ) + 0.05 );
}

/**
 * White or near-black, whichever is easier to read on a color.
 *
 * @param string $background Color behind the text.
 */
function fwtk_on_color( $background ) {
	return fwtk_contrast( '#ffffff', $background ) >= 4.5 || fwtk_contrast( '#ffffff', $background ) >= fwtk_contrast( '#1a1a1a', $background ) ? '#ffffff' : '#1a1a1a';
}

/**
 * Darkens a color until it can be read as text on white.
 *
 * @param string $color Color.
 */
function fwtk_readable( $color ) {
	for ( $i = 0; $i < 20 && fwtk_contrast( $color, '#f2f2f2' ) < 4.5; $i++ ) {
		$color = fwtk_mix( $color, '#000000', 0.1 );
	}
	return $color;
}

/**
 * The bundled list of Google Fonts, as family => weights.
 */
function fwtk_fonts() {
	static $fonts = null;
	if ( null === $fonts ) {
		$fonts = (array) wp_json_file_decode( FWTK_DIR . 'data/google-fonts.json', array( 'associative' => true ) );
	}
	return $fonts;
}

/**
 * The weights a font has, or '' when it isn't a Google Font.
 * Reads the full list only when the font was not stored with the branding.
 *
 * @param string $family Font name.
 */
function fwtk_font_weights( $family ) {
	$stored = array( 'Outfit' => '400,500,600,700' ) + (array) get_option( 'fwtk_font_weights', array() );
	if ( '' === $family || isset( $stored[ $family ] ) ) {
		return '' === $family ? '' : $stored[ $family ];
	}
	return isset( fwtk_fonts()[ $family ] ) ? fwtk_fonts()[ $family ] : '';
}

/**
 * Address of the stylesheet for the two chosen fonts, or '' when neither is set.
 */
function fwtk_fonts_url() {
	$families = array();
	foreach ( array_unique( array( fwtk_brand( 'font_head' ), fwtk_brand( 'font_body' ) ) ) as $family ) {
		$all = fwtk_font_weights( $family );
		if ( '' === $all ) {
			continue;
		}
		$weights    = array_intersect( explode( ',', $all ), array( '400', '500', '600', '700' ) );
		$weights    = $weights ? $weights : array( explode( ',', $all )[0] );
		$families[] = 'family=' . str_replace( ' ', '+', $family ) . ':wght@' . implode( ';', $weights );
	}
	return $families ? 'https://fonts.googleapis.com/css2?' . implode( '&', $families ) . '&display=swap' : '';
}

/**
 * Loads the chosen fonts on the current screen.
 */
function fwtk_enqueue_fonts() {
	$url = fwtk_fonts_url();
	if ( $url ) {
		wp_enqueue_style( 'fwtk-fonts', $url, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google's address must not change.
	}
}

/**
 * The branding as CSS custom properties.
 */
function fwtk_css_vars() {
	$b      = fwtk_brand();
	$stack  = 'system-ui, -apple-system, "Segoe UI", sans-serif';
	$accent = fwtk_readable( $b['button'] );
	$font   = static function ( $family ) use ( $stack ) {
		return '' !== fwtk_font_weights( $family ) ? '"' . $family . '", ' . $stack : $stack;
	};
	$vars = array(
		'text'       => $b['text'],
		'muted'      => fwtk_mix( $b['text'], '#ffffff', 0.25 ),
		'button'     => $b['button'],
		'button-alt' => fwtk_mix( $b['button'], '#000000', 0.16 ),
		'on-button'  => fwtk_on_color( $b['button'] ),
		'accent'     => $accent,
		'accent-rgb' => implode( ',', fwtk_rgb( $accent ) ),
		'accent-10'  => fwtk_mix( $accent, '#000000', 0.12 ),
		'accent-20'  => fwtk_mix( $accent, '#000000', 0.24 ),
		'tint'       => fwtk_mix( '#ffffff', $b['button'], 0.11 ),
		'tint-soft'  => fwtk_mix( '#ffffff', $b['button'], 0.06 ),
		'line'       => fwtk_mix( '#ffffff', $b['text'], 0.15 ),
		'edge'       => fwtk_mix( '#ffffff', $b['text'], 0.52 ),
		'login-bg'   => $b['login_bg'],
		'overlay'    => 'rgba(' . implode( ',', fwtk_rgb( $b['login_overlay'] ) ) . ',' . min( 100, (int) $b['login_overlay_opacity'] ) / 100 . ')',
		'on-login'   => fwtk_on_color( $b['login_bg'] ),
		'panel'      => $b['login_panel'],
		'side'       => $b['side_bg'],
		'on-side'    => fwtk_on_color( $b['side_bg'] ),
		'bar'        => $b['bar_bg'],
		'on-bar'     => fwtk_on_color( $b['bar_bg'] ),
		'head'       => $font( $b['font_head'] ),
		'body'       => $font( $b['font_body'] ),
	);
	$css = '';
	foreach ( $vars as $name => $value ) {
		$css .= "--fwtk-$name:$value;";
	}
	foreach ( array( 'login', 'side' ) as $place ) {
		$image = $b[ $place . '_image' ] ? wp_get_attachment_image_url( $b[ $place . '_image' ], 'login' === $place ? '2048x2048' : 'large' ) : '';
		if ( $image ) {
			$css .= "--fwtk-$place-image:url(\"" . esc_url_raw( $image ) . '");';
		}
		$pattern = $b[ $place . '_pattern' ] && ! $image ? get_option( 'fwtk_pattern', '' ) : '';
		if ( $pattern ) {
			$css .= "--fwtk-$place-pattern:url(\"" . esc_url_raw( wp_upload_dir()['baseurl'] . $pattern ) . '");';
		}
	}
	return ':root{' . $css . '}';
}

/**
 * The logo as an image tag, or '' when none is set.
 *
 * @param bool $light Whether to prefer the version for dark backgrounds.
 */
function fwtk_logo( $light = false ) {
	$id = $light && fwtk_brand( 'logo_light' ) ? fwtk_brand( 'logo_light' ) : fwtk_brand( 'logo' );
	return $id ? wp_get_attachment_image( $id, 'medium', false, array( 'class' => 'fwtk-logo', 'alt' => fwtk_brand_name(), 'loading' => 'eager' ) ) : '';
}

/**
 * Line icons used in the dashboard and admin bar.
 */
function fwtk_icons() {
	return array(
		'home'     => 'M3 11l9-7 9 7v9h-6v-6H9v6H3z',
		'page'     => 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6',
		'post'     => 'M4 20l1-5L16 4l4 4L9 19zM14 6l4 4',
		'event'    => 'M4 6h16v15H4zM4 10h16M8 3v5M16 3v5',
		'form'     => 'M4 4h16v16H4zM8 9h8M8 13h8M8 17h4',
		'media'    => 'M3 5h18v14H3zM3 16l5-5 5 5 3-3 5 4M15.5 9.5h.01',
		'users'    => 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21c0-4 3-7 7-7s7 3 7 7M16 3.5a4 4 0 0 1 0 7M18 14.5c2.5 1 4 3.5 4 6.5',
		'comment'  => 'M4 5h16v11h-9l-5 4v-4H4z',
		'cart'     => 'M3 4h3l3 11h9l3-8H7M10 20h.01M17 20h.01',
		'chart'    => 'M4 20V10M10 20V4M16 20v-7M22 20H2',
		'settings' => 'M4 7h10M18 7h2M4 17h2M10 17h10M16 5v4M8 15v4',
		'star'     => 'M12 3l2.7 5.8 6.3.8-4.6 4.3 1.2 6.2L12 17l-5.6 3.1 1.2-6.2L3 9.6l6.3-.8z',
		'link'     => 'M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1',
		'help'     => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .8-1 1.7M12 16.5h.01',
		'globe'    => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM3 12h18M12 3c3 3 3.5 6 3.5 9s-.5 6-3.5 9c-3-3-3.5-6-3.5-9s.5-6 3.5-9z',
		'plus'     => 'M12 5v14M5 12h14',
		'refresh'  => 'M20 11a8 8 0 0 0-14-5L4 8M4 4v4h4M4 13a8 8 0 0 0 14 5l2-2M20 20v-4h-4',
		'chevron'  => 'M9 5l7 7-7 7',
	);
}

/**
 * Returns one icon as inline SVG.
 *
 * @param string $name Icon name.
 * @param int    $size Width and height in pixels.
 */
function fwtk_icon( $name, $size = 22 ) {
	$icons = fwtk_icons();
	$path  = isset( $icons[ $name ] ) ? $icons[ $name ] : $icons['link'];
	return '<svg class="fwtk-icon" viewBox="0 0 24 24" width="' . (int) $size . '" height="' . (int) $size . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' . esc_attr( $path ) . '"></path></svg>';
}

/**
 * The capability needed to change the Toolkit's settings.
 */
function fwtk_cap() {
	return is_multisite() ? 'manage_network_options' : 'manage_options';
}

/**
 * Address of a Toolkit settings tab.
 *
 * @param string $tab  Tab name.
 * @param array  $args Extra query arguments.
 */
function fwtk_url( $tab = '', $args = array() ) {
	$args = array_merge( array( 'page' => FWTK_PAGE ), $tab ? array( 'tab' => $tab ) : array(), $args );
	return add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), admin_url( 'admin.php' ) );
}

/**
 * Whether Gravity Forms is active and the current user may read entries.
 */
function fwtk_can_read_forms() {
	return class_exists( 'GFAPI' ) && class_exists( 'GFCommon' ) && GFCommon::current_user_can_any( 'gravityforms_view_entries' );
}

/**
 * How many Gravity Forms entries have not been read.
 */
function fwtk_unread_forms() {
	$count = get_transient( 'fwtk_unread_forms' );
	if ( false === $count ) {
		$count = GFAPI::count_entries(
			0,
			array(
				'status'        => 'active',
				'field_filters' => array(
					array(
						'key'   => 'is_read',
						'value' => 0,
					),
				),
			)
		);
		$count = is_wp_error( $count ) ? 0 : (int) $count;
		set_transient( 'fwtk_unread_forms', $count, 5 * MINUTE_IN_SECONDS );
	}
	return (int) $count;
}

/**
 * The support link shown on the login screen and in the sidebar.
 */
function fwtk_support_link() {
	$label = fwtk_brand( 'support_label' );
	$url   = fwtk_brand( 'support_url' );
	if ( '' === $label ) {
		return '';
	}
	return '' === $url ? '<strong>' . esc_html( $label ) . '</strong>' : '<a href="' . esc_url( $url, array( 'http', 'https', 'mailto', 'tel' ) ) . '">' . esc_html( $label ) . '</a>';
}
