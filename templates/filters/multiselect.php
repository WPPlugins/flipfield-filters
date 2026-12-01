<?php
/**
 * Dropdown of checkboxes, for long lists. Override in {your-theme}/flipfield-filters/filters/multiselect.php.
 * A <details>: it opens and closes without JavaScript too; frontend.js closes it on a click outside or Escape,
 * keeps its button's text in step and filters the list as one types.
 *
 * @var array $args Same as checkboxes.php.
 */

defined( 'ABSPATH' ) || exit;

// From this many values on, a field to find one in the list.
$flipfield_filters_findable = count( $args['options'] ) >= 10;
$flipfield_filters_picked   = array_values( array_intersect_key( $args['options'], array_flip( $args['selected'] ) ) );
$flipfield_filters_grouped  = count( $args['groups'] ) > 1 || ! empty( $args['depths'] );
?>
<div data-filter-id="<?php echo esc_attr( $args['filter']['id'] ); ?>" class="flipfield_filters-filter flipfield_filters-filter--multiselect"<?php echo null !== $args['counts'] ? ' data-counts' : ''; ?><?php echo ! empty( $args['filter']['hide_empty'] ) ? ' data-hide-empty' : ''; ?>>
	<span class="flipfield_filters-filter__label" id="<?php echo esc_attr( $args['input_id'] ); ?>-label"><?php echo esc_html( $args['filter']['label'] ); ?></span>
	<details class="flipfield_filters-multiselect" data-flipfield-filters-multiselect>
		<summary class="flipfield_filters-multiselect__button" aria-labelledby="<?php echo esc_attr( $args['input_id'] ); ?>-label <?php echo esc_attr( $args['input_id'] ); ?>-value">
			<?php // "All", the one value picked, or the first one and how many more ("Camille +2"): frontend.js writes the same. ?>
			<span class="flipfield_filters-multiselect__value" id="<?php echo esc_attr( $args['input_id'] ); ?>-value" data-none="<?php esc_attr_e( 'All', 'flipfield-filters' ); ?>"><?php
				if ( ! $flipfield_filters_picked ) {
					esc_html_e( 'All', 'flipfield-filters' );
				} else {
					echo esc_html( $flipfield_filters_picked[0] . ( count( $flipfield_filters_picked ) > 1 ? ' +' . ( count( $flipfield_filters_picked ) - 1 ) : '' ) );
				}
			?></span>
		</summary>
		<div class="flipfield_filters-multiselect__panel" role="group" aria-labelledby="<?php echo esc_attr( $args['input_id'] ); ?>-label">
			<?php if ( $flipfield_filters_findable ) : ?>
				<?php // No name: not a filter value, only a way to find one. ?>
				<input type="search" class="flipfield_filters-multiselect__find" placeholder="<?php esc_attr_e( 'Find…', 'flipfield-filters' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: filter label */ __( 'Find in %s', 'flipfield-filters' ), $args['filter']['label'] ) ); ?>" data-flipfield-filters-multiselect-find hidden />
			<?php endif; ?>
			<div class="flipfield_filters-multiselect__options">
				<?php foreach ( $args['groups'] as $flipfield_filters_group ) : ?>
					<?php if ( $flipfield_filters_grouped ) : ?>
						<div class="flipfield_filters-multiselect__group">
					<?php endif; ?>
					<?php foreach ( $flipfield_filters_group as $flipfield_filters_value => $flipfield_filters_label ) : ?>
						<label class="flipfield_filters-choice<?php echo ( null !== $args['counts'] && 0 === (int) ( $args['counts'][ $flipfield_filters_value ] ?? 0 ) ) ? ' is-empty' : ''; ?>" data-depth="<?php echo esc_attr( (string) ( $args['depths'][ $flipfield_filters_value ] ?? 0 ) ); ?>" data-label="<?php echo esc_attr( $flipfield_filters_label ); ?>"<?php echo in_array( (string) $flipfield_filters_value, $args['hidden'], true ) ? ' hidden' : ''; ?>>
							<input type="checkbox" name="<?php echo esc_attr( $args['filter']['url_key'] ); ?>[]" value="<?php echo esc_attr( $flipfield_filters_value ); ?>" <?php checked( in_array( (string) $flipfield_filters_value, $args['selected'], true ) ); ?> />
							<span><?php echo wp_kses_post( Flipfield_Filters\Renderer::option_label( $args['filter'], (string) $flipfield_filters_value, $flipfield_filters_label ) ); ?><?php if ( null !== $args['counts'] ) : ?><small class="flipfield_filters-choice__count"><?php echo esc_html( Flipfield_Filters\Renderer::format_count( (int) ( $args['counts'][ $flipfield_filters_value ] ?? 0 ) ) ); ?></small><?php endif; ?></span>
						</label>
					<?php endforeach; ?>
					<?php if ( $flipfield_filters_grouped ) : ?>
						</div>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
		</div>
	</details>
</div>
