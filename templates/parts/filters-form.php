<?php
/**
 * Filters form, inside grid.php or on its own (flipfield_filters_render_filters()).
 * Override in {your-theme}/flipfield-filters/parts/filters-form.php; keep the flipfield_filters-* classes and data attributes.
 *
 * @var array $args {
 *     @type array  $grid       Grid configuration.
 *     @type array  $filters    Prepared filters (see Renderer::filters_view()).
 *     @type array  $sort       { options, selected, input_id, form_id }
 *     @type bool   $sort_apart The sort menu is beside the result count (grid.php), not in this form.
 *     @type bool   $has_active Whether any filter is set.
 *     @type string $reset_url  URL without any filter.
 * }
 */

use Flipfield_Filters\Renderer;
use Flipfield_Filters\Url_State;

defined( 'ABSPATH' ) || exit;
?>
<?php $flipfield_filters_apart = ! empty( $args['sort_apart'] ); ?>
<?php // With no filter, the form is only there for the sort menu beside the count. ?>
<?php $flipfield_filters_text = $args['grid']['layout']['text_size'] ?? 'medium'; ?>
<form class="flipfield_filters-filters<?php echo 'medium' !== $flipfield_filters_text ? ' flipfield_filters-filters--text-' . esc_attr( $flipfield_filters_text ) : ''; ?>" id="<?php echo esc_attr( $args['sort']['form_id'] ?? '' ); ?>" method="get" action="<?php echo esc_url( strtok( Url_State::base_url( $args['grid'] ), '?' ) ); ?>" <?php echo $flipfield_filters_apart && ! $args['filters'] ? 'hidden' : ''; ?>>
	<?php foreach ( Renderer::preserved_params( $args['grid'] ) as $flipfield_filters_key => $flipfield_filters_value ) : ?>
		<input type="hidden" name="<?php echo esc_attr( $flipfield_filters_key ); ?>" value="<?php echo esc_attr( $flipfield_filters_value ); ?>" data-flipfield-filters-preserved />
	<?php endforeach; ?>

	<?php
	foreach ( $args['filters'] as $flipfield_filters_view ) {
		// Extensions can show a filter otherwise, or wrap it (e.g. behind a button).
		$flipfield_filters_view = (array) apply_filters( 'flipfield_filters_filter_view', $flipfield_filters_view, $args['grid'] );
		do_action( 'flipfield_filters_before_filter', $flipfield_filters_view, $args['grid'] );
		Renderer::template( 'filters/' . $flipfield_filters_view['filter']['ui'], $flipfield_filters_view );
		do_action( 'flipfield_filters_after_filter', $flipfield_filters_view, $args['grid'] );
	}
	?>

	<?php
	if ( $args['sort']['options'] && ! $flipfield_filters_apart ) {
		Renderer::template( 'parts/sort', $args['sort'] );
	}
	?>

	<div class="flipfield_filters-filters__actions">
		<?php // Only without JavaScript: the script applies every change at once, and hiding the button once it runs would flash it on load. ?>
		<noscript><button type="submit" class="flipfield_filters-button"><?php esc_html_e( 'Apply', 'flipfield-filters' ); ?></button></noscript>
		<a class="flipfield_filters-reset" href="<?php echo esc_url( $args['reset_url'] ); ?>" <?php echo $args['has_active'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Reset filters', 'flipfield-filters' ); ?></a>
	</div>
</form>
