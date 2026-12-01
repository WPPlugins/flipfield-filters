<?php
/**
 * An item's picture, in a frame of the grid's ratio (empty frame when there is none, so items keep one shape). Which
 * image it is depends on the grid's image source (Item_Image). Override in {your-theme}/flipfield-filters/parts/item-image.php.
 *
 * @var array $args { post (WP_Post), grid (array), image_size (string) }
 */

use Flipfield_Filters\Item_Image;

defined( 'ABSPATH' ) || exit;

$flipfield_filters_image = isset( $args['grid'] ) ? Item_Image::id( $args['grid'], $args['post'] ) : (int) get_post_thumbnail_id( $args['post'] );
?>
<div class="flipfield_filters-item__media<?php echo $flipfield_filters_image ? '' : ' flipfield_filters-item__media--empty'; ?>">
	<?php
	if ( $flipfield_filters_image ) {
		// width/height attributes reserve the space before the image loads, so layout measurements stay right.
		echo wp_get_attachment_image( $flipfield_filters_image, $args['image_size'], false, array(
			'class'   => 'flipfield_filters-item__image',
			'loading' => 'lazy',
			'alt'     => '',
		) );
	}
	// Extensions lay things over the picture here (e.g. a calendar date); the frame is positioned for them.
	do_action( 'flipfield_filters_item_media', $args );
	?>
</div>
