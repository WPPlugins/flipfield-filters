<?php
/**
 * Dropdown filter. Override in {your-theme}/flipfield-filters/filters/select.php.
 *
 * @var array $args { filter, options (value => label), depths (value => nesting level), selected (values), input_id, groups, counts (value => number of results, or null when hidden), hidden (values with no result, to leave out) }
 */

defined( 'ABSPATH' ) || exit;

$flipfield_filters_current = $args['selected'][0] ?? '';
?>
<div data-filter-id="<?php echo esc_attr( $args['filter']['id'] ); ?>" class="flipfield_filters-filter flipfield_filters-filter--select"<?php echo null !== $args['counts'] ? ' data-counts' : ''; ?><?php echo ! empty( $args['filter']['hide_empty'] ) ? ' data-hide-empty' : ''; ?>>
	<label class="flipfield_filters-filter__label" for="<?php echo esc_attr( $args['input_id'] ); ?>"><?php echo esc_html( $args['filter']['label'] ); ?></label>
	<select id="<?php echo esc_attr( $args['input_id'] ); ?>" name="<?php echo esc_attr( $args['filter']['url_key'] ); ?>">
		<option value=""><?php esc_html_e( 'All', 'flipfield-filters' ); ?></option>
		<?php foreach ( $args['options'] as $flipfield_filters_value => $flipfield_filters_label ) : ?>
			<?php $flipfield_filters_text = str_repeat( '— ', (int) ( $args['depths'][ $flipfield_filters_value ] ?? 0 ) ) . $flipfield_filters_label; ?>
			<option value="<?php echo esc_attr( $flipfield_filters_value ); ?>"<?php echo ! empty( $args['filter']['no_translate'] ) ? ' class="' . esc_attr( Flipfield_Filters\Renderer::NO_TRANSLATE ) . '"' : ''; ?> data-label="<?php echo esc_attr( $flipfield_filters_text ); ?>" <?php selected( (string) $flipfield_filters_value, $flipfield_filters_current ); ?><?php echo in_array( (string) $flipfield_filters_value, $args['hidden'], true ) ? ' hidden disabled' : ''; ?>><?php echo esc_html( null !== $args['counts'] ? $flipfield_filters_text . ' ' . Flipfield_Filters\Renderer::format_count( (int) ( $args['counts'][ $flipfield_filters_value ] ?? 0 ) ) : $flipfield_filters_text ); ?></option>
		<?php endforeach; ?>
	</select>
</div>
