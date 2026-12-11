<?php
/**
 * Admin entry points: list row link, bulk action, editor buttons.
 *
 * @package Zaa_Duplicate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Links that trigger a duplication, and the handler behind them.
 */
class Zaa_Duplicate_Admin {

	/**
	 * Hook everything.
	 */
	public static function init() {
		add_action( 'admin_action_zaa_duplicate', array( __CLASS__, 'handle' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_action( 'current_screen', array( __CLASS__, 'register_bulk_action' ) );
		add_action( 'post_submitbox_misc_actions', array( __CLASS__, 'classic_button' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'block_editor_button' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_filter(
			'removable_query_args',
			function ( $args ) {
				$args[] = 'zaa_duplicated';

				return $args;
			}
		);
	}

	/**
	 * Duplicate the post named in the link, then open the copy or go back
	 * to the list, as set in Settings → Duplicate.
	 */
	public static function handle() {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;

		check_admin_referer( 'zaa_duplicate_' . $post_id );

		if ( ! zaa_duplicate_user_can( $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to duplicate this content.', 'zaa-cc-duplicate' ), 403 );
		}

		$settings = zaa_duplicate_settings();
		$new_id   = Zaa_Duplicate_Post::duplicate( $post_id, $settings['status'], $settings['suffix'] );

		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ) );
		}

		if ( 'list' === $settings['redirect'] ) {
			$url = add_query_arg( 'zaa_duplicated', 1, self::list_url( get_post_type( $post_id ) ) );
		} else {
			$url = zaa_duplicate_editor_url( $new_id );
		}

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * “Duplicate” under the title, in the list of posts, pages, CPT.
	 *
	 * @param string[] $actions Row actions.
	 * @param WP_Post  $post    Row post.
	 * @return string[]
	 */
	public static function row_action( $actions, $post ) {
		if ( 'trash' === $post->post_status || ! zaa_duplicate_user_can( $post ) ) {
			return $actions;
		}

		$actions['zaa_duplicate'] = sprintf(
			'<a href="%s" aria-label="%s">%s</a>',
			esc_url( zaa_duplicate_link( $post->ID ) ),
			/* translators: %s: post title. */
			esc_attr( sprintf( __( 'Duplicate “%s”', 'zaa-cc-duplicate' ), get_the_title( $post ) ) ),
			esc_html__( 'Duplicate', 'zaa-cc-duplicate' )
		);

		return $actions;
	}

	/**
	 * “Duplicate” in the bulk actions menu of an enabled type's list.
	 *
	 * @param WP_Screen $screen Current screen.
	 */
	public static function register_bulk_action( $screen ) {
		if ( 'edit' !== $screen->base || ! $screen->post_type || ! zaa_duplicate_is_enabled( $screen->post_type ) ) {
			return;
		}

		add_filter(
			'bulk_actions-' . $screen->id,
			function ( $actions ) {
				$actions['zaa_duplicate'] = __( 'Duplicate', 'zaa-cc-duplicate' );

				return $actions;
			}
		);

		add_filter( 'handle_bulk_actions-' . $screen->id, array( __CLASS__, 'handle_bulk' ), 10, 3 );
	}

	/**
	 * Bulk duplication: always back to the list, with a count.
	 *
	 * @param string $redirect Return URL.
	 * @param string $action   Chosen action.
	 * @param int[]  $ids      Selected posts.
	 * @return string
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( 'zaa_duplicate' !== $action ) {
			return $redirect;
		}

		$settings = zaa_duplicate_settings();
		$count    = 0;

		foreach ( array_map( 'absint', (array) $ids ) as $id ) {
			if ( zaa_duplicate_user_can( $id ) && ! is_wp_error( Zaa_Duplicate_Post::duplicate( $id, $settings['status'], $settings['suffix'] ) ) ) {
				++$count;
			}
		}

		return add_query_arg( 'zaa_duplicated', $count, $redirect );
	}

	/**
	 * “Duplicate” link in the Publish box of the classic editor.
	 *
	 * @param WP_Post $post Edited post.
	 */
	public static function classic_button( $post ) {
		if ( 'auto-draft' === $post->post_status || ! zaa_duplicate_user_can( $post ) ) {
			return;
		}

		printf(
			'<div class="misc-pub-section zaa-duplicate"><a class="button" href="%s" title="%s">%s</a></div>',
			esc_url( zaa_duplicate_link( $post->ID ) ),
			esc_attr__( 'Duplicates the last saved version.', 'zaa-cc-duplicate' ),
			esc_html__( 'Duplicate', 'zaa-cc-duplicate' )
		);
	}

	/**
	 * “Duplicate” button in the Summary panel of the block editor.
	 */
	public static function block_editor_button() {
		$screen = get_current_screen();
		$post   = get_post();

		if ( ! $screen || 'post' !== $screen->base || ! $post || ! zaa_duplicate_user_can( $post ) ) {
			return;
		}

		wp_enqueue_script(
			'zaa-duplicate-editor',
			ZAA_DUPLICATE_URL . 'assets/js/editor.js',
			array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n' ),
			ZAA_DUPLICATE_VERSION,
			true
		);

		wp_localize_script(
			'zaa-duplicate-editor',
			'zaaDuplicate',
			array( 'url' => zaa_duplicate_link( $post->ID ) )
		);

		wp_set_script_translations( 'zaa-duplicate-editor', 'zaa-cc-duplicate' );
	}

	/**
	 * Confirmation on the list after a duplication.
	 */
	public static function notice() {
		$screen = get_current_screen();

		// Only where a duplication sends you back: the list of an enabled type.
		// The count is display-only, set by our own redirect after the
		// nonce-checked duplication.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['zaa_duplicated'] ) || ! $screen || 'edit' !== $screen->base || ! zaa_duplicate_is_enabled( $screen->post_type ) ) {
			return;
		}

		$count = absint( $_GET['zaa_duplicated'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( $count ) {
			/* translators: %d: number of copies. */
			$message = sprintf( _n( '%d copy created.', '%d copies created.', $count, 'zaa-cc-duplicate' ), $count );
			$class   = 'notice-success';
		} else {
			$message = __( 'Nothing was duplicated.', 'zaa-cc-duplicate' );
			$class   = 'notice-warning';
		}

		printf( '<div class="notice %s is-dismissible"><p>%s</p></div>', esc_attr( $class ), esc_html( $message ) );
	}

	/**
	 * List screen of a post type.
	 *
	 * @param string $post_type Post type.
	 * @return string
	 */
	private static function list_url( $post_type ) {
		return 'post' === $post_type ? admin_url( 'edit.php' ) : admin_url( 'edit.php?post_type=' . $post_type );
	}
}
