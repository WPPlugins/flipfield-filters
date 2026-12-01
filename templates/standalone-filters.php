<?php
/**
 * A grid's filters on their own (flipfield_filters_render_filters()), linked to its results by the grid slug.
 * Override in {your-theme}/flipfield-filters/standalone-filters.php; keep the wrapper's data attribute.
 *
 * @var array $args {
 *     @type string $slug   Grid slug.
 *     @type bool   $column Filters stacked in a column (position "left" or "right") rather than in a row.
 *     @type array  $form   Arguments of parts/filters-form.php.
 * }
 */

use Flipfield_Filters\Renderer;

defined( 'ABSPATH' ) || exit;
?>
<div class="flipfield_filters-panel<?php echo $args['column'] ? ' flipfield_filters-panel--column' : ''; ?>" data-flipfield-filters-for="<?php echo esc_attr( $args['slug'] ); ?>">
	<?php // Extensions print here, first thing inside the wrapper (e.g. a script that needs it, before it is painted). ?>
	<?php do_action( 'flipfield_filters_wrapper_start', $args['slug'], $args['grid'] ?? array() ); ?>
	<?php Renderer::template( 'parts/filters-form', $args['form'] ); ?>
</div>
