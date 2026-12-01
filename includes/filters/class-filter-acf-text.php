<?php
namespace Flipfield_Filters\Filters;

use Flipfield_Filters\Acf_Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Text fields (ACF, Meta Box, Pods), filtered by exact value: every distinct value held becomes an option (e.g. a city).
 */
class Filter_Acf_Text extends Filter_Type {

	const CACHE_GROUP = 'flipfield_filters_text';
	// Past this, a list of free-text values is no longer a usable filter; a search filter fits better.
	const MAX_OPTIONS = 200;

	public function id(): string {
		return 'acf_text';
	}

	public function group_label(): string {
		return __( 'Text fields (exact values)', 'flipfield-filters' );
	}

	public function sources( string $post_type ): array {
		$out = array();
		foreach ( Acf_Fields::get_fields( $post_type ) as $key => $field ) {
			if ( 'text' === $field['type'] ) {
				$out[ $key ] = $field['label'];
			}
		}
		return $out;
	}

	public function get_options( array $filter, string $post_type ): array {
		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		if ( ! $field ) {
			return array();
		}
		// The language too: Polylang narrows the query below to the page's.
		$key     = md5( $post_type . $field['name'] . wp_cache_get_last_changed( 'posts' ) . \Flipfield_Filters\Polylang::language() );
		$options = wp_cache_get( $key, self::CACHE_GROUP );
		if ( false === $options ) {
			$options = array();
			foreach ( \Flipfield_Filters\Query_Builder::meta_values( \Flipfield_Filters\Query_Builder::published_ids( $post_type ), $field['name'] ) as $rows ) {
				$value = $this->clean( reset( $rows ) );
				if ( '' !== $value ) {
					$options[ $value ] = $value;
				}
			}
			uksort( $options, 'strnatcasecmp' );
			$options = array_slice( $options, 0, self::MAX_OPTIONS, true );
			wp_cache_set( $key, $options, self::CACHE_GROUP, HOUR_IN_SECONDS );
		}
		return $options;
	}

	public function get_item_labels( array $filter, int $post_id, string $post_type ): array {
		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		$value = $field ? $this->clean( get_post_meta( $post_id, $field['name'], true ) ) : '';
		return '' !== $value ? array( $value ) : array();
	}

	public function count_options( array $filter, array $post_ids, string $post_type ): array {
		$counts = array_fill_keys( array_map( 'strval', array_keys( $this->get_options( $filter, $post_type ) ) ), 0 );
		$field  = Acf_Fields::get_field( $post_type, $filter['field'] );
		if ( ! $post_ids || ! $field ) {
			return $counts;
		}
		foreach ( \Flipfield_Filters\Query_Builder::meta_values( $post_ids, $field['name'] ) as $rows ) {
			$value = $this->clean( reset( $rows ) );
			if ( isset( $counts[ $value ] ) ) {
				++$counts[ $value ];
			}
		}
		return $counts;
	}

	public function apply( array $filter, array $values, array &$query_args, string $post_type ): void {
		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		if ( $field ) {
			$query_args['meta_query'][] = array( 'key' => $field['name'], 'value' => $values, 'compare' => 'IN' );
		}
	}

	public function supports_and( array $filter, string $post_type ): bool {
		return false;
	}

	// Values become option keys and URL values, so they go through the same sanitizing as the URL itself.
	private function clean( $value ): string {
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}
}
