<?php
/**
 * Sort dropdown. Override in {your-theme}/flipfield-filters/parts/sort.php.
 * Keep data-flipfield-filters-sort: resetting the filters leaves this field alone.
 *
 * @var array $args { options (value => label, '' being the grid's default order), selected, input_id, name (the URL param),
 *                   form_id (the filters form it belongs to), in_bar (beside the result count rather than among the filters) }
 */

use Flipfield_Filters\Sorts;

defined( 'ABSPATH' ) || exit;
?>
<?php $flipfield_filters_in_bar = ! empty( $args['in_bar'] ); ?>
<div class="<?php echo esc_attr( $flipfield_filters_in_bar ? 'flipfield_filters-sort flipfield_filters-sort--bar' : 'flipfield_filters-filter flipfield_filters-filter--select flipfield_filters-sort' ); ?>">
	<label class="<?php echo esc_attr( $flipfield_filters_in_bar ? 'flipfield_filters-sort__label' : 'flipfield_filters-filter__label' ); ?>" for="<?php echo esc_attr( $args['input_id'] ); ?>"><?php esc_html_e( 'Sort by', 'flipfield-filters' ); ?></label>
	<?php // Outside the form, the form attribute still sends it with the filters. ?>
	<select id="<?php echo esc_attr( $args['input_id'] ); ?>" name="<?php echo esc_attr( $args['name'] ?? Sorts::PARAM ); ?>" <?php echo $flipfield_filters_in_bar && ! empty( $args['form_id'] ) ? 'form="' . esc_attr( $args['form_id'] ) . '"' : ''; ?> data-flipfield-filters-sort>
		<?php foreach ( $args['options'] as $flipfield_filters_value => $flipfield_filters_label ) : ?>
			<option value="<?php echo esc_attr( (string) $flipfield_filters_value ); ?>" <?php selected( (string) $flipfield_filters_value, $args['selected'] ); ?>><?php echo esc_html( $flipfield_filters_label ); ?></option>
		<?php endforeach; ?>
	</select>
</div>
