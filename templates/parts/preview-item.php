<?php
/**
 * An item stood in for by grey shapes, in the Filters tab's preview (Preview::render_draft()): the filters are what it
 * shows, the items only where they sit. Keeps the class and data-id the grid's styles and scripts expect.
 *
 * @var array $args Same as an item template's.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="flipfield_filters-item flipfield_filters-item--placeholder" data-id="<?php echo esc_attr( (string) $args['post']->ID ); ?>" aria-hidden="true">
	<span class="flipfield_filters-item__shape"></span>
	<span class="flipfield_filters-item__line"></span>
	<span class="flipfield_filters-item__line flipfield_filters-item__line--short"></span>
</div>
