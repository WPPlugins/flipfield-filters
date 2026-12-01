<?php
/**
 * On/off filter: one pill named after the filter, checked means "only items where it is on".
 * Override in {your-theme}/flipfield-filters/filters/toggle.php.
 *
 * @var array $args { filter, options ('1' => on label, '0' => off label), selected (values), input_id, counts (value => number of results, or null when hidden), hidden (values with no result, to leave out) }
 */

defined( 'ABSPATH' ) || exit;

$flipfield_filters_count = null !== $args['counts'] ? (int) ( $args['counts']['1'] ?? 0 ) : null;
?>
<div data-filter-id="<?php echo esc_attr( $args['filter']['id'] ); ?>" class="flipfield_filters-filter flipfield_filters-filter--toggle"<?php echo null !== $args['counts'] ? ' data-counts' : ''; ?><?php echo ! empty( $args['filter']['hide_empty'] ) ? ' data-hide-empty' : ''; ?>>
	<div class="flipfield_filters-filter__options">
		<label class="flipfield_filters-choice<?php echo 0 === $flipfield_filters_count ? ' is-empty' : ''; ?>"<?php echo in_array( '1', $args['hidden'], true ) ? ' hidden' : ''; ?>>
			<input type="checkbox" id="<?php echo esc_attr( $args['input_id'] ); ?>" name="<?php echo esc_attr( $args['filter']['url_key'] ); ?>" value="1" <?php checked( in_array( '1', $args['selected'], true ) ); ?> />
			<span><?php echo esc_html( $args['filter']['label'] ); ?><?php if ( null !== $flipfield_filters_count ) : ?><small class="flipfield_filters-choice__count"><?php echo esc_html( Flipfield_Filters\Renderer::format_count( $flipfield_filters_count ) ); ?></small><?php endif; ?></span>
		</label>
	</div>
</div>
