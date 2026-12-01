<?php
/**
 * Grid wrapper: filters form and results (parts/filters-form.php, parts/results.php).
 * Override by copying to {your-theme}/flipfield-filters/grid.php. Keep the flipfield_filters-* classes
 * and data attributes of the wrapper: the script reads them.
 * The wrapper's classes and the layout box carry the filters position (top or sidebar).
 *
 * @var array $args {
 *     @type string $slug    Grid slug.
 *     @type array  $grid    Grid configuration.
 *     @type array  $state   Current filter state.
 *     @type array  $results See Renderer::results_view().
 *     @type array  $filters Prepared filters (see Renderer::filters_view()).
 *     @type array  $sort    { options (value => label, '' being the default order; empty when no sort is offered), selected, input_id, form_id }
 *                           Shown beside the result count, tied to the filters form by its form attribute.
 * }
 */

use Flipfield_Filters\Renderer;
use Flipfield_Filters\Url_State;

defined( 'ABSPATH' ) || exit;
?>
<div class="<?php echo esc_attr( Renderer::grid_classes( $args['grid'] ) ); ?>" id="flipfield-filters-<?php echo esc_attr( $args['slug'] ); ?>"
	data-grid="<?php echo esc_attr( $args['slug'] ); ?>"
	data-endpoint="<?php echo esc_url( Renderer::endpoint_url( $args['slug'], $args['grid'] ) ); ?>"
	data-motion="<?php echo esc_attr( wp_json_encode( $args['grid']['motion'] ) ); ?>"
	data-page-param="<?php echo esc_attr( Url_State::page_param( $args['grid'] ) ); ?>">
	<?php // Extensions print here, first thing inside the wrapper (e.g. a script that needs it, before it is painted). ?>
	<?php do_action( 'flipfield_filters_wrapper_start', $args['slug'], $args['grid'] ?? array() ); ?>
	<div class="flipfield_filters-layout">
		<?php
		if ( $args['filters'] || $args['sort']['options'] ) {
			Renderer::template( 'parts/filters-form', array(
				'grid'       => $args['grid'],
				'filters'    => $args['filters'],
				'sort'       => $args['sort'],
				'sort_apart' => true,
				'has_active' => $args['results']['has_active'],
				'reset_url'  => $args['results']['reset_url'],
			) );
		}
		Renderer::template( 'parts/results', array(
			'slug'    => $args['slug'],
			'grid'    => $args['grid'],
			'results' => $args['results'],
			'sort'    => $args['sort'],
		) );
		?>
	</div>
</div>
