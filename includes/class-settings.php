<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * General settings, under WP's own Settings menu where admins expect them.
 */
class Settings {

	const GROUP              = 'flipfield_filters_settings_group';
	const OPTION_DELETE_DATA = 'flipfield_filters_delete_data';
	const OPTION_STYLES_ALL  = 'flipfield_filters_styles_everywhere';
	const OPTION_GRID_ROLES  = 'flipfield_filters_grid_roles';

	// What the grids pages ask: administrators always, and the roles picked on the Access tab.
	const CAP_GRIDS = 'flipfield_filters_manage_grids';

	const RESET_NONCE_ACTION = 'flipfield_filters_reset_settings';
	const RESET_NONCE_NAME   = 'flipfield_filters_reset_nonce';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'suppress_core_notice' ), 0 );
		add_action( 'admin_notices', array( $this, 'render_toasts' ) );
		add_action( 'admin_post_flipfield_filters_reset_settings', array( $this, 'handle_reset' ) );
		add_filter( 'user_has_cap', array( $this, 'grant_grids_cap' ), 10, 4 );
	}

	/** Worked out on each check rather than stored in the roles: nothing to undo when a role is unticked or the plugin removed. */
	public function grant_grids_cap( array $allcaps, array $caps, array $args, \WP_User $user ): array {
		if ( in_array( self::CAP_GRIDS, $caps, true ) && ( ! empty( $allcaps['manage_options'] ) || array_intersect( (array) $user->roles, self::grid_roles() ) ) ) {
			$allcaps[ self::CAP_GRIDS ] = true;
		}
		return $allcaps;
	}

	/** Roles besides Administrator that can create and edit the grids. */
	public static function grid_roles(): array {
		return array_values( array_filter( (array) get_option( self::OPTION_GRID_ROLES, array() ), 'is_string' ) );
	}

	/** Only roles that exist, and never Administrator: it always has access. */
	public static function sanitize_grid_roles( $value ): array {
		$roles = array_diff( array_keys( wp_roles()->roles ), array( 'administrator' ) );
		return array_values( array_intersect( array_map( 'sanitize_key', (array) $value ), $roles ) );
	}

	public function register_menu(): void {
		add_options_page(
			__( 'Flipfield Filters', 'flipfield-filters' ),
			__( 'Flipfield Filters', 'flipfield-filters' ),
			'manage_options',
			Admin_UI::SETTINGS_SLUG,
			array( $this, 'render_page' )
		);
	}

	public function register_settings(): void {
		register_setting( self::GROUP, self::OPTION_STYLES_ALL, array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => false,
		) );
		register_setting( self::GROUP, self::OPTION_DELETE_DATA, array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => false,
		) );
		register_setting( self::GROUP, self::OPTION_GRID_ROLES, array(
			'type'              => 'array',
			'sanitize_callback' => array( self::class, 'sanitize_grid_roles' ),
			'default'           => array(),
		) );
	}

	public function enqueue_assets( string $hook ): void {
		if ( 'settings_page_' . Admin_UI::SETTINGS_SLUG !== $hook ) {
			return;
		}
		Admin_UI::enqueue_base_assets();
	}

	private function is_settings_screen(): bool {
		$screen = get_current_screen();
		return $screen && 'settings_page_' . Admin_UI::SETTINGS_SLUG === $screen->id;
	}

	// Core's full-width "Settings saved." banner is replaced by our own toast below.
	public function suppress_core_notice(): void {
		if ( ! $this->is_settings_screen() ) {
			return;
		}
		global $wp_settings_errors;
		get_settings_errors();
		$wp_settings_errors = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- intentionally emptied, see above.
	}

	public function render_toasts(): void {
		if ( ! $this->is_settings_screen() ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only flags from an already verified redirect.
		if ( isset( $_GET['flipfield_filters_reset'] ) ) {
			Admin_UI::render_toast( 'success', __( 'Settings restored to defaults.', 'flipfield-filters' ) );
		}
		if ( isset( $_GET['settings-updated'] ) ) {
			Admin_UI::render_toast( 'success', __( 'Settings saved.', 'flipfield-filters' ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = (array) apply_filters( 'flipfield_filters_settings_tabs', array() );
		// Set once and forgotten: after the tabs extensions add, so the page opens on theirs.
		$tabs['access']   = __( 'Access', 'flipfield-filters' );
		$tabs['advanced'] = __( 'Advanced', 'flipfield-filters' );
		?>
		<div class="wrap flipfield_filters-wrap">
			<div class="flipfield_filters-shell">
				<?php
				Admin_UI::render_header( __( 'General settings', 'flipfield-filters' ), function () {
					?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin_UI::MENU_SLUG ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Your grids', 'flipfield-filters' ); ?></a>
					<?php
				} );
				?>
				<div class="flipfield_filters-shell__body">
					<form method="post" action="options.php" id="flipfield_filters-settings-form" class="flipfield_filters-tabbed-form">
						<?php settings_fields( self::GROUP ); ?>

						<?php Admin_UI::render_tabs( $tabs ); ?>

						<div class="flipfield_filters-section" data-tab="access">
							<h2 class="flipfield_filters-section-title"><?php esc_html_e( 'Access', 'flipfield-filters' ); ?></h2>
							<div class="flipfield_filters-howto-cards flipfield_filters-settings-cards">
								<div class="flipfield_filters-howto-card flipfield_filters-settings-card">
									<strong class="flipfield_filters-settings-card__title"><?php echo wp_kses( self::icon( 'access' ), Admin_UI::svg_tags_allowed() ); ?><?php esc_html_e( 'Who can manage the grids', 'flipfield-filters' ); ?></strong>
									<label class="flipfield_filters-toggle-field">
										<span class="flipfield_filters-toggle">
											<input type="checkbox" class="flipfield_filters-toggle__input" checked disabled />
											<span class="flipfield_filters-toggle__track"></span>
											<span class="flipfield_filters-toggle__thumb"></span>
										</span>
										<?php echo esc_html( translate_user_role( 'Administrator' ) ); ?>
									</label>
									<?php $grid_roles = self::grid_roles(); ?>
									<?php foreach ( wp_roles()->get_names() as $role => $name ) : ?>
										<?php
										if ( 'administrator' === $role ) {
											continue;
										}
										?>
										<label class="flipfield_filters-toggle-field">
											<span class="flipfield_filters-toggle">
												<input type="checkbox" class="flipfield_filters-toggle__input" name="<?php echo esc_attr( self::OPTION_GRID_ROLES ); ?>[]" value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, $grid_roles, true ) ); ?> />
												<span class="flipfield_filters-toggle__track"></span>
												<span class="flipfield_filters-toggle__thumb"></span>
											</span>
											<?php echo esc_html( translate_user_role( $name ) ); ?>
										</label>
									<?php endforeach; ?>
									<p class="description"><?php esc_html_e( 'They can create, edit and delete the grids. These settings stay with administrators.', 'flipfield-filters' ); ?></p>
								</div>
							</div>
						</div>

						<div class="flipfield_filters-section" data-tab="advanced">
							<h2 class="flipfield_filters-section-title"><?php esc_html_e( 'Advanced', 'flipfield-filters' ); ?></h2>
							<div class="flipfield_filters-howto-cards flipfield_filters-settings-cards">
								<div class="flipfield_filters-howto-card flipfield_filters-settings-card">
									<strong class="flipfield_filters-settings-card__title"><?php echo wp_kses( self::icon( 'styles' ), Admin_UI::svg_tags_allowed() ); ?><?php esc_html_e( 'Loading', 'flipfield-filters' ); ?></strong>
									<label class="flipfield_filters-toggle-field">
										<span class="flipfield_filters-toggle">
											<input type="checkbox" class="flipfield_filters-toggle__input" name="<?php echo esc_attr( self::OPTION_STYLES_ALL ); ?>" value="1" <?php checked( (bool) get_option( self::OPTION_STYLES_ALL, false ) ); ?> />
											<span class="flipfield_filters-toggle__track"></span>
											<span class="flipfield_filters-toggle__thumb"></span>
										</span>
										<?php esc_html_e( 'Load the grid styles on every page', 'flipfield-filters' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Grids placed with the block or the shortcode load their styles on their own. Turn this on if you place grids from theme templates or widgets and they show unstyled for an instant while loading.', 'flipfield-filters' ); ?></p>
								</div>
								<div class="flipfield_filters-howto-card flipfield_filters-settings-card">
									<strong class="flipfield_filters-settings-card__title"><?php echo wp_kses( self::icon( 'delete' ), Admin_UI::svg_tags_allowed() ); ?><?php esc_html_e( 'Deleting the plugin', 'flipfield-filters' ); ?></strong>
									<label class="flipfield_filters-toggle-field">
										<span class="flipfield_filters-toggle">
											<input type="checkbox" class="flipfield_filters-toggle__input" name="<?php echo esc_attr( self::OPTION_DELETE_DATA ); ?>" value="1" <?php checked( (bool) get_option( self::OPTION_DELETE_DATA, false ) ); ?> />
											<span class="flipfield_filters-toggle__track"></span>
											<span class="flipfield_filters-toggle__thumb"></span>
										</span>
										<?php esc_html_e( 'Delete all grids and settings when the plugin is deleted', 'flipfield-filters' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Off by default, so reinstalling the plugin keeps your grids. Your content (posts, fields) is never touched.', 'flipfield-filters' ); ?></p>
								</div>
								<?php // Extensions add their own cards here (e.g. an index). ?>
								<?php do_action( 'flipfield_filters_settings_general_cards' ); ?>
							</div>
						</div>

						<?php do_action( 'flipfield_filters_settings_tab_sections' ); ?>
					</form>
				</div>
				<div class="flipfield_filters-shell__footer">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-flipfield-filters-confirm="<?php esc_attr_e( 'Restore all settings to their defaults?', 'flipfield-filters' ); ?>">
						<?php wp_nonce_field( self::RESET_NONCE_ACTION, self::RESET_NONCE_NAME ); ?>
						<input type="hidden" name="action" value="flipfield_filters_reset_settings" />
						<button type="submit" class="button button-secondary"><?php esc_html_e( 'Restore default settings', 'flipfield-filters' ); ?></button>
					</form>
					<button type="submit" form="flipfield_filters-settings-form" id="flipfield_filters-save-btn" class="button button-primary"><?php esc_html_e( 'Save Changes', 'flipfield-filters' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	/** Line icons of the Advanced tab's cards. */
	private static function icon( string $which ): string {
		$paths = array(
			// A brush: the grid's looks.
			'styles' => '<path d="M13.5 3.5l3 3-6.5 6.5-3-3z"/><path d="M7 10.5c-2 0-3.5 1.5-3.5 3.5 0 1-.5 2-1 2.5 3 .5 6-.5 6.5-3.5"/>',
			// A bin.
			'delete' => '<path d="M3.5 5.5h13M8 5.5V3.5h4v2M5 5.5l.8 11h8.4l.8-11M8.5 8.5v5M11.5 8.5v5"/>',
			// Two people: the roles.
			'access' => '<circle cx="7.5" cy="7" r="2.75"/><path d="M2.5 16c.4-2.8 2.4-4.5 5-4.5s4.6 1.7 5 4.5"/><circle cx="13.75" cy="7.5" r="2.25"/><path d="M14 11.5c2 .2 3.3 1.8 3.5 4"/>',
		);
		return '<svg class="flipfield_filters-settings-card__icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $which ] . '</svg>';
	}

	public function handle_reset(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'flipfield-filters' ), 403 );
		}
		check_admin_referer( self::RESET_NONCE_ACTION, self::RESET_NONCE_NAME );

		delete_option( self::OPTION_DELETE_DATA );
		delete_option( self::OPTION_STYLES_ALL );
		delete_option( self::OPTION_GRID_ROLES );
		do_action( 'flipfield_filters_reset_settings' );

		wp_safe_redirect( admin_url( 'options-general.php?page=' . Admin_UI::SETTINGS_SLUG . '&flipfield_filters_reset=1' ) );
		exit;
	}
}
