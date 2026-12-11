<?php
/**
 * Plugin Name:       ZAA.CC Duplicate
 * Plugin URI:        https://www.zaa.cc/en/product/zaa-cc-duplicate/
 * Description:       Duplicate pages, posts, custom post types and classic menus in one click. The copy keeps its language but leaves the Polylang translation group, so it never steals the original's translations. Settings → Duplicate.
 * Version:           1.3.4
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            [ ZAA.CC ] Design web
 * Author URI:        https://www.zaa.cc
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       zaa-cc-duplicate
 *
 * @package Zaa_Duplicate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the ZAA.CC edition of this plugin (folder zaa-duplicate) is active
 * too. Both share the same code, so only one of them may run.
 *
 * @return bool
 */
function zaa_cc_duplicate_has_conflict() {
	if ( defined( 'ZAA_DUPLICATE_VERSION' ) ) {
		return true;
	}

	$other = 'zaa-duplicate/zaa-duplicate.php';

	if ( in_array( $other, (array) get_option( 'active_plugins', array() ), true ) ) {
		return true;
	}

	return is_multisite() && array_key_exists( $other, (array) get_site_option( 'active_sitewide_plugins', array() ) );
}

if ( zaa_cc_duplicate_has_conflict() ) {
	add_action(
		'admin_notices',
		function () {
			$screen = get_current_screen();

			// Only on the Plugins screen, where the conflict can be fixed.
			if ( $screen && 'plugins' === $screen->base && current_user_can( 'activate_plugins' ) ) {
				printf(
					'<div class="notice notice-warning"><p>%s</p></div>',
					esc_html__( 'ZAA.CC Duplicate is already active from another folder (zaa-duplicate). Deactivate one of the two copies.', 'zaa-cc-duplicate' )
				);
			}
		}
	);

	return;
}

define( 'ZAA_DUPLICATE_VERSION', '1.3.4' );
define( 'ZAA_DUPLICATE_FILE', __FILE__ );
define( 'ZAA_DUPLICATE_DIR', plugin_dir_path( __FILE__ ) );
define( 'ZAA_DUPLICATE_URL', plugin_dir_url( __FILE__ ) );

require_once ZAA_DUPLICATE_DIR . 'includes/zaa-duplicate-functions.php';
require_once ZAA_DUPLICATE_DIR . 'includes/class-zaa-duplicate-post.php';
require_once ZAA_DUPLICATE_DIR . 'includes/class-zaa-duplicate-menu.php';

if ( is_admin() ) {
	require_once ZAA_DUPLICATE_DIR . 'includes/class-zaa-duplicate-admin.php';
	require_once ZAA_DUPLICATE_DIR . 'includes/class-zaa-duplicate-settings.php';
	Zaa_Duplicate_Admin::init();
	Zaa_Duplicate_Settings::init();
}

// The admin bar link shows on the front end too.
add_action( 'admin_bar_menu', 'zaa_duplicate_admin_bar_link', 90 );

// “Duplicate” on the templates of the Site Editor (WordPress 7.2+). Outside
// is_admin() too: the editor also reads its actions over the REST API.
add_action( 'init', 'zaa_duplicate_register_template_module' );
add_action( 'wp_entity_actions_api_init', 'zaa_duplicate_register_template_action', -1 );
