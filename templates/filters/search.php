<?php
/**
 * Keyword search filter. Override in {your-theme}/flipfield-filters/filters/search.php.
 *
 * @var array $args { filter, selected (values), input_id, input { type, maxlength } }
 */

defined( 'ABSPATH' ) || exit;
?>
<div data-filter-id="<?php echo esc_attr( $args['filter']['id'] ); ?>" class="flipfield_filters-filter flipfield_filters-filter--search">
	<label class="flipfield_filters-filter__label" for="<?php echo esc_attr( $args['input_id'] ); ?>"><?php echo esc_html( $args['filter']['label'] ); ?></label>
	<input type="search" class="flipfield_filters-search" id="<?php echo esc_attr( $args['input_id'] ); ?>"
		name="<?php echo esc_attr( $args['filter']['url_key'] ); ?>"
		value="<?php echo esc_attr( $args['selected'][0] ?? '' ); ?>"
		maxlength="<?php echo esc_attr( (string) $args['input']['maxlength'] ); ?>"
		placeholder="<?php esc_attr_e( 'Search…', 'flipfield-filters' ); ?>" />
</div>
