<?php
/**
 * White-label admin: sidebar, admin bar, lists, profile, and editor.
 *
 * @package FourWestToolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the main area of the current screen gets the Toolkit's look.
 * Screens that belong to other plugins keep their own.
 */
function fwtk_styled_screen() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || $screen->in_admin( 'network' ) ) {
		return false;
	}
	$core   = array( 'dashboard', 'edit', 'post', 'edit-tags', 'term', 'edit-comments', 'comment', 'upload', 'media', 'users', 'user', 'profile', 'user-edit' );
	$styled = in_array( $screen->base, $core, true ) && ! preg_match( '/^(product|shop_|elementor|e-)/', (string) $screen->post_type );
	/**
	 * Filters whether a screen's main area is restyled.
	 *
	 * @param bool      $styled Whether to restyle it.
	 * @param WP_Screen $screen Current screen.
	 */
	return (bool) apply_filters( 'fwtk_styled_screen', $styled, $screen );
}

add_action(
	'admin_enqueue_scripts',
	static function () {
		fwtk_enqueue_fonts();
		wp_enqueue_style( 'fwtk-admin', FWTK_URL . 'assets/admin.css', array(), FWTK_VERSION );
		wp_add_inline_style( 'fwtk-admin', fwtk_css_vars() );
		if ( fwtk_styled_screen() ) {
			wp_enqueue_style( 'fwtk-content', FWTK_URL . 'assets/content.css', array( 'fwtk-admin' ), FWTK_VERSION );
		}
		$screen = get_current_screen();
		if ( 'edit' === $screen->base && in_array( $screen->post_type, fwtk_list_types(), true ) ) {
			wp_enqueue_script( 'fwtk-list', FWTK_URL . 'assets/list.js', array(), FWTK_VERSION, true );
		}
	},
	100
);

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( is_admin_bar_showing() ) {
			fwtk_enqueue_fonts();
			wp_enqueue_style( 'fwtk-bar', FWTK_URL . 'assets/bar.css', array( 'admin-bar' ), FWTK_VERSION );
			wp_add_inline_style( 'fwtk-bar', fwtk_css_vars() );
			// WordPress makes room for a 32px bar, unless the theme handles it.
			if ( false !== strpos( implode( '', (array) wp_styles()->get_data( 'admin-bar', 'after' ) ), 'margin-top: 32px' ) ) {
				wp_add_inline_style( 'fwtk-bar', '@media screen and (min-width: 783px) { html:root { margin-top: 40px !important; } }' );
			}
			wp_enqueue_script( 'fwtk-bar', FWTK_URL . 'assets/bar.js', array(), FWTK_VERSION, true );
		}
	},
	100
);
add_action(
	'admin_enqueue_scripts',
	static function () {
		wp_enqueue_style( 'fwtk-bar', FWTK_URL . 'assets/bar.css', array( 'admin-bar' ), FWTK_VERSION );
		wp_enqueue_script( 'fwtk-bar', FWTK_URL . 'assets/bar.js', array(), FWTK_VERSION, true );
	},
	100
);

add_filter(
	'admin_body_class',
	static function ( $classes ) {
		$brand    = fwtk_brand();
		$classes .= ' fwtk';
		$classes .= fwtk_styled_screen() ? ' fwtk-content' : '';
		$classes .= $brand['side_image'] ? ' fwtk-side-image' : ( $brand['side_pattern'] && get_option( 'fwtk_pattern' ) ? ' fwtk-side-pattern' : '' );
		return $classes . ' ';
	}
);

// One look for everyone: the personal color schemes would fight the brand colors.
add_filter( 'get_user_option_admin_color', static fn() => isset( $GLOBALS['_wp_admin_css_colors']['modern'] ) ? 'modern' : 'fresh' );
add_action( 'admin_init', static fn() => remove_action( 'admin_color_scheme_picker', 'admin_color_scheme_picker' ), 20 );

/**
 * Prints the logo above the menu and the support link below it.
 */
function fwtk_sidebar_extras() {
	$logo = fwtk_logo( true );
	echo '<li class="fwtk-brand"><a href="' . esc_url( admin_url() ) . '">' . ( $logo ? $logo : '<span>' . esc_html( fwtk_brand_name() ) . '</span>' ) . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() escapes.
	if ( '' !== fwtk_brand( 'support_label' ) ) {
		echo '<li class="fwtk-support"><span>' . esc_html__( 'Need a hand?', '400w-toolkit' ) . '</span>' . fwtk_support_link() . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in fwtk_support_link().
	}
}
add_action( 'adminmenu', 'fwtk_sidebar_extras' );

/**
 * Plainer names, as in the mockups, and a count of unread forms.
 */
function fwtk_menu_labels() {
	global $menu;
	foreach ( (array) $menu as $position => $item ) {
		if ( 'upload.php' === $item[2] ) {
			$menu[ $position ][0] = __( 'Photos & Files', '400w-toolkit' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Renames one item.
		}
		if ( 'gf_edit_forms' === $item[2] && fwtk_can_read_forms() && fwtk_unread_forms() && false === strpos( $item[0], 'awaiting-mod' ) ) {
			/* translators: %s: Number of messages. */
			$menu[ $position ][0] .= ' <span class="awaiting-mod"><span>' . esc_html( sprintf( __( '%s new', '400w-toolkit' ), number_format_i18n( fwtk_unread_forms() ) ) ) . '</span></span>'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}
}
add_action( 'admin_menu', 'fwtk_menu_labels', PHP_INT_MAX - 1 );

/**
 * Rebuilds the admin bar: fewer items, in a steady order.
 */
function fwtk_build_bar() {
	global $wp_admin_bar;
	if ( ! $wp_admin_bar || is_network_admin() ) {
		return;
	}
	foreach ( array( 'wp-logo', 'command-palette', 'search', 'view-site', 'dashboard', 'appearance', 'user-info' ) as $id ) {
		$wp_admin_bar->remove_node( $id );
	}
	$title = static fn( $icon, $text ) => '<span class="ab-icon fwtk-bar-icon" aria-hidden="true">' . fwtk_icon( $icon, 19 ) . '</span><span class="ab-label">' . $text . '</span>';

	$user = wp_get_current_user();
	$name = $user->display_name;
	$bits = preg_split( '/\s+/', trim( $name ) );
	$mark = mb_strtoupper( mb_substr( $bits[0], 0, 1 ) . ( count( $bits ) > 1 ? mb_substr( end( $bits ), 0, 1 ) : '' ) );

	$changes = array(
		'site-name'    => is_admin() ? array(
			'title' => $title( 'globe', esc_html__( 'View website', '400w-toolkit' ) ),
			'href'  => home_url( '/' ),
		) : array(
			'title' => $title( 'home', esc_html__( 'Dashboard' ) ),
			'href'  => admin_url(),
		),
		'new-content'  => array( 'title' => $title( 'plus', esc_html__( 'New' ) ) ),
		'edit'         => array( 'title' => $title( 'post', esc_html__( 'Edit this page', '400w-toolkit' ) ) ),
		'edit-profile' => array( 'title' => esc_html__( 'Edit my profile', '400w-toolkit' ) ),
		'new-media'    => array( 'title' => esc_html__( 'Photo or file', '400w-toolkit' ) ),
		'my-account'   => array( 'title' => '<span class="fwtk-initials" aria-hidden="true">' . esc_html( $mark ) . '</span><span class="display-name">' . esc_html( $name ) . '</span>' ),
	);

	$waiting = current_user_can( 'edit_posts' ) ? (int) wp_count_comments()->moderated : 0;
	if ( $wp_admin_bar->get_node( 'comments' ) ) {
		$count = $waiting ? ' <span class="fwtk-count">' . number_format_i18n( $waiting ) . '</span><span class="screen-reader-text">' . esc_html__( 'waiting for approval', '400w-toolkit' ) . '</span>' : '';

		$changes['comments'] = array( 'title' => $title( 'comment', esc_html__( 'Comments' ) . $count ) );
	}
	$updates = $wp_admin_bar->get_node( 'updates' );
	if ( $updates ) {
		$changes['updates'] = array( 'title' => $title( 'refresh', esc_html__( 'Updates' ) . ' <span class="fwtk-count">' . number_format_i18n( wp_get_update_data()['counts']['total'] ) . '</span>' ) );
	}
	foreach ( $changes as $id => $change ) {
		if ( $wp_admin_bar->get_node( $id ) ) {
			$wp_admin_bar->add_node( array( 'id' => $id ) + $change );
		}
	}

	$nodes = (array) $wp_admin_bar->get_nodes();
	if ( ! current_user_can( 'manage_options' ) && ! fwtk_brand( 'bar_plugins' ) ) {
		$keep = array( 'menu-toggle', 'site-name', 'my-sites', 'edit', 'view', 'preview', 'archive', 'updates', 'comments', 'new-content', 'my-account', 'user-actions', 'top-secondary', 'elementor_edit_page', 'gform-forms' );
		foreach ( $nodes as $id => $node ) {
			if ( in_array( $node->parent, array( false, '', 'root', 'root-default', 'top-secondary' ), true ) && ! in_array( $id, $keep, true ) ) {
				$wp_admin_bar->remove_node( $id );
				unset( $nodes[ $id ] );
			}
		}
	}

	// Adding everything again in the order we want is the only way to sort the bar.
	$first = array_flip( array( 'menu-toggle', 'my-sites', 'site-name', 'edit', 'elementor_edit_page', 'view', 'preview', 'new-content', 'comments', 'updates' ) );
	$first = array_intersect_key( array_replace( $first, $nodes ), $nodes );
	foreach ( $first as $id => $node ) {
		$wp_admin_bar->remove_node( $id );
	}
	foreach ( $first as $node ) {
		$wp_admin_bar->add_node( (array) $node );
	}
}
add_action( 'wp_before_admin_bar_render', 'fwtk_build_bar', 50 );

/**
 * Post types whose lists get the Status and Actions columns.
 */
function fwtk_list_types() {
	/**
	 * Filters the post types whose lists use the compact layout.
	 *
	 * @param string[] $types Post type names.
	 */
	return (array) apply_filters( 'fwtk_list_types', array( 'post', 'page' ) );
}

/**
 * Adds the Status and Actions columns to a list.
 *
 * @param string $type Post type.
 */
function fwtk_list_columns( $type ) {
	if ( ! in_array( $type, fwtk_list_types(), true ) ) {
		return;
	}
	add_filter(
		"manage_{$type}_posts_columns",
		static function ( $columns ) {
			$date = isset( $columns['date'] ) ? array( 'date' => $columns['date'] ) : array();
			unset( $columns['date'] );
			return $columns + array( 'fwtk_status' => __( 'Status' ) ) + $date + array( 'fwtk_actions' => __( 'Actions', '400w-toolkit' ) );
		},
		1000
	);
	add_action(
		"manage_{$type}_posts_custom_column",
		static function ( $column, $id ) {
			if ( 'fwtk_status' === $column ) {
				$status = get_post_status( $id );
				$object = get_post_status_object( $status );
				$label  = post_password_required( $id ) && 'publish' === $status ? __( 'Password protected' ) : ( $object ? $object->label : $status );
				echo '<span class="fwtk-status fwtk-status-' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span>';
			}
		},
		10,
		2
	);
}
add_action( 'load-edit.php', static fn() => fwtk_list_columns( get_current_screen()->post_type ) );
// Quick Edit redraws a row through admin-ajax.php, where load-edit.php does not run.
add_action(
	'wp_ajax_inline-save',
	static function () {
		fwtk_list_columns( isset( $_POST['post_type'] ) ? sanitize_key( $_POST['post_type'] ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only adds columns. Core checks the nonce next.
	},
	0
);

// Tags and comment counts can be switched back on under Screen Options.
add_filter(
	'default_hidden_columns',
	static function ( $hidden, $screen ) {
		return 'edit' === $screen->base && in_array( $screen->post_type, fwtk_list_types(), true ) ? array_merge( $hidden, array( 'tags', 'comments' ) ) : $hidden;
	},
	10,
	2
);

/**
 * Whether a list row belongs to a compact list.
 *
 * @param WP_Post $post Post in the row.
 */
function fwtk_is_list_row( $post ) {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$list   = doing_action( 'wp_ajax_inline-save' ) || ( $screen && 'edit' === $screen->base );
	return $list && in_array( $post->post_type, fwtk_list_types(), true );
}
add_filter( 'post_date_column_status', static fn( $status, $post ) => fwtk_is_list_row( $post ) ? ( 'draft' === $post->post_status ? __( 'Edited', '400w-toolkit' ) : '' ) : $status, 10, 2 );
add_filter( 'post_date_column_time', static fn( $time, $post ) => fwtk_is_list_row( $post ) ? esc_html( get_the_date( 'M j, Y', $post ) ) : $time, 10, 2 );
add_filter(
	'display_post_states',
	static function ( $states, $post ) {
		return fwtk_is_list_row( $post ) ? array_diff_key( $states, array_flip( array( 'draft', 'scheduled', 'pending', 'private', 'protected' ) ) ) : $states;
	},
	10,
	2
);

// The editor keeps the sidebar in view and uses the brand's colors.
add_action(
	'enqueue_block_editor_assets',
	static function () {
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base ) {
			return;
		}
		wp_enqueue_script( 'fwtk-editor', FWTK_URL . 'assets/editor.js', array( 'wp-dom-ready', 'wp-data', 'wp-preferences', 'wp-edit-post' ), FWTK_VERSION, true );
		$type = get_post_type_object( $screen->post_type );
		wp_localize_script( 'fwtk-editor', 'fwtkEditor', array(
				'back' => $type ? $type->labels->all_items : __( 'Back' ),
				'url'  => admin_url( 'post' === $screen->post_type ? 'edit.php' : 'edit.php?post_type=' . $screen->post_type ),
				'icon' => fwtk_icon( 'chevron', 18 ),
			) );
	}
);

// "Thank you for creating with WordPress" has no place on a client's site.
add_filter( 'admin_footer_text', '__return_empty_string', 100 );
add_filter( 'update_footer', static fn( $text ) => current_user_can( 'update_core' ) ? $text : '', 100 );
add_filter( 'admin_title', static fn( $title ) => str_replace( ' &#8212; WordPress', '', $title ) );
