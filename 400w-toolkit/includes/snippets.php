<?php
/**
 * PHP code snippets.
 *
 * Stored in the fwtk_snippets option as id => settings. A snippet that causes
 * an error is switched off, so it can't keep the site down.
 * To stop all snippets, add define( 'FWTK_SAFE_MODE', true ); to wp-config.php.
 *
 * @package FourWestToolkit
 */

defined( 'ABSPATH' ) || exit;

// Each snippet starts this many lines after the one before, so an error's line number tells which it was.
const FWTK_SNIPPET_LINES = 2000;

/**
 * Returns all snippets, id => settings.
 */
function fwtk_snippets() {
	return array_filter( (array) get_option( 'fwtk_snippets', array() ), 'is_array' );
}

/**
 * Prepares code for eval(): with or without <?php, or starting with HTML.
 *
 * @param string $code Code as typed.
 */
function fwtk_snippet_code( $code ) {
	$code = preg_replace( '/^\s*<\?php\b/i', '', $code, 1, $opened );
	return ! $opened && preg_match( '/^\s*</', $code ) ? '?>' . $code : $code;
}

/**
 * Checks code for syntax errors without running it.
 *
 * @param string $code Code as typed.
 * @return string Error message, or '' when the code is fine.
 */
function fwtk_snippet_check( $code ) {
	try {
		token_get_all( '<?php ' . fwtk_snippet_code( $code ), TOKEN_PARSE );
	} catch ( ParseError $error ) {
		/* translators: 1: Error message, 2: Line number. */
		return sprintf( __( '%1$s on line %2$d', '400w-toolkit' ), $error->getMessage(), $error->getLine() );
	}
	return '';
}

/**
 * Switches a snippet off and keeps the reason.
 *
 * @param string $id    Snippet ID.
 * @param string $error What went wrong.
 */
function fwtk_snippet_fail( $id, $error ) {
	// A visitor can cause an error with odd input. That must not switch a working snippet off for everyone,
	// so only an ordinary page view, a scheduled task, or a request by an administrator counts.
	$plain = ! $_GET && ! $_POST; // phpcs:ignore WordPress.Security.NonceVerification -- Only checks for input.
	if ( ! $plain && ! wp_doing_cron() && ! ( function_exists( 'current_user_can' ) && current_user_can( fwtk_cap() ) ) ) {
		return;
	}
	$all = fwtk_snippets();
	if ( isset( $all[ $id ] ) ) {
		$all[ $id ]['active'] = 0;
		$all[ $id ]['error']  = $error;
		update_option( 'fwtk_snippets', $all );
	}
}

/**
 * Describes an error, with the line number as seen in the snippet.
 *
 * @param string $message Error message.
 * @param int    $line    Line reported by PHP.
 */
function fwtk_snippet_error( $message, $line ) {
	// Not translated: this can run before WordPress has loaded translations.
	return sprintf( '%1$s on line %2$d', strtok( $message, "\n" ), $line % FWTK_SNIPPET_LINES );
}

/**
 * Runs one snippet.
 *
 * @param string $fwtk_id      Snippet ID.
 * @param array  $fwtk_snippet Snippet settings.
 */
function fwtk_run_snippet( $fwtk_id, $fwtk_snippet ) {
	if ( ! in_array( $fwtk_id, $GLOBALS['fwtk_ran'], true ) ) {
		$GLOBALS['fwtk_ran'][] = $fwtk_id;
	}
	$fwtk_lines = str_repeat( "\n", FWTK_SNIPPET_LINES * array_search( $fwtk_id, $GLOBALS['fwtk_ran'], true ) );
	$fwtk_level = ob_get_level();
	try {
		eval( $fwtk_lines . fwtk_snippet_code( $fwtk_snippet['code'] ) ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Running an administrator's code is the feature.
	} catch ( Throwable $fwtk_error ) {
		while ( ob_get_level() > $fwtk_level ) {
			ob_end_clean();
		}
		$fwtk_line = 0;
		foreach ( array_merge( array( array( 'file' => $fwtk_error->getFile(), 'line' => $fwtk_error->getLine() ) ), $fwtk_error->getTrace() ) as $fwtk_step ) {
			if ( isset( $fwtk_step['file'] ) && 0 === strpos( $fwtk_step['file'], __FILE__ . '(' ) ) {
				$fwtk_line = $fwtk_step['line'];
				break;
			}
		}
		fwtk_snippet_fail( $fwtk_id, fwtk_snippet_error( $fwtk_error->getMessage(), $fwtk_line ) );
	}
}

/**
 * Runs a snippet and returns what it prints.
 *
 * @param string $id      Snippet ID.
 * @param array  $snippet Snippet settings.
 */
function fwtk_snippet_output( $id, $snippet ) {
	ob_start();
	fwtk_run_snippet( $id, $snippet );
	return (string) ob_get_clean();
}

/**
 * Whether the page being viewed is one of a snippet's chosen pages.
 *
 * @param int[] $ids Post IDs.
 */
function fwtk_snippet_here( $ids ) {
	$id = get_queried_object_id();
	return $id && ( is_singular() || is_home() ) && get_queried_object() instanceof WP_Post && in_array( $id, array_map( 'intval', $ids ), true );
}

/**
 * Runs a snippet now, or attaches it to the place it should appear.
 *
 * @param string $id      Snippet ID.
 * @param array  $snippet Snippet settings.
 */
function fwtk_place_snippet( $id, $snippet ) {
	$here = static fn() => 'specific' !== $snippet['scope'] || fwtk_snippet_here( $snippet['ids'] );
	switch ( $snippet['run'] ) {
		case 'head':
		case 'footer':
			$area = is_admin() ? 'admin_' : 'wp_';
			add_action(
				$area . $snippet['run'],
				static function () use ( $id, $snippet, $here ) {
					if ( $here() ) {
						fwtk_run_snippet( $id, $snippet );
					}
				},
				20
			);
			break;
		case 'before':
		case 'after':
			add_filter(
				'the_content',
				static function ( $content ) use ( $id, $snippet, $here ) {
					if ( is_admin() || ! is_singular() || ! is_main_query() || get_the_ID() !== get_queried_object_id() || doing_filter( 'get_the_excerpt' ) || ! $here() ) {
						return $content;
					}
					$extra = fwtk_snippet_output( $id, $snippet );
					return 'before' === $snippet['run'] ? $extra . $content : $content . $extra;
				},
				20
			);
			break;
		default:
			if ( 'specific' !== $snippet['scope'] ) {
				fwtk_run_snippet( $id, $snippet );
				break;
			}
			add_action(
				'template_redirect',
				static function () use ( $id, $snippet, $here ) {
					if ( $here() ) {
						fwtk_run_snippet( $id, $snippet );
					}
				},
				1
			);
	}
}

/**
 * Whether this request is for one of the Toolkit's own screens, by someone who may use them.
 */
function fwtk_on_own_screen() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Only compared.
	$file = isset( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : '';
	$own  = 'admin.php' === $file && isset( $_GET['page'] ) && FWTK_PAGE === $_GET['page'];
	$own  = $own || ( 'admin-post.php' === $file && isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) && 0 === strpos( $_REQUEST['action'], 'fwtk_' ) );
	// phpcs:enable
	return $own && is_admin() && current_user_can( fwtk_cap() );
}

/**
 * Starts the active snippets.
 */
function fwtk_start_snippets() {
	if ( ! fwtk_on( 'snippets' ) || ( defined( 'FWTK_SAFE_MODE' ) && FWTK_SAFE_MODE ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}
	if ( fwtk_on_own_screen() ) {
		return; // Snippets never run on the Toolkit's own screens, so they can always be fixed there.
	}
	$GLOBALS['fwtk_ran'] = array();
	register_shutdown_function( 'fwtk_snippet_shutdown' );
	foreach ( fwtk_snippets() as $id => $snippet ) {
		$in_admin = is_admin() && ! wp_doing_ajax();
		if ( empty( $snippet['active'] ) || ( 'admin' === $snippet['scope'] && ! $in_admin ) || ( in_array( $snippet['scope'], array( 'front', 'specific' ), true ) && $in_admin ) ) {
			continue;
		}
		fwtk_place_snippet( (string) $id, $snippet );
	}
}
add_action( 'plugins_loaded', 'fwtk_start_snippets', 5 );

/**
 * After a fatal error, switches off the snippet that caused it.
 */
function fwtk_snippet_shutdown() {
	$error = error_get_last();
	if ( ! $error || ! in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true ) ) {
		return;
	}
	$line = 0 === strpos( $error['file'], __FILE__ . '(' ) ? $error['line'] : 0;
	// An error inside WordPress can still start in a snippet: look for it in the list of calls.
	if ( ! $line && preg_match( '/' . preg_quote( __FILE__, '/' ) . '\(\d+\) : eval\(\)\'d code\((\d+)\)/', $error['message'], $match ) ) {
		$line = (int) $match[1];
	}
	$index = (int) floor( $line / FWTK_SNIPPET_LINES );
	if ( $line && isset( $GLOBALS['fwtk_ran'][ $index ] ) ) {
		$message = preg_replace( '/^Uncaught (.*?) in \/.*$/s', '$1', $error['message'] );
		fwtk_snippet_fail( $GLOBALS['fwtk_ran'][ $index ], fwtk_snippet_error( $message, $line ) );
	}
}

add_action(
	'admin_notices',
	static function () {
		$screen = get_current_screen();
		if ( ! fwtk_on( 'snippets' ) || ! current_user_can( fwtk_cap() ) || ( $screen && 'toplevel_page_' . FWTK_PAGE === $screen->id ) ) {
			return;
		}
		$broken = wp_list_pluck( array_filter( fwtk_snippets(), static fn( $snippet ) => ! empty( $snippet['error'] ) ), 'title' );
		if ( $broken ) {
			/* translators: %s: Names of snippets. */
			wp_admin_notice( sprintf( esc_html__( 'Switched off because of an error in the code: %s.', '400w-toolkit' ), esc_html( implode( ', ', $broken ) ) ) . ' <a href="' . esc_url( fwtk_url( 'snippets' ) ) . '">' . esc_html__( 'Open code snippets', '400w-toolkit' ) . '</a>', array( 'type' => 'error' ) );
		}
	}
);
