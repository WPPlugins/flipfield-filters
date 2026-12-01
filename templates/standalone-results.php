<?php
/**
 * A grid's results on their own (flipfield_filters_render_results()); its filters can be anywhere on the page.
 * Override in {your-theme}/flipfield-filters/standalone-results.php; keep the wrapper's classes and data attributes.
 *
 * @var array $args {
 *     @type string $slug    Grid slug.
 *     @type array  $grid    Grid configuration.
 *     @type array  $results See Renderer::results_view().
 * }
 */

use Flipfield_Filters\Renderer;
use Flipfield_Filters\Url_State;

defined( 'ABSPATH' ) || exit;
?>
<div class="<?php echo esc_attr( Renderer::results_classes( $args['grid'] ) ); ?>" id="flipfield-filters-<?php echo esc_attr( $args['slug'] ); ?>"
	data-grid="<?php echo esc_attr( $args['slug'] ); ?>"
	data-endpoint="<?php echo esc_url( Renderer::endpoint_url( $args['slug'], $args['grid'] ) ); ?>"
	data-motion="<?php echo esc_attr( wp_json_encode( $args['grid']['motion'] ) ); ?>"
	data-page-param="<?php echo esc_attr( Url_State::page_param( $args['grid'] ) ); ?>">
	<?php // Extensions print here, first thing inside the wrapper (e.g. a script that needs it, before it is painted). ?>
	<?php do_action( 'flipfield_filters_wrapper_start', $args['slug'], $args['grid'] ?? array() ); ?>
	<?php
	Renderer::template( 'parts/results', array(
		'slug'    => $args['slug'],
		'grid'    => $args['grid'],
		'results' => $args['results'],
	) );
	?>
</div>
