<?php
/**
 * Duplication of a post, page or custom post type.
 *
 * Generic on purpose: the post row, every taxonomy and every meta are copied
 * as they are, so the fields of ACF, Yoast, ZAA plugins and the like follow
 * without each plugin being listed. Only Polylang needs care: its translation
 * group is a taxonomy (post_translations), and copying it would drop the copy
 * into the original's group.
 *
 * @package Zaa_Duplicate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Post duplicator.
 */
class Zaa_Duplicate_Post {

	/**
	 * Taxonomies never copied as such. Polylang's language is set again
	 * through its API; its translation group is left behind.
	 */
	const SKIP_TAXONOMIES = array( 'post_translations', 'language' );

	/**
	 * Meta tied to the original's history or editing session.
	 */
	const SKIP_META = array(
		'_edit_lock',
		'_edit_last',
		'_wp_old_slug',
		'_wp_old_date',
		'_wp_desired_post_slug',
		'_wp_trash_meta_status',
		'_wp_trash_meta_time',
		'_wp_trash_meta_comments_status',
		'_encloseme',
		'_pingme',
		'classic-editor-remember',
	);

	/**
	 * Meta prefixes skipped: Jetpack's “already shared on social media” flags.
	 */
	const SKIP_META_PREFIXES = array( '_wpas_done_' );

	/**
	 * Duplicate a post.
	 *
	 * @param int    $post_id Original post ID.
	 * @param string $status  Status of the copy (draft, pending, private, publish).
	 *                        Lowered to pending when the user cannot publish.
	 * @param string $suffix  Appended to the title, after a space, when not empty.
	 * @return int|WP_Error ID of the copy.
	 */
	public static function duplicate( $post_id, $status = 'draft', $suffix = '' ) {
		$post = get_post( $post_id );

		if ( ! $post || 'auto-draft' === $post->post_status ) {
			return new WP_Error( 'zaa_duplicate_missing', __( 'The post to duplicate does not exist.', 'zaa-cc-duplicate' ) );
		}

		$status = self::allowed_status( $post->post_type, $status );
		$title  = '' === $suffix ? $post->post_title : $post->post_title . ' ' . $suffix;

		// Always created as a draft, then switched once terms and meta are in
		// place: hooks that run on publication (Yoast, sitemaps, caches) see
		// the complete copy.
		$new_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => $post->post_type,
					'post_status'    => 'draft',
					'post_title'     => $title,
					'post_content'   => $post->post_content,
					'post_excerpt'   => $post->post_excerpt,
					'post_author'    => get_current_user_id(),
					'post_parent'    => $post->post_parent,
					'menu_order'     => $post->menu_order,
					'post_password'  => $post->post_password,
					'post_mime_type' => $post->post_mime_type,
					'comment_status' => $post->comment_status,
					'ping_status'    => $post->ping_status,
				)
			),
			true
		);

		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		self::copy_language( $post->ID, $new_id );
		self::copy_terms( $post, $new_id );
		self::copy_meta( $post->ID, $new_id );

		if ( 'draft' !== $status ) {
			wp_update_post(
				array(
					'ID'          => $new_id,
					'post_status' => $status,
				)
			);
		}

		/**
		 * Fires once a post has been duplicated.
		 *
		 * @param int     $new_id Copy ID.
		 * @param WP_Post $post   Original post.
		 */
		do_action( 'zaa_duplicate_post', $new_id, $post );

		return $new_id;
	}

	/**
	 * Status of the copy, lowered to pending for a user who cannot publish.
	 *
	 * @param string $post_type Post type.
	 * @param string $status    Wanted status.
	 * @return string
	 */
	public static function allowed_status( $post_type, $status ) {
		if ( ! array_key_exists( $status, zaa_duplicate_statuses() ) ) {
			return 'draft';
		}

		if ( in_array( $status, array( 'publish', 'private' ), true ) ) {
			$object = get_post_type_object( $post_type );

			if ( ! $object || ! current_user_can( $object->cap->publish_posts ) ) {
				return 'pending';
			}
		}

		return $status;
	}

	/**
	 * Same language as the original, outside its translation group.
	 *
	 * @param int $from Original ID.
	 * @param int $to   Copy ID.
	 */
	private static function copy_language( $from, $to ) {
		if ( ! function_exists( 'pll_get_post_language' ) || ! function_exists( 'pll_set_post_language' ) ) {
			return;
		}

		$lang = pll_get_post_language( $from, 'slug' );

		if ( $lang ) {
			pll_set_post_language( $to, $lang );
		}
	}

	/**
	 * Every term of every taxonomy of the type, by ID.
	 *
	 * @param WP_Post $post Original.
	 * @param int     $to   Copy ID.
	 */
	private static function copy_terms( $post, $to ) {
		/**
		 * Taxonomies left out of the copy.
		 *
		 * @param string[] $skip      Taxonomy slugs.
		 * @param WP_Post  $post      Original.
		 */
		$skip = (array) apply_filters( 'zaa_duplicate_skip_taxonomies', self::SKIP_TAXONOMIES, $post );

		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			if ( in_array( $taxonomy, $skip, true ) ) {
				continue;
			}

			$terms = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );

			if ( is_wp_error( $terms ) || ! $terms ) {
				continue;
			}

			wp_set_object_terms( $to, array_map( 'intval', $terms ), $taxonomy );
		}
	}

	/**
	 * Every meta, each value of a multi-valued key included.
	 *
	 * @param int $from Original ID.
	 * @param int $to   Copy ID.
	 */
	private static function copy_meta( $from, $to ) {
		/**
		 * Meta keys left out of the copy.
		 *
		 * @param string[] $skip Meta keys.
		 * @param int      $from Original ID.
		 */
		$skip = (array) apply_filters( 'zaa_duplicate_skip_meta', self::SKIP_META, $from );

		foreach ( get_post_meta( $from ) as $key => $values ) {
			if ( in_array( $key, $skip, true ) || self::skipped_prefix( $key ) ) {
				continue;
			}

			// wp_insert_post() may already have written this key (e.g. a
			// default added on save_post): the original's values replace it.
			delete_post_meta( $to, $key );

			foreach ( $values as $value ) {
				// Raw values straight from the database: unserialized here,
				// serialized again by add_post_meta(), slashes kept by wp_slash().
				add_post_meta( $to, $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}
	}

	/**
	 * Whether the key starts with a skipped prefix.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	private static function skipped_prefix( $key ) {
		foreach ( self::SKIP_META_PREFIXES as $prefix ) {
			if ( 0 === strpos( $key, $prefix ) ) {
				return true;
			}
		}

		return false;
	}
}
