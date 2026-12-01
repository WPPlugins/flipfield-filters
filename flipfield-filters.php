<?php
/**
 * Plugin Name:       Flipfield Filters
 * Description:       Animated, filterable grids for your custom post types, with deep support for ACF fields.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Jellob77
 * Author URI:        https://www.studio-ideo.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       flipfield-filters
 */

defined( 'ABSPATH' ) || exit;

defined( 'FLIPFIELD_FILTERS_VERSION' ) || define( 'FLIPFIELD_FILTERS_VERSION', '1.0.0' );
defined( 'FLIPFIELD_FILTERS_PATH' )    || define( 'FLIPFIELD_FILTERS_PATH', plugin_dir_path( __FILE__ ) );
defined( 'FLIPFIELD_FILTERS_URL' )     || define( 'FLIPFIELD_FILTERS_URL', plugin_dir_url( __FILE__ ) );
defined( 'FLIPFIELD_FILTERS_PRO_URL' ) || define( 'FLIPFIELD_FILTERS_PRO_URL', 'https://www.studio-ideo.com' );

require_once FLIPFIELD_FILTERS_PATH . 'includes/class-admin-ui.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-acf-fields.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/fields/class-meta-box-fields.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/fields/class-pods-fields.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/filters/class-filter-type.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/filters/class-filter-taxonomy.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/filters/class-filter-acf-choice.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/filters/class-filter-acf-boolean.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/filters/class-filter-range.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/filters/class-filter-acf-number.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/filters/class-filter-date.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/filters/class-filter-acf-text.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/filters/class-filter-author.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/filters/class-filter-search.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-filter-types.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-grids.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-sorts.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-starters.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-url-state.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-overrides.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-item-image.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-polylang.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-query-builder.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-counter.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-renderer.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-frontend.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-loop.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-archives.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-preview.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-rest.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-block.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-settings.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-grids-admin.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-post-type-origins.php';
require_once FLIPFIELD_FILTERS_PATH . 'includes/class-pro-notes.php';

// Now, before any plugin registers its content types (on init, or at plugins_loaded).
Flipfield_Filters\Post_Type_Origins::register();

add_action( 'plugins_loaded', function () {
	new Flipfield_Filters\Settings();
	new Flipfield_Filters\Grids_Admin();
	new Flipfield_Filters\Frontend();
	new Flipfield_Filters\Loop();
	new Flipfield_Filters\Archives();
	new Flipfield_Filters\Preview();
	new Flipfield_Filters\Rest();
	new Flipfield_Filters\Polylang();
	new Flipfield_Filters\Fields\Meta_Box_Fields();
	new Flipfield_Filters\Fields\Pods_Fields();
	new Flipfield_Filters\Block();
	Flipfield_Filters\Sorts::register();
} );

/**
 * Template tag: renders a grid from PHP, same output as the [flipfield_filters grid="…"] shortcode.
 */
function flipfield_filters_render( string $grid_slug, array $args = array() ): string {
	return Flipfield_Filters\Renderer::render( sanitize_key( $grid_slug ), $args );
}

/**
 * A grid's filters alone, to place apart from its results: call flipfield_filters_render_results() with the same slug
 * and settings elsewhere on the page.
 */
function flipfield_filters_render_filters( string $grid_slug, array $args = array() ): string {
	return Flipfield_Filters\Renderer::render_filters( sanitize_key( $grid_slug ), $args );
}

/**
 * A grid's results alone (count, items, pagination), driven by flipfield_filters_render_filters() elsewhere on the page.
 */
function flipfield_filters_render_results( string $grid_slug, array $args = array() ): string {
	return Flipfield_Filters\Renderer::render_results( sanitize_key( $grid_slug ), $args );
}

/**
 * Prints the attributes connecting a theme's own loop to a grid's filters, on the element wrapping the items:
 * <div <?php flipfield_filters_loop_attrs( 'projects' ); ?>>. Each item is a direct child with data-id="<?php the_ID(); ?>",
 * and the loop's query carries 'flipfield_filters' => 'projects'.
 *
 * @param string|array $grid Grid slug, or array( 'grid' => slug, ...settings ) matching the query's.
 */
function flipfield_filters_loop_attrs( $grid ): void {
	echo Flipfield_Filters\Loop::attributes( $grid ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Loop::attributes().
}

/**
 * Query args with the visitor's current filters, sort and page added, for queries that can't carry the query var
 * (e.g. get_posts()).
 *
 * @param string|array $grid Grid slug, or array( 'grid' => slug, ...settings ).
 * @param array        $args The query's own args.
 */
function flipfield_filters_get_query_args( $grid, array $args = array() ): array {
	$config = Flipfield_Filters\Loop::grid( $grid );
	return $config ? Flipfield_Filters\Loop::query_args( $config, Flipfield_Filters\Url_State::from_request( $config ), $args ) : $args;
}

/**
 * Loads a grid's styles and scripts. Call it before wp_head() (e.g. on wp_enqueue_scripts) on pages that render a
 * grid from PHP, so its styles land in <head> instead of the footer.
 */
function flipfield_filters_enqueue(): void {
	Flipfield_Filters\Frontend::enqueue_assets();
}

// Registered (not enqueued) early: admin.css depends on the palette, and the block's style is the front-end sheet.
add_action( 'init', function () {
	wp_register_style( 'flipfield-filters-palette', FLIPFIELD_FILTERS_URL . 'assets/palette.css', array(), FLIPFIELD_FILTERS_VERSION );
	wp_register_style( 'flipfield-filters-frontend', FLIPFIELD_FILTERS_URL . 'assets/frontend.css', array( 'flipfield-filters-palette' ), FLIPFIELD_FILTERS_VERSION );
}, 5 );

add_filter( 'admin_body_class', function ( $classes ) {
	$screen = get_current_screen();
	if ( $screen && false !== strpos( $screen->id, Flipfield_Filters\Admin_UI::MENU_SLUG ) ) {
		// A space after it too: some plugins append theirs without one (Tutor LMS's "tutor-lms"), which would glue to ours.
		$classes .= ' plugin-flipfield-filters ';
	}
	return $classes;
} );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	$grids    = admin_url( 'admin.php?page=' . Flipfield_Filters\Admin_UI::MENU_SLUG );
	$settings = admin_url( 'options-general.php?page=' . Flipfield_Filters\Admin_UI::SETTINGS_SLUG );
	return array_merge(
		array( 'grids' => '<a href="' . esc_url( $grids ) . '">' . esc_html__( 'Grids', 'flipfield-filters' ) . '</a>' ),
		$links,
		array( 'settings' => '<a href="' . esc_url( $settings ) . '">' . esc_html__( 'Settings', 'flipfield-filters' ) . '</a>' )
	);
} );
