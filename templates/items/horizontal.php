<?php
/**
 * "Horizontal" item: image on the left, title and values on the right. Override in {your-theme}/flipfield-filters/items/horizontal.php.
 * Keep the outer element's class and data-id: the animation engine tracks items by them.
 *
 * @var array $args { post (WP_Post), grid (array), facts (array of { label, values[] }), image_size (string), state (array, the filters' values; absent in previews) }
 */

use Flipfield_Filters\Renderer;

defined( 'ABSPATH' ) || exit;

$flipfield_filters_post = $args['post'];
?>
<article class="<?php echo esc_attr( Renderer::item_classes( $args ) ); ?>" data-id="<?php echo esc_attr( (string) $flipfield_filters_post->ID ); ?>">
	<a class="flipfield_filters-item__link" href="<?php echo esc_url( Renderer::item_url( $args ) ); ?>">
		<?php Renderer::template( 'parts/item-image', $args ); ?>
		<div class="flipfield_filters-item__body">
			<h3 class="flipfield_filters-item__title"><?php echo esc_html( get_the_title( $flipfield_filters_post ) ); ?></h3>
			<?php // Extensions add details here, inside the card (a price, a rating, dates…). ?>
			<?php do_action( 'flipfield_filters_item_details', $args ); ?>
			<?php Renderer::template( 'parts/facts', $args ); ?>
		</div>
	</a>
	<?php // Extensions add to the item here, outside its link (a shop button, controls). ?>
	<?php do_action( 'flipfield_filters_item_end', $args ); ?>
</article>
