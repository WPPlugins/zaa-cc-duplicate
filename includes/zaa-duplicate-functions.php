<?php
/**
 * Shared helpers: settings, post types, links.
 *
 * @package Zaa_Duplicate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings merged over their defaults.
 *
 * `excluded` lists the post types switched off, rather than those switched
 * on, so a custom post type registered later is duplicable right away.
 *
 * @return array{status:string,redirect:string,suffix:string,excluded:string[]}
 */
function zaa_duplicate_settings() {
	// Asked for on every page of a logged-in user. WordPress keeps the
	// autoloaded options in memory, but an option that does not exist (the
	// settings were never saved) costs one query on each page: the first
	// time, it is created empty, or switched back to autoload, so every later
	// read comes from memory.
	if ( ! array_key_exists( 'zaa_duplicate_settings', wp_load_alloptions() ) ) {
		$missing = new stdClass();

		if ( get_option( 'zaa_duplicate_settings', $missing ) === $missing ) {
			add_option( 'zaa_duplicate_settings', array(), '', true );
		} elseif ( function_exists( 'wp_set_option_autoload' ) ) {
			wp_set_option_autoload( 'zaa_duplicate_settings', true );
		}
	}

	$saved = get_option( 'zaa_duplicate_settings', array() );

	return wp_parse_args(
		is_array( $saved ) ? $saved : array(),
		array(
			'status'   => 'draft',
			'redirect' => 'edit',
			'suffix'   => '',
			'excluded' => array(),
		)
	);
}

/**
 * Statuses a copy can be created with, keyed by slug.
 *
 * @return array<string,string>
 */
function zaa_duplicate_statuses() {
	return array(
		'draft'   => __( 'Draft', 'zaa-cc-duplicate' ),
		'pending' => __( 'Pending review', 'zaa-cc-duplicate' ),
		'private' => __( 'Private', 'zaa-cc-duplicate' ),
		'publish' => __( 'Published', 'zaa-cc-duplicate' ),
	);
}

/**
 * Post types offered on the settings screen, slug => label.
 *
 * Internal types (media, menus, templates, ACF definitions) and WooCommerce
 * types, which come with their own duplication, are left out.
 *
 * @return array<string,string>
 */
function zaa_duplicate_available_post_types() {
	$skip = array(
		'attachment',
		'nav_menu_item',
		'revision',
		'customize_changeset',
		'oembed_cache',
		'user_request',
		'wp_template',
		'wp_template_part',
		'wp_global_styles',
		'wp_navigation',
		'wp_font_family',
		'wp_font_face',
		'acf-field-group',
		'acf-field',
		'acf-post-type',
		'acf-taxonomy',
		'acf-ui-options-page',
		'product',
		'product_variation',
		'shop_order',
		'shop_order_refund',
		'shop_order_placehold',
		'shop_coupon',
	);

	/**
	 * Post types never offered for duplication.
	 *
	 * @param string[] $skip Post type slugs.
	 */
	$skip  = (array) apply_filters( 'zaa_duplicate_skip_post_types', $skip );
	$types = array();

	foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $slug => $object ) {
		if ( in_array( $slug, $skip, true ) ) {
			continue;
		}

		$types[ $slug ] = $object->labels->singular_name;
	}

	return $types;
}

/**
 * Whether this post type gets the Duplicate links.
 *
 * @param string $post_type Post type slug.
 * @return bool
 */
function zaa_duplicate_is_enabled( $post_type ) {
	if ( ! array_key_exists( $post_type, zaa_duplicate_available_post_types() ) ) {
		return false;
	}

	return ! in_array( $post_type, zaa_duplicate_settings()['excluded'], true );
}

/**
 * Whether the current user may duplicate this post.
 *
 * @param WP_Post|int $post Post or ID.
 * @return bool
 */
function zaa_duplicate_user_can( $post ) {
	$post = get_post( $post );

	if ( ! $post || ! zaa_duplicate_is_enabled( $post->post_type ) ) {
		return false;
	}

	$object = get_post_type_object( $post->post_type );

	return current_user_can( 'edit_post', $post->ID ) && current_user_can( $object->cap->create_posts );
}

/**
 * Nonced link that duplicates a post.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function zaa_duplicate_link( $post_id ) {
	return wp_nonce_url(
		admin_url( 'admin.php?action=zaa_duplicate&post=' . (int) $post_id ),
		'zaa_duplicate_' . (int) $post_id
	);
}

/**
 * Whether the Classic Editor plugin is running.
 *
 * @return bool
 */
function zaa_duplicate_classic_editor_active() {
	/**
	 * Force the Classic Editor detection (tests, custom setups).
	 *
	 * @param bool $active Whether the Classic Editor plugin is loaded.
	 */
	return (bool) apply_filters( 'zaa_duplicate_classic_editor_active', class_exists( 'Classic_Editor' ) );
}

/**
 * Edit screen of the copy: the classic editor when the Classic Editor plugin
 * is active, the block editor otherwise.
 *
 * The `classic-editor` query arg wins over the per-post choice Classic Editor
 * remembers, so the copy opens in the classic editor even when its original
 * was last edited with blocks.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function zaa_duplicate_editor_url( $post_id ) {
	$url = admin_url( 'post.php?post=' . (int) $post_id . '&action=edit' );

	if ( zaa_duplicate_classic_editor_active() ) {
		$url = add_query_arg( 'classic-editor', '', $url );
	}

	return $url;
}

/**
 * “Duplicate” under “Edit” in the admin bar, on a single post on the front end.
 *
 * @param WP_Admin_Bar $bar Admin bar.
 */
function zaa_duplicate_admin_bar_link( $bar ) {
	if ( is_admin() || ! is_singular() ) {
		return;
	}

	$post = get_queried_object();

	if ( ! $post instanceof WP_Post || ! zaa_duplicate_user_can( $post ) ) {
		return;
	}

	$bar->add_node(
		array(
			'parent' => 'edit',
			'id'     => 'zaa-duplicate',
			'title'  => esc_html__( 'Duplicate', 'zaa-cc-duplicate' ),
			'href'   => zaa_duplicate_link( $post->ID ),
		)
	);
}

/**
 * Script module of the “Duplicate” action of templates: the JavaScript half
 * of zaa_duplicate_register_template_action(). Only registered here; the
 * editor imports it when the actions menu of a template needs it.
 */
function zaa_duplicate_register_template_module() {
	// Each function is tested by name: the plugin still runs on WordPress 6.0,
	// where none of them exists (script modules 6.5, their translations 7.0,
	// entity actions 7.2).
	if (
		! is_admin()
		|| ! function_exists( 'wp_register_entity_actions' )
		|| ! function_exists( 'wp_register_script_module' )
		|| ! function_exists( 'wp_set_script_module_translations' )
	) {
		return;
	}

	wp_register_script_module(
		'zaa-cc-duplicate/template-actions',
		ZAA_DUPLICATE_URL . 'assets/js/template-actions.js',
		array(),
		ZAA_DUPLICATE_VERSION
	);

	wp_set_script_module_translations( 'zaa-cc-duplicate/template-actions', 'zaa-cc-duplicate' );
}

/**
 * “Duplicate” in the actions menu of a template, in the Site Editor
 * (Appearance → Editor → Templates). Entity actions API of WordPress 7.2;
 * on an older WordPress the hook never fires and the menu stays as it is.
 *
 * Hooked before the actions of WordPress itself (priority 0), so the choice
 * comes right after “Edit” rather than below “Delete”.
 */
function zaa_duplicate_register_template_action() {
	$type = get_post_type_object( 'wp_template' );

	if ( ! $type || ! current_user_can( $type->cap->create_posts ) ) {
		return;
	}

	wp_register_entity_actions(
		'zaa-cc-duplicate',
		'postType',
		'wp_template',
		array(
			array(
				'id'           => 'zaa-duplicate-template',
				'label'        => __( 'Duplicate', 'zaa-cc-duplicate' ),
				'context'      => 'list',
				'supportsBulk' => false,
			),
		),
		'zaa-cc-duplicate/template-actions'
	);
}
