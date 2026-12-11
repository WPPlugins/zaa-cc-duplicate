<?php
/**
 * Settings screen: Settings → Duplicate, with the menu duplication form.
 *
 * @package Zaa_Duplicate
 */

defined( 'ABSPATH' ) || exit;

/**
 * The settings page and its two forms.
 */
class Zaa_Duplicate_Settings {

	const SLUG = 'zaa-duplicate';

	/**
	 * Hook everything.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_post_zaa_duplicate_settings', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_zaa_duplicate_menu', array( __CLASS__, 'duplicate_menu' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ZAA_DUPLICATE_FILE ), array( __CLASS__, 'action_link' ) );
	}

	/**
	 * Register the submenu.
	 */
	public static function add_page() {
		add_options_page(
			__( 'Duplicate settings', 'zaa-cc-duplicate' ),
			__( 'Duplicate', 'zaa-cc-duplicate' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * “Settings” next to Deactivate on the plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_link( $links ) {
		// The donation page in French for a French admin, in English otherwise.
		$donate = 0 === strpos( get_user_locale(), 'fr' )
			? 'https://www.zaa.cc/fr/produit/faire-un-don/'
			: 'https://www.zaa.cc/en/product/donate/';

		array_unshift(
			$links,
			'<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'zaa-cc-duplicate' ) . '</a>',
			'<a href="' . esc_url( $donate ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Donate', 'zaa-cc-duplicate' ) . '</a>'
		);

		return $links;
	}

	/**
	 * Save the settings form.
	 */
	public static function save() {
		check_admin_referer( 'zaa_duplicate_settings' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'zaa-cc-duplicate' ), 403 );
		}

		update_option( 'zaa_duplicate_settings', self::sanitize( wp_unslash( $_POST ) ) );

		wp_safe_redirect( add_query_arg( 'updated', 1, self::page_url() ) );
		exit;
	}

	/**
	 * Clean the posted settings.
	 *
	 * @param array $input Unslashed $_POST.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$status    = sanitize_key( $input['status'] ?? 'draft' );
		$available = array_keys( zaa_duplicate_available_post_types() );
		$enabled   = array_map( 'sanitize_key', (array) ( $input['post_types'] ?? array() ) );

		return array(
			'status'   => array_key_exists( $status, zaa_duplicate_statuses() ) ? $status : 'draft',
			'redirect' => 'list' === ( $input['redirect'] ?? '' ) ? 'list' : 'edit',
			'suffix'   => sanitize_text_field( $input['suffix'] ?? '' ),
			// Unticked types are stored, so new types start ticked.
			'excluded' => array_values( array_diff( $available, $enabled ) ),
		);
	}

	/**
	 * Run the menu duplication form.
	 */
	public static function duplicate_menu() {
		check_admin_referer( 'zaa_duplicate_menu' );

		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to edit menus.', 'zaa-cc-duplicate' ), 403 );
		}

		$source = absint( $_POST['menu'] ?? 0 );
		$name   = sanitize_text_field( wp_unslash( $_POST['menu_name'] ?? '' ) );
		$menu   = wp_get_nav_menu_object( $source );

		if ( '' === $name && $menu ) {
			$name = Zaa_Duplicate_Menu::copy_name( $menu->name );
		}

		$result = Zaa_Duplicate_Menu::duplicate( $source, $name );
		// An error code, never the message itself: a crafted link must not
		// be able to display any text it likes in a notice.
		$args = is_wp_error( $result )
			? array( 'menu_error' => $result->get_error_code() )
			: array( 'menu_copied' => $result );

		wp_safe_redirect( add_query_arg( $args, self::page_url() ) . '#zaa-duplicate-menu' );
		exit;
	}

	/**
	 * The page.
	 */
	public static function render() {
		$settings = zaa_duplicate_settings();
		$types    = zaa_duplicate_available_post_types();
		$menus    = wp_get_nav_menus();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Duplicate', 'zaa-cc-duplicate' ); ?></h1>

			<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag set by our own redirect after a nonce-checked save. ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'zaa-cc-duplicate' ); ?></p></div>
			<?php endif; ?>

			<p>
				<?php esc_html_e( 'A “Duplicate” link appears under each title in the lists, in the bulk actions and in the editor. The copy keeps the language of the original but is linked to none of its translations.', 'zaa-cc-duplicate' ); ?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="zaa_duplicate_settings">
				<?php wp_nonce_field( 'zaa_duplicate_settings' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="zaa-duplicate-status"><?php esc_html_e( 'Status of the copy', 'zaa-cc-duplicate' ); ?></label></th>
						<td>
							<select id="zaa-duplicate-status" name="status">
								<?php foreach ( zaa_duplicate_statuses() as $slug => $label ) : ?>
									<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $settings['status'], $slug ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Someone who cannot publish gets a copy pending review.', 'zaa-cc-duplicate' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'After duplicating', 'zaa-cc-duplicate' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'After duplicating', 'zaa-cc-duplicate' ); ?></legend>
								<label><input type="radio" name="redirect" value="edit" <?php checked( $settings['redirect'], 'edit' ); ?>> <?php esc_html_e( 'Open the copy', 'zaa-cc-duplicate' ); ?></label><br>
								<label><input type="radio" name="redirect" value="list" <?php checked( $settings['redirect'], 'list' ); ?>> <?php esc_html_e( 'Stay on the list', 'zaa-cc-duplicate' ); ?></label>
							</fieldset>
							<p class="description">
								<?php
								echo esc_html(
									zaa_duplicate_classic_editor_active()
										? __( 'The copy opens in the classic editor (Classic Editor plugin active).', 'zaa-cc-duplicate' )
										: __( 'The copy opens in the block editor.', 'zaa-cc-duplicate' )
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="zaa-duplicate-suffix"><?php esc_html_e( 'Title suffix', 'zaa-cc-duplicate' ); ?></label></th>
						<td>
							<input type="text" id="zaa-duplicate-suffix" name="suffix" value="<?php echo esc_attr( $settings['suffix'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( '(copy)', 'zaa-cc-duplicate' ); ?>">
							<p class="description"><?php esc_html_e( 'Added after the title of the copy. Leave empty to keep the same title.', 'zaa-cc-duplicate' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Content types', 'zaa-cc-duplicate' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Content types', 'zaa-cc-duplicate' ); ?></legend>
								<?php foreach ( $types as $slug => $label ) : ?>
									<label><input type="checkbox" name="post_types[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( ! in_array( $slug, $settings['excluded'], true ) ); ?>> <?php echo esc_html( $label ); ?> <code><?php echo esc_html( $slug ); ?></code></label><br>
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<hr>

			<h2 id="zaa-duplicate-menu"><?php esc_html_e( 'Duplicate a menu', 'zaa-cc-duplicate' ); ?></h2>

			<?php self::menu_notice(); ?>

			<?php if ( ! current_user_can( 'edit_theme_options' ) ) : ?>
				<p><?php esc_html_e( 'You are not allowed to edit menus.', 'zaa-cc-duplicate' ); ?></p>
			<?php elseif ( ! $menus ) : ?>
				<p><?php esc_html_e( 'There is no classic menu on this site.', 'zaa-cc-duplicate' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Classic menus (Appearance → Menus). The copy keeps every item, its hierarchy and its options; it is assigned to no location.', 'zaa-cc-duplicate' ); ?></p>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="zaa_duplicate_menu">
					<?php wp_nonce_field( 'zaa_duplicate_menu' ); ?>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="zaa-duplicate-menu-source"><?php esc_html_e( 'Menu', 'zaa-cc-duplicate' ); ?></label></th>
							<td>
								<select id="zaa-duplicate-menu-source" name="menu">
									<?php foreach ( $menus as $menu ) : ?>
										<option value="<?php echo esc_attr( $menu->term_id ); ?>"><?php echo esc_html( $menu->name ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="zaa-duplicate-menu-name"><?php esc_html_e( 'Name of the copy', 'zaa-cc-duplicate' ); ?></label></th>
							<td>
								<input type="text" id="zaa-duplicate-menu-name" name="menu_name" class="regular-text">
								<p class="description"><?php esc_html_e( 'Leave empty for “Name (copy)”.', 'zaa-cc-duplicate' ); ?></p>
							</td>
						</tr>
					</table>

					<?php submit_button( __( 'Duplicate the menu', 'zaa-cc-duplicate' ), 'secondary' ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Result of the last menu duplication.
	 *
	 * The query arguments are display-only: they are set by our own redirect
	 * after the nonce-checked form, and only pick a fixed message or a menu
	 * name escaped on output.
	 */
	private static function menu_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['menu_error'] ) ) {
			$errors = array(
				'zaa_duplicate_menu_missing' => __( 'The menu to duplicate does not exist.', 'zaa-cc-duplicate' ),
				'zaa_duplicate_menu_name'    => __( 'Give the new menu a name.', 'zaa-cc-duplicate' ),
				'menu_exists'                => __( 'A menu with this name already exists.', 'zaa-cc-duplicate' ),
			);
			$code   = sanitize_key( wp_unslash( $_GET['menu_error'] ) );

			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html( $errors[ $code ] ?? __( 'The menu could not be duplicated.', 'zaa-cc-duplicate' ) )
			);

			return;
		}

		$menu = isset( $_GET['menu_copied'] ) ? wp_get_nav_menu_object( absint( $_GET['menu_copied'] ) ) : false;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! $menu ) {
			return;
		}

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
			/* translators: %s: name of the new menu. */
			esc_html( sprintf( __( 'Menu “%s” created.', 'zaa-cc-duplicate' ), $menu->name ) ),
			esc_url( admin_url( 'nav-menus.php?action=edit&menu=' . $menu->term_id ) ),
			esc_html__( 'Edit it', 'zaa-cc-duplicate' )
		);
	}

	/**
	 * URL of the page.
	 *
	 * @return string
	 */
	private static function page_url() {
		return admin_url( 'options-general.php?page=' . self::SLUG );
	}
}
