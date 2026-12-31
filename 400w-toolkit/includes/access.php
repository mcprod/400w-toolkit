<?php
/**
 * Menu access by role and by person.
 *
 * Settings live in the fwtk_access option, keyed "role:editor" or "user:12".
 * A person's own settings replace those of their role.
 *
 * @package FourWestToolkit
 */

defined( 'ABSPATH' ) || exit;

const FWTK_ELEMENTOR_OLD = array( 'elementor', 'edit.php?post_type=elementor_library' );

/**
 * Returns the saved settings for one role or person, or null.
 *
 * @param string $subject "role:slug" or "user:ID".
 */
function fwtk_access_get( $subject ) {
	$all = get_option( 'fwtk_access', array() );
	return is_array( $all ) && isset( $all[ $subject ] ) ? $all[ $subject ] : null;
}

/**
 * The settings that apply to a person.
 *
 * @param WP_User|null $user Defaults to the current user.
 */
function fwtk_access_for( $user = null ) {
	$user   = $user ? $user : wp_get_current_user();
	$result = array(
		'hidden' => array(),
		'dash'   => null,
	);
	if ( ! fwtk_on( 'access' ) || ! $user->ID ) {
		return $result;
	}
	$own = fwtk_access_get( 'user:' . $user->ID );
	if ( $own ) {
		$result = array_merge( $result, $own );
	}
	foreach ( $own ? array() : $user->roles as $role ) {
		$settings = fwtk_access_get( 'role:' . $role );
		if ( $settings ) {
			$result['hidden'] = array_values( array_unique( array_merge( $result['hidden'], $settings['hidden'] ) ) );
			$result['dash']   = null === $result['dash'] ? $settings['dash'] : $result['dash'];
		}
	}
	// Elementor 4 keeps its older menus registered but out of sight. They go with the visible one.
	if ( in_array( 'elementor-home', $result['hidden'], true ) ) {
		$result['hidden'] = array_merge( $result['hidden'], FWTK_ELEMENTOR_OLD );
	}
	return $result;
}

/**
 * Turns a menu address into a stable key. Drops parts that change between requests.
 *
 * @param string $slug Menu slug from WordPress.
 */
function fwtk_menu_key( $slug ) {
	$slug = html_entity_decode( (string) $slug, ENT_QUOTES );
	$slug = str_replace( admin_url(), '', $slug );
	return false === strpos( $slug, '?' ) ? $slug : remove_query_arg( array( 'return', 'return_to', 'ver', '_wpnonce', 'autofocus' ), $slug );
}

/**
 * Whether a menu key points at a given admin screen.
 *
 * @param string $key   Menu key, without its parent.
 * @param string $file  Admin file, such as edit.php.
 * @param array  $query Query arguments of the screen.
 */
function fwtk_key_matches( $key, $file, $query ) {
	$page = isset( $query['page'] ) ? (string) $query['page'] : '';
	if ( ! preg_match( '/^([\w-]+\.php)(?:\?(.*))?$/', $key, $parts ) ) {
		return '' !== $page && $page === $key; // A plugin screen, known by its page name.
	}
	wp_parse_str( isset( $parts[2] ) ? $parts[2] : '', $args );
	if ( isset( $args['page'] ) !== ( '' !== $page ) ) {
		return false;
	}
	if ( in_array( $parts[1], array( 'edit.php', 'post-new.php' ), true ) ) {
		$args  += array( 'post_type' => 'post' );
		$query += array( 'post_type' => 'post' );
	}
	if ( $parts[1] !== $file ) {
		return false;
	}
	foreach ( $args as $name => $value ) {
		if ( ! isset( $query[ $name ] ) || $query[ $name ] !== $value ) {
			return false;
		}
	}
	return true;
}

/**
 * Whether an admin screen is hidden from the current user.
 *
 * @param string $file  Admin file.
 * @param array  $query Query arguments.
 */
function fwtk_screen_hidden( $file, $query ) {
	// Screens for one item belong to the list they are opened from.
	$lists = array(
		'comment.php'   => 'edit-comments.php',
		'term.php'      => 'edit-tags.php',
		'user-edit.php' => 'users.php',
	);
	if ( in_array( $file, array( '', 'index.php', 'profile.php', 'admin-ajax.php', 'admin-post.php', 'async-upload.php' ), true ) && empty( $query['page'] ) ) {
		return false; // Always reachable, so nobody can be locked out.
	}
	if ( 'admin.php' === $file && isset( $query['page'] ) && FWTK_PAGE === $query['page'] ) {
		return false;
	}
	$hidden = fwtk_access_for()['hidden'];
	if ( ! $hidden ) {
		return false;
	}
	$file = isset( $lists[ $file ] ) ? $lists[ $file ] : $file;
	// Editing an item needs its list to be visible.
	if ( 'post.php' === $file && isset( $query['post'] ) && is_scalar( $query['post'] ) ) {
		$type = get_post_type( (int) $query['post'] );
		$list = 'post' === $type ? 'edit.php' : 'edit.php?post_type=' . $type;
		$list = 'attachment' === $type ? 'upload.php' : $list;
		return in_array( $list, $hidden, true ) || in_array( $list . '>' . $list, $hidden, true );
	}
	foreach ( $hidden as $key ) {
		$child = strstr( $key, '>' );
		if ( fwtk_key_matches( false === $child ? $key : substr( $child, 1 ), $file, $query ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The parts of the current request that decide which admin screen WordPress opens.
 */
function fwtk_request_query() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Only compared with menu addresses.
	$query = array_filter( wp_unslash( $_GET ), 'is_string' );
	foreach ( array( 'post_ID', 'post' ) as $name ) {
		if ( isset( $_REQUEST[ $name ] ) && is_numeric( $_REQUEST[ $name ] ) ) {
			$query['post'] = $_REQUEST[ $name ];
		}
	}
	// phpcs:enable
	// WordPress also reads these from submitted forms, and tidies the page name.
	foreach ( array( 'post_type' => 'typenow', 'taxonomy' => 'taxnow', 'page' => 'plugin_page' ) as $name => $global ) {
		if ( ! empty( $GLOBALS[ $global ] ) ) {
			$query[ $name ] = (string) $GLOBALS[ $global ];
		}
	}
	return $query;
}

/**
 * Whether a link leads to an admin screen hidden from the current user.
 *
 * @param string $url Link.
 */
function fwtk_url_hidden( $url ) {
	$url = html_entity_decode( (string) $url, ENT_QUOTES );
	if ( 0 === strpos( $url, admin_url() ) ) {
		$url = substr( $url, strlen( admin_url() ) );
	} elseif ( preg_match( '#^(https?:)?/#', $url ) ) {
		return false;
	}
	$parts = wp_parse_url( $url );
	if ( empty( $parts['path'] ) ) {
		return false;
	}
	wp_parse_str( isset( $parts['query'] ) ? $parts['query'] : '', $query );
	return fwtk_screen_hidden( $parts['path'], $query );
}

/**
 * Keeps a copy of the full menu, then removes what the user should not see.
 */
function fwtk_filter_menu() {
	global $menu, $submenu, $pagenow;

	$GLOBALS['fwtk_full_menu'] = array( (array) $menu, (array) $submenu );

	$hidden = fwtk_access_for()['hidden'];
	if ( ! $hidden ) {
		return;
	}

	$query   = fwtk_request_query();
	$blocked = fwtk_screen_hidden( (string) $pagenow, $query );

	foreach ( (array) $menu as $position => $item ) {
		$parent = fwtk_menu_key( $item[2] );
		if ( 'index.php' !== $parent && in_array( $parent, $hidden, true ) ) {
			// Items added since the settings were saved are hidden with their parent.
			foreach ( isset( $submenu[ $item[2] ] ) ? $submenu[ $item[2] ] : array() as $child ) {
				$blocked = $blocked || ( 'profile.php' !== $child[2] && FWTK_PAGE !== $child[2] && fwtk_key_matches( fwtk_menu_key( $child[2] ), (string) $pagenow, $query ) );
			}
			unset( $menu[ $position ], $submenu[ $item[2] ] );
			continue;
		}
		foreach ( isset( $submenu[ $item[2] ] ) ? $submenu[ $item[2] ] : array() as $index => $child ) {
			if ( in_array( $parent . '>' . fwtk_menu_key( $child[2] ), $hidden, true ) ) {
				unset( $submenu[ $item[2] ][ $index ] );
			}
		}
	}

	if ( $blocked && ! wp_doing_ajax() ) {
		wp_safe_redirect( admin_url( 'index.php?fwtk-blocked=1' ) );
		exit;
	}
}
add_action( 'admin_menu', 'fwtk_filter_menu', PHP_INT_MAX );

add_action(
	'admin_notices',
	static function () {
		if ( isset( $_GET['fwtk-blocked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shows a fixed message.
			wp_admin_notice( esc_html__( 'That page isn\'t part of your access. Ask your site administrator if you need it.', '400w-toolkit' ), array( 'type' => 'info' ) );
		}
	}
);

/**
 * Removes admin bar links to hidden screens.
 */
function fwtk_filter_bar_access() {
	global $wp_admin_bar;
	if ( ! $wp_admin_bar || ! fwtk_access_for()['hidden'] ) {
		return;
	}
	foreach ( (array) $wp_admin_bar->get_nodes() as $node ) {
		// "New" itself links to a new post. Keep it while any of its items remain.
		if ( 'new-content' !== $node->id && ! empty( $node->href ) && fwtk_url_hidden( $node->href ) ) {
			$wp_admin_bar->remove_node( $node->id );
		}
	}
	$left = array();
	foreach ( (array) $wp_admin_bar->get_nodes() as $node ) {
		if ( 'new-content' === $node->parent ) {
			$left[] = $node;
		}
	}
	$new = $wp_admin_bar->get_node( 'new-content' );
	if ( $new && ! $left ) {
		$wp_admin_bar->remove_node( 'new-content' );
	} elseif ( $new && fwtk_url_hidden( $new->href ) ) {
		$wp_admin_bar->add_node(
			array(
				'id'   => 'new-content',
				'href' => $left[0]->href,
			)
		);
	}
}
add_action( 'wp_before_admin_bar_render', 'fwtk_filter_bar_access', 100 );
