<?php
/**
 * Single-choice filter. Override in {your-theme}/flipfield-filters/filters/radios.php.
 *
 * @var array $args {
 *     filter, options (value => label), depths (value => nesting level), selected (values), input_id,
 *     groups (list of value => label: one per top-level term for hierarchical sources, else a single group),
 *     counts (value => number of results, or null when hidden), hidden (values with no result, to leave out)
 * }
 */

defined( 'ABSPATH' ) || exit;

$flipfield_filters_current = $args['selected'][0] ?? '';
$flipfield_filters_grouped = count( $args['groups'] ) > 1 || ! empty( $args['depths'] );
?>
<fieldset data-filter-id="<?php echo esc_attr( $args['filter']['id'] ); ?>" class="flipfield_filters-filter flipfield_filters-filter--radios"<?php echo null !== $args['counts'] ? ' data-counts' : ''; ?><?php echo ! empty( $args['filter']['hide_empty'] ) ? ' data-hide-empty' : ''; ?>>
	<legend class="flipfield_filters-filter__label"><?php echo esc_html( $args['filter']['label'] ); ?></legend>
	<div class="flipfield_filters-filter__options">
		<label class="flipfield_filters-choice">
			<input type="radio" name="<?php echo esc_attr( $args['filter']['url_key'] ); ?>" value="" <?php checked( '', $flipfield_filters_current ); ?> />
			<span><?php esc_html_e( 'All', 'flipfield-filters' ); ?></span>
		</label>
		<?php foreach ( $args['groups'] as $flipfield_filters_group ) : ?>
			<?php if ( $flipfield_filters_grouped ) : ?>
				<div class="flipfield_filters-choice-group">
			<?php endif; ?>
			<?php foreach ( $flipfield_filters_group as $flipfield_filters_value => $flipfield_filters_label ) : ?>
				<label class="flipfield_filters-choice<?php echo ( null !== $args['counts'] && 0 === (int) ( $args['counts'][ $flipfield_filters_value ] ?? 0 ) ) ? ' is-empty' : ''; ?>" data-depth="<?php echo esc_attr( (string) ( $args['depths'][ $flipfield_filters_value ] ?? 0 ) ); ?>" data-label="<?php echo esc_attr( $flipfield_filters_label ); ?>"<?php echo in_array( (string) $flipfield_filters_value, $args['hidden'], true ) ? ' hidden' : ''; ?>>
					<input type="radio" name="<?php echo esc_attr( $args['filter']['url_key'] ); ?>" value="<?php echo esc_attr( $flipfield_filters_value ); ?>" <?php checked( (string) $flipfield_filters_value, $flipfield_filters_current ); ?> />
					<span><?php echo wp_kses_post( Flipfield_Filters\Renderer::option_label( $args['filter'], (string) $flipfield_filters_value, $flipfield_filters_label ) ); ?><?php if ( null !== $args['counts'] ) : ?><small class="flipfield_filters-choice__count"><?php echo esc_html( Flipfield_Filters\Renderer::format_count( (int) ( $args['counts'][ $flipfield_filters_value ] ?? 0 ) ) ); ?></small><?php endif; ?></span>
				</label>
			<?php endforeach; ?>
			<?php if ( $flipfield_filters_grouped ) : ?>
				</div>
			<?php endif; ?>
		<?php endforeach; ?>
	</div>
</fieldset>
