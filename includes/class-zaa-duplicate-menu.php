<?php
/**
 * Duplication of a classic menu (Appearance → Menus).
 *
 * @package Zaa_Duplicate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Menu duplicator.
 */
class Zaa_Duplicate_Menu {

	/**
	 * Item meta written by wp_update_nav_menu_item() itself; any other meta
	 * (Polylang language switcher, icons, mega menu options…) is copied as is.
	 */
	const CORE_META = array(
		'_menu_item_type',
		'_menu_item_menu_item_parent',
		'_menu_item_object_id',
		'_menu_item_object',
		'_menu_item_target',
		'_menu_item_classes',
		'_menu_item_xfn',
		'_menu_item_url',
		'_edit_lock',
		'_edit_last',
	);

	/**
	 * Duplicate a menu under a new name. The copy is assigned to no location.
	 *
	 * @param int    $menu_id Original menu (term) ID.
	 * @param string $name    Name of the copy.
	 * @return int|WP_Error ID of the new menu.
	 */
	public static function duplicate( $menu_id, $name ) {
		$source = wp_get_nav_menu_object( (int) $menu_id );
		$name   = trim( sanitize_text_field( $name ) );

		if ( ! $source ) {
			return new WP_Error( 'zaa_duplicate_menu_missing', __( 'The menu to duplicate does not exist.', 'zaa-cc-duplicate' ) );
		}

		if ( '' === $name ) {
			return new WP_Error( 'zaa_duplicate_menu_name', __( 'Give the new menu a name.', 'zaa-cc-duplicate' ) );
		}

		$new_id = wp_create_nav_menu( $name );

		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		// Drafts too (items added but never saved), in their menu order.
		$items = wp_get_nav_menu_items( $source->term_id, array( 'post_status' => 'publish,draft' ) );
		$map   = array();

		foreach ( (array) $items as $item ) {
			$item_id = wp_update_nav_menu_item(
				$new_id,
				0,
				// The function expects slashed data, like a $_POST.
				wp_slash(
					array(
						'menu-item-object-id'   => $item->object_id,
						'menu-item-object'      => $item->object,
						'menu-item-type'        => $item->type,
						'menu-item-position'    => $item->menu_order,
						'menu-item-title'       => $item->post_title,
						'menu-item-url'         => $item->url,
						'menu-item-description' => $item->post_content,
						'menu-item-attr-title'  => $item->post_excerpt,
						'menu-item-target'      => $item->target,
						'menu-item-classes'     => implode( ' ', array_filter( (array) $item->classes ) ),
						'menu-item-xfn'         => $item->xfn,
						'menu-item-status'      => $item->post_status,
					)
				)
			);

			if ( is_wp_error( $item_id ) ) {
				continue;
			}

			$map[ (int) $item->ID ] = (int) $item_id;
			self::copy_item_meta( $item->ID, $item_id );
		}

		// Parents once every item exists, whatever their order.
		foreach ( (array) $items as $item ) {
			$parent = (int) $item->menu_item_parent;

			if ( $parent && isset( $map[ $item->ID ], $map[ $parent ] ) ) {
				update_post_meta( $map[ $item->ID ], '_menu_item_menu_item_parent', (string) $map[ $parent ] );
			}
		}

		/**
		 * Fires once a menu has been duplicated.
		 *
		 * @param int     $new_id New menu ID.
		 * @param WP_Term $source Original menu.
		 * @param int[]   $map    Original item ID => copied item ID.
		 */
		do_action( 'zaa_duplicate_menu', $new_id, $source, $map );

		return (int) $new_id;
	}

	/**
	 * Default name of a copy: “Main menu (copy)”, then “(copy 2)”… until free.
	 *
	 * @param string $name Original name.
	 * @return string
	 */
	public static function copy_name( $name ) {
		/* translators: %s: name of the original. */
		$candidate = sprintf( __( '%s (copy)', 'zaa-cc-duplicate' ), $name );

		for ( $n = 2; wp_get_nav_menu_object( $candidate ); $n++ ) {
			/* translators: 1: name of the original, 2: copy number. */
			$candidate = sprintf( __( '%1$s (copy %2$d)', 'zaa-cc-duplicate' ), $name, $n );
		}

		return $candidate;
	}

	/**
	 * Meta that plugins attach to an item.
	 *
	 * @param int $from Original item ID.
	 * @param int $to   Copied item ID.
	 */
	private static function copy_item_meta( $from, $to ) {
		foreach ( get_post_meta( $from ) as $key => $values ) {
			if ( in_array( $key, self::CORE_META, true ) ) {
				continue;
			}

			delete_post_meta( $to, $key );

			foreach ( $values as $value ) {
				add_post_meta( $to, $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}
	}
}
