<?php
/**
 * Plugin Name:       400 West Toolkit
 * Description:       White-label login and dashboard, menu access by role or user, PHP code snippets, and email address protection. Turn each feature on or off.
 * Version:           1.3.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            400 West
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI:        https://github.com/mcprod/400w-toolkit
 * Text Domain:       400w-toolkit
 *
 * @package FourWestToolkit
 */

defined( 'ABSPATH' ) || exit;

const FWTK_VERSION = '1.3.0';
const FWTK_FILE    = __FILE__;
const FWTK_PAGE    = '400w-toolkit';

define( 'FWTK_DIR', plugin_dir_path( __FILE__ ) );
define( 'FWTK_URL', plugin_dir_url( __FILE__ ) );

require FWTK_DIR . 'includes/core.php';
require FWTK_DIR . 'includes/access.php';
require FWTK_DIR . 'includes/dashboard.php';
require FWTK_DIR . 'includes/updates.php';

if ( fwtk_on( 'xmlrpc' ) || fwtk_on( 'usernames' ) ) {
	require FWTK_DIR . 'includes/lockdown.php';
}
if ( fwtk_on( 'login' ) ) {
	require FWTK_DIR . 'includes/login.php';
}
if ( fwtk_on( 'loginurl' ) || is_admin() ) {
	require FWTK_DIR . 'includes/login-url.php';
}
if ( fwtk_on( 'dashboard' ) ) {
	require FWTK_DIR . 'includes/admin-theme.php';
}
if ( fwtk_on( 'snippets' ) || is_admin() ) {
	require FWTK_DIR . 'includes/snippets.php';
}
if ( fwtk_on( 'emails' ) ) {
	require FWTK_DIR . 'includes/emails.php';
}
if ( is_admin() ) {
	require FWTK_DIR . 'includes/settings.php';
}
