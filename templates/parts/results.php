<?php
/**
 * Result count, items, empty message and pagination, inside grid.php or on their own (flipfield_filters_render_results()).
 * Override in {your-theme}/flipfield-filters/parts/results.php; keep the flipfield_filters-* classes and data attributes:
 * the script updates them in place.
 *
 * @var array $args {
 *     @type string $slug    Grid slug.
 *     @type array  $grid    Grid configuration.
 *     @type array  $results See Renderer::results_view().
 *     @type array  $sort    Optional: the sort menu, shown beside the count (see grid.php).
 * }
 */

use Flipfield_Filters\Renderer;

defined( 'ABSPATH' ) || exit;

$flipfield_filters_results = $args['results'];
?>
<div class="flipfield_filters-results">

	<div class="flipfield_filters-results__bar">
		<p class="flipfield_filters-count" aria-live="polite"><?php echo wp_kses_post( $flipfield_filters_results['count_html'] ); ?></p>
		<?php do_action( 'flipfield_filters_results_bar', $args['slug'] ?? '', $args['grid'] ); ?>
		<?php
		if ( ! empty( $args['sort']['options'] ) ) {
			Renderer::template( 'parts/sort', array_merge( $args['sort'], array( 'in_bar' => true ) ) );
		}
		?>
	</div>

	<?php // The values picked, each removable on its own; the script refreshes them with the results. ?>
	<div class="flipfield_filters-active" data-flipfield-filters-active <?php echo '' !== trim( $flipfield_filters_results['active_html'] ?? '' ) ? '' : 'hidden'; ?>>
		<?php echo wp_kses_post( $flipfield_filters_results['active_html'] ?? '' ); ?>
	</div>

	<div class="<?php echo esc_attr( Renderer::items_classes( $args['grid'] ) ); ?>" aria-busy="false">
		<?php
		foreach ( $flipfield_filters_results['items'] as $flipfield_filters_item ) {
			echo $flipfield_filters_item['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- item templates escape their own output.
		}
		?>
	</div>

	<p class="flipfield_filters-empty" <?php echo $flipfield_filters_results['items'] ? 'hidden' : ''; ?>><?php esc_html_e( 'No items match these filters.', 'flipfield-filters' ); ?></p>

	<nav class="flipfield_filters-pagination" aria-label="<?php esc_attr_e( 'Results pages', 'flipfield-filters' ); ?>" <?php echo $flipfield_filters_results['pagination_html'] ? '' : 'hidden'; ?>>
		<?php echo wp_kses( $flipfield_filters_results['pagination_html'], Renderer::pagination_tags() ); ?>
	</nav>

</div>
