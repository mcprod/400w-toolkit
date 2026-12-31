<?php
/**
 * Gets new versions of the Toolkit from its GitHub releases.
 *
 * @package FourWestToolkit
 */

defined( 'ABSPATH' ) || exit;

const FWTK_REPO = 'https://github.com/mcprod/400w-toolkit';

/**
 * Reads the details of the newest release. WordPress decides when to ask, about twice a day.
 *
 * @return array|false
 */
function fwtk_latest_release() {
	$response = wp_safe_remote_get(
		FWTK_REPO . '/releases/latest/download/update.json',
		array(
			'timeout'             => 10,
			'limit_response_size' => 50 * KB_IN_BYTES,
			'user-agent'          => '400 West Toolkit/' . FWTK_VERSION, // WordPress would add the site's address.
		)
	);
	$release  = 200 === wp_remote_retrieve_response_code( $response ) ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
	if ( ! is_array( $release ) || count( $release ) !== count( array_filter( $release, 'is_string' ) ) ) {
		return false;
	}
	$release += array(
		'version'      => '',
		'requires'     => '',
		'requires_php' => '',
		'tested'       => '',
		'changelog'    => '',
	);
	foreach ( array( 'version', 'requires', 'requires_php', 'tested' ) as $key ) {
		if ( ! preg_match( '/^\d{1,4}(\.\d{1,4}){1,3}$/D', $release[ $key ] ) ) {
			return false;
		}
	}
	return $release;
}

/**
 * Where a version is downloaded from. Never taken from the release details, so they can't point anywhere else.
 *
 * @param string $version Version number.
 */
function fwtk_release_zip( $version ) {
	return FWTK_REPO . '/releases/download/v' . $version . '/400w-toolkit.zip';
}

add_filter(
	'update_plugins_github.com',
	static function ( $update, $plugin, $file ) {
		if ( plugin_basename( FWTK_FILE ) !== $file ) {
			return $update;
		}
		$release = fwtk_latest_release();
		return ! $release ? $update : array(
			'slug'         => FWTK_PAGE,
			'version'      => $release['version'],
			'url'          => FWTK_REPO,
			'package'      => fwtk_release_zip( $release['version'] ),
			'requires'     => $release['requires'],
			'requires_php' => $release['requires_php'],
			'tested'       => $release['tested'],
		);
	},
	10,
	3
);

// The "View details" window on the Plugins screen.
add_filter(
	'plugins_api',
	static function ( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || FWTK_PAGE !== $args->slug ) {
			return $result;
		}
		$release = fwtk_latest_release();
		return ! $release ? new WP_Error( 'fwtk_release', 'The release details could not be loaded from GitHub. Try again later.' ) : (object) array(
			'name'          => '400 West Toolkit',
			'slug'          => FWTK_PAGE,
			'version'       => $release['version'],
			'author'        => '400 West',
			'homepage'      => FWTK_REPO,
			'requires'      => $release['requires'],
			'requires_php'  => $release['requires_php'],
			'tested'        => $release['tested'],
			'download_link' => fwtk_release_zip( $release['version'] ),
			'sections'      => array( 'changelog' => nl2br( esc_html( $release['changelog'] ) ) ),
		);
	},
	10,
	3
);

// Turns on automatic updates for the Toolkit once. An administrator can turn them off on the Plugins screen.
add_action(
	'admin_init',
	static function () {
		if ( ! get_site_option( 'fwtk_auto_updates' ) && current_user_can( 'update_plugins' ) ) {
			update_site_option( 'fwtk_auto_updates', 1 );
			update_site_option( 'auto_update_plugins', array_values( array_unique( array_merge( (array) get_site_option( 'auto_update_plugins', array() ), array( plugin_basename( FWTK_FILE ) ) ) ) ) );
		}
	}
);
