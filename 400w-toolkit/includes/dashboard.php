<?php
/**
 * The dashboard: quick links, recent work, shortcuts, and widgets.
 *
 * @package FourWestToolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Turns a saved link into a full address.
 *
 * @param string $url Full address, or a path inside wp-admin such as edit.php.
 */
function fwtk_full_url( $url ) {
	return preg_match( '#^([a-z][a-z0-9+.-]*:|//|/|\#)#i', $url ) ? $url : admin_url( $url );
}

/**
 * Where "Edit" leads for a post. Opens Elementor for pages built with it.
 *
 * @param int $id Post ID.
 */
function fwtk_edit_url( $id ) {
	if ( did_action( 'elementor/loaded' ) && 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) ) {
		return add_query_arg(
			array(
				'post'   => $id,
				'action' => 'elementor',
			),
			admin_url( 'post.php' )
		);
	}
	return (string) get_edit_post_link( $id, 'raw' );
}

/**
 * The quick links used until someone chooses their own.
 *
 * @param WP_User $user Person they are for.
 */
function fwtk_default_tiles( $user ) {
	$tiles = array();
	if ( user_can( $user, 'edit_posts' ) ) {
		$tiles[] = array( 'Write a post', 'Share some news on your website', 'post-new.php', 'post' );
	}
	foreach ( get_post_types( array( 'public' => true, 'show_in_menu' => true, '_builtin' => false ), 'objects' ) as $type ) {
		if ( preg_match( '/^(elementor|e-)/', $type->name ) || count( $tiles ) > 1 ) {
			continue;
		}
		if ( user_can( $user, $type->cap->create_posts ) ) {
			/* translators: %s: Name of a content type, such as "event". */
			$tiles[] = array( sprintf( __( 'Add: %s', '400w-toolkit' ), $type->labels->singular_name ), '', 'post-new.php?post_type=' . $type->name, false !== stripos( $type->name, 'event' ) ? 'event' : 'star' );
		}
	}
	if ( user_can( $user, 'edit_pages' ) ) {
		$tiles[] = array( 'Edit a page', 'Update words, photos or prices', 'edit.php?post_type=page', 'page' );
	}
	if ( class_exists( 'GFAPI' ) && ( user_can( $user, 'gravityforms_view_entries' ) || user_can( $user, 'gform_full_access' ) || user_can( $user, 'manage_options' ) ) ) {
		$tiles[] = array( 'Read form messages', '', 'admin.php?page=gf_entries', 'form' );
	}
	if ( user_can( $user, 'upload_files' ) ) {
		$tiles[] = array( 'Upload photos', 'Add pictures to use around the site', 'media-new.php', 'media' );
	}
	if ( ! $tiles ) {
		$tiles[] = array( 'Edit my profile', 'Change your name, email or password', 'profile.php', 'users' );
	}
	return array_map( 'fwtk_link', array_slice( $tiles, 0, 4 ) );
}

/**
 * Names the parts of a link.
 *
 * @param array $link Label, description, address, icon.
 */
function fwtk_link( $link ) {
	return array_combine( array( 'label', 'desc', 'url', 'icon' ), $link );
}

/**
 * The shortcuts used until someone chooses their own: the homepage, then the first pages.
 *
 * @param WP_User $user Person they are for.
 */
function fwtk_default_shortcuts( $user ) {
	$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	$pages = get_posts(
		array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'numberposts' => 12,
			'orderby'     => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'exclude'     => $front ? array( $front ) : array(),
		)
	);
	$ids   = array_merge( $front ? array( $front ) : array(), wp_list_pluck( $pages, 'ID' ) );
	$links = array();
	foreach ( $ids as $id ) {
		if ( count( $links ) < 5 && user_can( $user, 'edit_post', $id ) ) {
			$links[] = fwtk_link( array( wp_strip_all_tags( get_the_title( $id ) ), '', 'fwtk-edit:' . $id, '' ) );
		}
	}
	return $links;
}

/**
 * The dashboard settings for a person, with defaults filled in.
 *
 * @param WP_User|null $user Defaults to the current user.
 */
function fwtk_dash_for( $user = null ) {
	$user  = $user ? $user : wp_get_current_user();
	$saved = fwtk_access_for( $user )['dash'];
	return $saved ? $saved : array(
		'tiles'     => fwtk_default_tiles( $user ),
		'recent'    => 1,
		'shortcuts' => fwtk_default_shortcuts( $user ),
		'widgets'   => array(),
	);
}

/**
 * Prepares saved links for display: resolves addresses and drops ones the person can't open.
 *
 * @param array $links Saved links.
 */
function fwtk_usable_links( $links ) {
	$out = array();
	foreach ( (array) $links as $link ) {
		if ( preg_match( '/^fwtk-edit:(\d+)$/', $link['url'], $match ) ) {
			if ( ! current_user_can( 'edit_post', (int) $match[1] ) ) {
				continue;
			}
			$link['url'] = fwtk_edit_url( (int) $match[1] );
		}
		$url = fwtk_full_url( $link['url'] );
		if ( '' === $link['label'] || '' === $link['url'] || fwtk_url_hidden( $url ) ) {
			continue;
		}
		if ( preg_match( '#(post-new|edit)\.php(?:\?(.*))?$#', $url, $match ) && 0 === strpos( $url, admin_url() ) ) {
			wp_parse_str( isset( $match[2] ) ? $match[2] : '', $args );
			$type = get_post_type_object( isset( $args['post_type'] ) ? $args['post_type'] : 'post' );
			if ( ! $type || ! current_user_can( 'edit' === $match[1] ? $type->cap->edit_posts : $type->cap->create_posts ) ) {
				continue;
			}
		}
		$link['url'] = $url;
		$out[]       = $link;
	}
	return $out;
}

/**
 * Remembers what each person last worked on.
 *
 * @param int     $id   Post ID.
 * @param WP_Post $post Post.
 */
function fwtk_remember_recent( $id, $post ) {
	$user = get_current_user_id();
	if ( ! $user || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || 'auto-draft' === $post->post_status || ! in_array( $post->post_type, fwtk_recent_types(), true ) ) {
		return;
	}
	$recent = array_diff( array_map( 'intval', (array) get_user_meta( $user, 'fwtk_recent', true ) ), array( $id, 0 ) );
	array_unshift( $recent, $id );
	update_user_meta( $user, 'fwtk_recent', array_slice( $recent, 0, 12 ) );
}
if ( fwtk_on( 'dashboard' ) ) {
	add_action( 'save_post', 'fwtk_remember_recent', 10, 2 );
	add_action( 'load-index.php', 'fwtk_render_dashboard' );
}

/**
 * Content types that can appear under "Pick up where you left off".
 */
function fwtk_recent_types() {
	$types = get_post_types(
		array(
			'public'  => true,
			'show_ui' => true,
		)
	);
	return array_values( array_filter( array_diff( $types, array( 'attachment' ) ), static fn( $type ) => ! preg_match( '/^(elementor|e-)/', $type ) ) );
}

/**
 * The current user's latest work, topped up with the site's latest changes.
 */
function fwtk_recent_items() {
	$types = array_filter(
		fwtk_recent_types(),
		static fn( $type ) => current_user_can( get_post_type_object( $type )->cap->edit_posts ) && ! fwtk_url_hidden( 'edit.php' . ( 'post' === $type ? '' : '?post_type=' . $type ) )
	);
	if ( ! $types ) {
		return array();
	}
	$base  = array(
		'post_type'   => array_values( $types ),
		'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private' ),
		'numberposts' => 12,
	);
	$own   = array_filter( array_map( 'intval', (array) get_user_meta( get_current_user_id(), 'fwtk_recent', true ) ) );
	$posts = $own ? get_posts( $base + array( 'include' => $own, 'orderby' => 'post__in' ) ) : array();
	$posts = array_merge( $posts, get_posts( $base + array( 'orderby' => 'modified', 'exclude' => $own ) ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- At most 12 IDs.
	return array_slice( array_filter( $posts, static fn( $post ) => current_user_can( 'edit_post', $post->ID ) ), 0, 4 );
}

/**
 * One line that says what an item is and when it changed.
 *
 * @param WP_Post $post Post.
 */
function fwtk_recent_meta( $post ) {
	$type = get_post_type_object( $post->post_type )->labels->singular_name;
	if ( 'draft' === $post->post_status || 'pending' === $post->post_status ) {
		/* translators: %s: Content type. */
		return sprintf( __( '%s, not published yet', '400w-toolkit' ), $type );
	}
	if ( 'future' === $post->post_status ) {
		/* translators: 1: Content type, 2: Date. */
		return sprintf( __( '%1$s, scheduled for %2$s', '400w-toolkit' ), $type, get_the_date( '', $post ) );
	}
	$changed = get_post_datetime( $post, 'modified' );
	$when    = wp_date( get_option( 'date_format' ), $changed->getTimestamp() );
	if ( wp_date( 'Y-m-d' ) === $changed->format( 'Y-m-d' ) ) {
		/* translators: %s: Time of day. */
		$when = sprintf( __( 'today at %s', '400w-toolkit' ), wp_date( get_option( 'time_format' ), $changed->getTimestamp() ) );
	} elseif ( wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) === $changed->format( 'Y-m-d' ) ) {
		$when = __( 'yesterday', '400w-toolkit' );
	}
	/* translators: 1: Content type, 2: When it was edited. */
	return sprintf( __( '%1$s, edited %2$s', '400w-toolkit' ), $type, $when );
}

/**
 * The icon for a content type.
 *
 * @param string $type Post type name.
 */
function fwtk_type_icon( $type ) {
	if ( in_array( $type, array( 'post', 'page' ), true ) ) {
		return $type;
	}
	return false !== stripos( $type, 'event' ) ? 'event' : ( 'product' === $type ? 'cart' : 'star' );
}

/**
 * Shows the simplified dashboard in place of the WordPress one.
 */
function fwtk_render_dashboard() {
	if ( is_network_admin() || is_user_admin() ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/dashboard.php';

	$dash      = fwtk_dash_for();
	$tiles     = fwtk_usable_links( $dash['tiles'] );
	$shortcuts = fwtk_usable_links( $dash['shortcuts'] );
	$recent    = $dash['recent'] ? fwtk_recent_items() : array();
	$user      = wp_get_current_user();

	if ( $dash['widgets'] ) {
		wp_dashboard_setup();
		wp_enqueue_script( 'dashboard' );
		if ( current_user_can( 'upload_files' ) ) {
			wp_enqueue_script( 'media-upload' );
		}
		add_thickbox();
	}

	$GLOBALS['title']       = __( 'Dashboard' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin/index.php does.
	$GLOBALS['parent_file'] = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	require_once ABSPATH . 'wp-admin/admin-header.php';
	?>
	<div class="wrap fwtk-dash">
		<h1>
			<?php
			/* translators: %s: First name. */
			echo esc_html( sprintf( __( 'Hello, %s', '400w-toolkit' ), $user->first_name ? $user->first_name : $user->display_name ) );
			?>
		</h1>
		<?php if ( $tiles ) : ?>
			<nav class="fwtk-tiles" aria-label="<?php esc_attr_e( 'Quick links', '400w-toolkit' ); ?>">
				<?php
				foreach ( $tiles as $tile ) :
					$desc = $tile['desc'];
					if ( false !== strpos( $tile['url'], 'page=gf_entries' ) && fwtk_can_read_forms() ) {
						/* translators: %s: Number of messages. */
						$desc = sprintf( _n( '%s not read yet', '%s not read yet', fwtk_unread_forms(), '400w-toolkit' ), number_format_i18n( fwtk_unread_forms() ) );
					}
					?>
					<a class="fwtk-tile" href="<?php echo esc_url( $tile['url'] ); ?>">
						<?php echo fwtk_icon( $tile['icon'], 34 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from fixed icons. ?>
						<span class="fwtk-tile-label"><?php echo esc_html( $tile['label'] ); ?></span>
						<?php if ( '' !== $desc ) : ?>
							<span class="fwtk-tile-desc"><?php echo esc_html( $desc ); ?></span>
						<?php endif; ?>
					</a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>

		<?php if ( $recent || $shortcuts ) : ?>
		<div class="fwtk-cols">
			<?php if ( $recent ) : ?>
			<section class="fwtk-recent">
				<h2><?php esc_html_e( 'Pick up where you left off', '400w-toolkit' ); ?></h2>
				<ul>
					<?php foreach ( $recent as $item ) : ?>
					<li><a href="<?php echo esc_url( fwtk_edit_url( $item->ID ) ); ?>">
						<?php echo fwtk_icon( fwtk_type_icon( $item->post_type ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from fixed icons. ?>
						<span class="fwtk-row-main">
							<span class="fwtk-row-title"><?php echo esc_html( _draft_or_post_title( $item ) ); ?></span>
							<span class="fwtk-row-meta"><?php echo esc_html( fwtk_recent_meta( $item ) ); ?></span>
						</span>
						<span class="fwtk-row-verb"><?php echo esc_html( 'draft' === $item->post_status ? __( 'Finish', '400w-toolkit' ) : __( 'Edit' ) ); ?></span>
					</a></li>
					<?php endforeach; ?>
				</ul>
			</section>
			<?php endif; ?>
			<?php if ( $shortcuts ) : ?>
			<section class="fwtk-shortcuts">
				<h2><?php esc_html_e( 'Your shortcuts', '400w-toolkit' ); ?></h2>
				<ul>
					<?php foreach ( $shortcuts as $link ) : ?>
					<li><a href="<?php echo esc_url( $link['url'] ); ?>"><span><?php echo esc_html( $link['label'] ); ?></span><?php echo fwtk_icon( 'chevron', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from fixed icons. ?></a></li>
					<?php endforeach; ?>
				</ul>
			</section>
			<?php endif; ?>
		</div>
		<?php endif; ?>

		<?php if ( $dash['widgets'] ) : ?>
		<div id="dashboard-widgets-wrap"><?php wp_dashboard(); ?></div>
		<?php endif; ?>
	</div>
	<?php
	if ( $dash['widgets'] ) {
		wp_print_community_events_templates();
	}
	require_once ABSPATH . 'wp-admin/admin-footer.php';
	exit;
}

/**
 * Lists every registered dashboard widget as id => title.
 */
function fwtk_all_widgets() {
	$list = array();
	foreach ( (array) ( isset( $GLOBALS['wp_meta_boxes']['dashboard'] ) ? $GLOBALS['wp_meta_boxes']['dashboard'] : array() ) as $priorities ) {
		foreach ( (array) $priorities as $boxes ) {
			foreach ( (array) $boxes as $id => $box ) {
				if ( is_array( $box ) && ! empty( $box['title'] ) ) {
					$list[ $id ] = trim( wp_strip_all_tags( preg_replace( '#<span class="(postbox-title-action|hide-if-no-js)".*?</span>#s', '', $box['title'] ) ) );
				}
			}
		}
	}
	return $list;
}

/**
 * Keeps only the widgets chosen for this person. Remembers all their names for the settings screen.
 */
function fwtk_filter_widgets() {
	$all   = fwtk_all_widgets();
	$known = (array) get_option( 'fwtk_widgets', array() );
	if ( current_user_can( fwtk_cap() ) && $all && $all !== $known ) {
		update_option( 'fwtk_widgets', $all, false );
	}
	$saved = fwtk_access_for()['dash'];
	if ( ! $saved && ! fwtk_on( 'dashboard' ) ) {
		return;
	}
	$keep = $saved ? $saved['widgets'] : array();
	foreach ( (array) ( isset( $GLOBALS['wp_meta_boxes']['dashboard'] ) ? $GLOBALS['wp_meta_boxes']['dashboard'] : array() ) as $context => $priorities ) {
		foreach ( (array) $priorities as $boxes ) {
			foreach ( array_keys( (array) $boxes ) as $id ) {
				if ( ! in_array( $id, $keep, true ) ) {
					remove_meta_box( $id, 'dashboard', $context );
				}
			}
		}
	}
	if ( $saved ) {
		remove_action( 'welcome_panel', 'wp_welcome_panel' );
	}
}
add_action( 'wp_dashboard_setup', 'fwtk_filter_widgets', PHP_INT_MAX );
