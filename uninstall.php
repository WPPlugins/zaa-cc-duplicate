<?php
/**
 * Removal of the plugin's settings. Copies already made are ordinary posts
 * and menus, left in place.
 *
 * @package Zaa_Duplicate
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'zaa_duplicate_settings' );
