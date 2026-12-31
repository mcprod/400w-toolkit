<?php
/**
 * Removes the Toolkit's settings when the plugin is deleted.
 *
 * @package FourWestToolkit
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$fwtk_pattern = (string) get_option( 'fwtk_pattern', '' );
if ( preg_match( '#^/400w-toolkit/pattern-[0-9a-f]{10}\.svg$#', $fwtk_pattern ) ) {
	wp_delete_file( wp_upload_dir()['basedir'] . $fwtk_pattern );
}

foreach ( array( 'fwtk_features', 'fwtk_brand', 'fwtk_access', 'fwtk_pattern', 'fwtk_widgets', 'fwtk_snippets', 'fwtk_font_weights', 'fwtk_login_slug' ) as $fwtk_option ) {
	delete_option( $fwtk_option );
}
delete_site_option( 'fwtk_auto_updates' );
delete_transient( 'fwtk_unread_forms' );
delete_metadata( 'user', 0, 'fwtk_recent', '', true );
