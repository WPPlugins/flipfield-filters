<?php
/**
 * An item's values for the grid's filters ("Label: value, value"). Override in {your-theme}/flipfield-filters/parts/facts.php.
 *
 * Values that mean nothing without their field name (a lone "Yes") carry a second form, "bare", which the stylesheet
 * shows instead when the grid hides field names.
 *
 * An extension can give a value's look as markup ("html", e.g. a colour swatch), shown in its place; the text stays for
 * templates that predate it.
 *
 * An extension can also give a value a look of its own: class modifiers ("tags" adds flipfield_filters-item__fact--tags).
 *
 * Values a translation plugin must leave as they are (brand names…) carry "no_translate".
 *
 * @var array $args { facts (array of { id (filter id, or '' for a value with no filter), label ('' for none), values[], bare (string[] or null: same as values), html (string[], optional), classes (string[], optional), no_translate (bool, optional) }) }
 */

use Flipfield_Filters\Renderer;

defined( 'ABSPATH' ) || exit;

if ( empty( $args['facts'] ) ) {
	return;
}
?>
<dl class="flipfield_filters-item__facts">
	<?php foreach ( $args['facts'] as $flipfield_filters_fact ) : ?>
		<?php $flipfield_filters_bare = $flipfield_filters_fact['bare'] ?? null; ?>
		<?php
		$flipfield_filters_classes = array_map( function ( $modifier ) {
			return ' flipfield_filters-item__fact--' . sanitize_html_class( $modifier );
		}, (array) ( $flipfield_filters_fact['classes'] ?? array() ) );
		// Its values only: the field name stays translatable.
		$flipfield_filters_keep = ! empty( $flipfield_filters_fact['no_translate'] ) ? ' ' . Renderer::NO_TRANSLATE : '';
		?>
		<div class="flipfield_filters-item__fact<?php echo array() === $flipfield_filters_bare ? ' flipfield_filters-item__fact--no-bare' : ''; ?><?php echo esc_attr( implode( '', $flipfield_filters_classes ) ); ?>"<?php echo '' !== $flipfield_filters_fact['id'] ? ' data-filter-id="' . esc_attr( $flipfield_filters_fact['id'] ) . '"' : ''; ?>>
			<?php if ( '' !== $flipfield_filters_fact['label'] ) : ?>
				<dt><?php echo esc_html( sprintf( /* translators: %s: field label, followed by its values */ __( '%s:', 'flipfield-filters' ), $flipfield_filters_fact['label'] ) ); ?></dt>
			<?php endif; ?>
			<?php if ( ! empty( $flipfield_filters_fact['html'] ) ) : ?>
				<dd class="flipfield_filters-item__values<?php echo esc_attr( $flipfield_filters_keep ); ?>"><?php echo wp_kses( implode( ' ', $flipfield_filters_fact['html'] ), Renderer::fact_html_tags() ); ?></dd>
			<?php else : ?>
				<dd class="flipfield_filters-item__values<?php echo $flipfield_filters_bare ? ' flipfield_filters-item__values--has-bare' : ''; ?><?php echo esc_attr( $flipfield_filters_keep ); ?>"><?php echo esc_html( implode( ', ', $flipfield_filters_fact['values'] ) ); ?></dd>
			<?php endif; ?>
			<?php if ( $flipfield_filters_bare ) : ?>
				<dd class="flipfield_filters-item__bare<?php echo esc_attr( $flipfield_filters_keep ); ?>"><?php echo esc_html( implode( ', ', $flipfield_filters_bare ) ); ?></dd>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
</dl>
