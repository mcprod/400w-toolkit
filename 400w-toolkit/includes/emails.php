<?php
/**
 * Email protection: keeps addresses out of the page source that spam bots read.
 *
 * Addresses are stored scrambled and put back by a small script in the visitor's browser.
 *
 * @package FourWestToolkit
 */

defined( 'ABSPATH' ) || exit;

// Starts only at the beginning of a word and never backtracks into it, so very long text can't slow a page down.
const FWTK_EMAIL = '/(?<![a-z0-9._%+\-])[a-z0-9._%+\-]++@(?:[a-z0-9\-]{1,63}+\.){1,8}(?!(?:png|jpe?g|gif|webp|svg|avif|css|js|json|map)\b)[a-z]{2,24}\b/i';

add_action(
	'template_redirect',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only looks for page builders.
		if ( is_feed() || is_robots() || is_trackback() || is_customize_preview() || isset( $_GET['elementor-preview'] ) || ( function_exists( 'amp_is_request' ) && amp_is_request() ) ) {
			return;
		}
		ob_start( 'fwtk_protect_page' );
	},
	0
);
foreach ( array( 'the_content_feed', 'the_excerpt_rss', 'comment_text_rss' ) as $fwtk_hook ) {
	add_filter( $fwtk_hook, static fn( $text ) => preg_replace_callback( FWTK_EMAIL, static fn( $m ) => fwtk_entities( $m[0] ), (string) $text ) );
}
unset( $fwtk_hook );

/**
 * Writes every character as an HTML entity. Browsers read it as normal text.
 *
 * @param string $text ASCII text.
 */
function fwtk_entities( $text ) {
	$out = '';
	foreach ( str_split( $text ) as $char ) {
		$out .= '&#' . ord( $char ) . ';';
	}
	return $out;
}

/**
 * Scrambles text so that it can't be read without the script below.
 *
 * @param string $text Any text.
 */
function fwtk_scramble( $text ) {
	$key = wp_rand( 1, 255 );
	$out = sprintf( '%02x', $key );
	foreach ( str_split( $text ) as $char ) {
		$out .= sprintf( '%02x', ord( $char ) ^ $key );
	}
	return $out;
}

/**
 * Protects the addresses in one opening tag.
 *
 * @param string $tag Tag, such as <a href="mailto:...">.
 */
function fwtk_protect_tag( $tag ) {
	$tag = preg_replace_callback(
		'/(\s)href\s*=\s*(?:"\s*(mailto:[^"]*)"|\'\s*(mailto:[^\']*)\'|(mailto:[^\s>]*))/i',
		static function ( $m ) {
			$link = html_entity_decode( end( $m ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			return $m[1] . 'href="#" data-fwtk-m="' . fwtk_scramble( $link ) . '"';
		},
		$tag
	);
	return preg_replace_callback( FWTK_EMAIL, static fn( $m ) => fwtk_entities( $m[0] ), $tag );
}

/**
 * Protects every address in a finished page.
 *
 * @param string $html Page.
 */
function fwtk_protect_page( $html ) {
	if ( false === stripos( $html, '</body>' ) || ( ! preg_match( FWTK_EMAIL, $html ) && false === stripos( $html, 'mailto:' ) ) ) {
		return $html;
	}
	$parts = preg_split(
		'~(<!--.*?-->|<(script|style|textarea|title|option|svg|noscript|iframe|template)\b(?:[^"\'>]++|"[^"]*+"|\'[^\']*+\')*+>.*?</\2\s*>|</?[a-z](?:[^"\'>]++|"[^"]*+"|\'[^\']*+\')*+>)~is',
		$html,
		-1,
		PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_OFFSET_CAPTURE
	);
	if ( ! $parts ) {
		return $html;
	}

	$out  = '';
	$next = 0;
	foreach ( $parts as $part ) {
		list( $text, $offset ) = $part;
		if ( $offset < $next || '' === $text ) {
			continue; // The name of an element, captured along with the element itself.
		}
		$next = $offset + strlen( $text );
		if ( false === strpos( $text, '@' ) && false === stripos( $text, 'mailto:' ) ) {
			$out .= $text;
			continue;
		}
		if ( 0 === strpos( $text, '<!--' ) ) {
			$new = preg_replace( FWTK_EMAIL, '', $text );
		} elseif ( preg_match( '/^<script\b([^>]*)>/i', $text, $match ) ) {
			// Data and JavaScript strings: \u0040 is another way to write @.
			$plain = ! preg_match( '/\btype\s*=/i', $match[1] ) || preg_match( '/type\s*=\s*["\']?(?:text\/javascript|application\/javascript|module|application\/(?:ld\+)?json|importmap)/i', $match[1] );
			$new   = $plain ? preg_replace_callback( FWTK_EMAIL, static fn( $m ) => str_replace( '@', '\\u0040', $m[0] ), $text ) : $text;
		} elseif ( preg_match( '/^<(style|iframe|template|noscript)\b/i', $text ) ) {
			$new = 0 === stripos( $text, '<style' ) ? $text : preg_replace_callback( FWTK_EMAIL, static fn( $m ) => fwtk_entities( $m[0] ), $text );
		} elseif ( preg_match( '/^<(textarea|title|option|svg)\b/i', $text ) ) {
			// Only plain text is allowed inside these.
			$new = preg_replace_callback( FWTK_EMAIL, static fn( $m ) => fwtk_entities( $m[0] ), $text );
		} elseif ( preg_match( '/^<\/?[a-z]/i', $text ) ) {
			$new = fwtk_protect_tag( $text );
		} else {
			$new = preg_replace_callback(
				FWTK_EMAIL,
				static fn( $m ) => '<span data-fwtk-e="' . fwtk_scramble( $m[0] ) . '"><noscript>' . esc_html__( '(turn on JavaScript to see this email address)', '400w-toolkit' ) . '</noscript></span>',
				$text
			);
		}
		$out .= null === $new ? $text : $new;
	}

	$script = '<script data-cfasync="false" data-no-optimize="1" data-no-defer="1" nowprocket>(function(){function d(h){var k=parseInt(h.substr(0,2),16),s="",i;for(i=2;i<h.length;i+=2){s+="%"+("0"+(parseInt(h.substr(i,2),16)^k).toString(16)).slice(-2)}return decodeURIComponent(s)}function r(){document.querySelectorAll("[data-fwtk-m]").forEach(function(a){var u=d(a.getAttribute("data-fwtk-m"));if(/^mailto:/i.test(u)){a.setAttribute("href",u)}a.removeAttribute("data-fwtk-m")});document.querySelectorAll("[data-fwtk-e]").forEach(function(e){e.replaceWith(d(e.getAttribute("data-fwtk-e")))})}r();document.addEventListener("DOMContentLoaded",r)})();</script>';
	$at     = strripos( $out, '</body>' );
	return substr( $out, 0, $at ) . $script . substr( $out, $at );
}
