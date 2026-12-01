<?php
/**
 * "From … to …" filter for numbers or dates. Override in {your-theme}/flipfield-filters/filters/range.php.
 * Keep the data-range-end attributes: the script joins both inputs into one "min..max" URL value.
 *
 * @var array $args {
 *     filter, selected (values), input_id,
 *     input { type ('number'|'date'), min, max (lowest and highest value held), prepend, append, clock (hours, shown as "1 h 45 min") }
 * }
 */

use Flipfield_Filters\Filters\Filter_Range;

defined( 'ABSPATH' ) || exit;

$flipfield_filters_input = $args['input'];
$flipfield_filters_ends  = Filter_Range::split( $args['selected'] );
$flipfield_filters_name  = $args['filter']['url_key'];
$flipfield_filters_affix = function ( string $text, string $position ) {
	if ( '' !== $text ) {
		echo '<span class="flipfield_filters-range__affix flipfield_filters-range__affix--' . esc_attr( $position ) . '">' . esc_html( $text ) . '</span>';
	}
};
?>
<fieldset data-filter-id="<?php echo esc_attr( $args['filter']['id'] ); ?>" class="flipfield_filters-filter flipfield_filters-filter--range">
	<legend class="flipfield_filters-filter__label"><?php echo esc_html( $args['filter']['label'] ); ?></legend>
	<div class="flipfield_filters-range">
		<?php foreach ( array( 'min' => __( 'From', 'flipfield-filters' ), 'max' => __( 'To', 'flipfield-filters' ) ) as $flipfield_filters_end => $flipfield_filters_end_label ) : ?>
			<label class="flipfield_filters-range__end">
				<span class="flipfield_filters-range__label"><?php echo esc_html( $flipfield_filters_end_label ); ?></span>
				<span class="flipfield_filters-range__field">
					<?php $flipfield_filters_affix( (string) ( $flipfield_filters_input['prepend'] ?? '' ), 'prepend' ); ?>
					<input type="<?php echo esc_attr( $flipfield_filters_input['type'] ); ?>"
						id="<?php echo esc_attr( $args['input_id'] . '-' . $flipfield_filters_end ); ?>"
						name="<?php echo esc_attr( $flipfield_filters_name . '[' . $flipfield_filters_end . ']' ); ?>"
						data-range-end="<?php echo esc_attr( $flipfield_filters_end ); ?>"
						value="<?php echo esc_attr( $flipfield_filters_ends[ $flipfield_filters_end ] ); ?>"
						<?php if ( 'number' === $flipfield_filters_input['type'] ) : ?>
							<?php // Bounds only as hints: as min/max attributes they would block the no-JS form on any value outside them. ?>
							step="any" inputmode="decimal" placeholder="<?php echo esc_attr( $flipfield_filters_input[ $flipfield_filters_end ] ); ?>"
						<?php else : ?>
							min="<?php echo esc_attr( $flipfield_filters_input['min'] ); ?>" max="<?php echo esc_attr( $flipfield_filters_input['max'] ); ?>"
						<?php endif; ?> />
					<?php $flipfield_filters_affix( (string) ( $flipfield_filters_input['append'] ?? '' ), 'append' ); ?>
				</span>
			</label>
		<?php endforeach; ?>
	</div>
</fieldset>
