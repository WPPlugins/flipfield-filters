<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Where an item's picture comes from (grid setting, Items tab): the featured image, an ACF image field, the first
 * image of an ACF gallery or of the content, or none. Anything else through the flipfield_filters_item_image_id filter.
 */
class Item_Image {

	const FEATURED = 'featured';
	const CONTENT  = 'content';
	const NONE     = 'none';
	// Prefixes of field sources; a dash, not a colon, as the grid form sanitizes keys.
	const ACF     = 'acf-';
	const GALLERY = 'acfgallery-';

	/**
	 * @return array<string,string> Source => label, for a post type.
	 */
	public static function sources( string $post_type ): array {
		$out = array( self::FEATURED => __( 'Featured image', 'flipfield-filters' ) );
		foreach ( Acf_Fields::get_fields( $post_type ) as $key => $field ) {
			if ( 'image' === $field['type'] ) {
				/* translators: %s: ACF field label */
				$out[ self::ACF . $key ] = sprintf( __( 'Field: %s', 'flipfield-filters' ), $field['label'] );
			} elseif ( 'gallery' === $field['type'] ) {
				/* translators: %s: ACF gallery field label */
				$out[ self::GALLERY . $key ] = sprintf( __( 'First image of: %s', 'flipfield-filters' ), $field['label'] );
			}
		}
		$out[ self::CONTENT ] = __( 'First image in the content', 'flipfield-filters' );
		$out[ self::NONE ]    = __( 'No image', 'flipfield-filters' );
		return $out;
	}

	/** The attachment an item shows, 0 for none: the grid's source, else the featured image if the grid falls back to it. */
	public static function id( array $grid, \WP_Post $post ): int {
		$source = $grid['item']['image_source'] ?? self::FEATURED;
		$id     = self::from_source( $source, $post, $grid['source']['post_type'] );
		if ( ! $id && self::NONE !== $source && ! empty( $grid['item']['image_fallback'] ) ) {
			$id = (int) get_post_thumbnail_id( $post );
		}
		return (int) apply_filters( 'flipfield_filters_item_image_id', $id, $post, $grid );
	}

	/** One source's attachment for an item, without the fallback. */
	public static function from_source( string $source, \WP_Post $post, string $post_type ): int {
		if ( self::FEATURED === $source ) {
			return (int) get_post_thumbnail_id( $post );
		}
		if ( self::CONTENT === $source ) {
			return self::first_in_content( $post );
		}
		foreach ( array( self::ACF, self::GALLERY ) as $prefix ) {
			if ( 0 !== strpos( $source, $prefix ) ) {
				continue;
			}
			$field = Acf_Fields::get_field( $post_type, substr( $source, strlen( $prefix ) ) );
			if ( ! $field ) {
				return 0;
			}
			// The raw meta: an attachment id (an image field) or a list of them (a gallery), whatever the return format.
			$raw = maybe_unserialize( get_post_meta( $post->ID, $field['name'], true ) );
			$raw = is_array( $raw ) ? reset( $raw ) : $raw;
			return self::attachment( $raw );
		}
		return 0;
	}

	private static function first_in_content( \WP_Post $post ): int {
		// Images inserted by the editor carry their attachment id in a class.
		if ( preg_match( '/wp-image-(\d+)/', $post->post_content, $match ) ) {
			return self::attachment( $match[1] );
		}
		if ( preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/i', $post->post_content, $match ) ) {
			return attachment_url_to_postid( $match[1] );
		}
		return 0;
	}

	/** @param mixed $value An attachment id, or an image URL from the media library. */
	private static function attachment( $value ): int {
		if ( is_numeric( $value ) ) {
			return wp_attachment_is_image( (int) $value ) ? (int) $value : 0;
		}
		return is_string( $value ) && '' !== $value ? attachment_url_to_postid( $value ) : 0;
	}
}
