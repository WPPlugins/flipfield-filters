<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Per-placement settings from the shortcode or flipfield_filters_render(), on top of the grid's own settings.
 * They ride along to the REST endpoint signed, so a visitor can't forge them (they can widen the query).
 */
class Overrides {

	const PARAM     = '_ctx';
	const SIG_PARAM = '_sig';

	// Set by the grid, its sorting or the endpoint itself; a placement only narrows or tunes the query.
	const RESERVED_QUERY_ARGS = array( 'post_type', 'post_status', 'has_password', 'perm', 'posts_per_page', 'nopaging', 'paged', 'page', 'offset', 'fields', 'orderby', 'order', 'no_found_rows', 'suppress_filters' );

	/**
	 * Keeps the known keys with valid values only, in a form that survives a JSON round trip unchanged.
	 *
	 * @param array $raw Shortcode attributes (strings) or PHP arguments.
	 */
	public static function normalize( array $grid, array $raw ): array {
		$raw = array_filter( $raw, function ( $value ) {
			return null !== $value && '' !== $value;
		} );
		$out = array();

		if ( isset( $raw['per_page'] ) && absint( $raw['per_page'] ) > 0 ) {
			$out['per_page'] = min( Grids::MAX_PER_PAGE, absint( $raw['per_page'] ) );
		}
		$choices = array(
			'paging'   => Grids::paging_modes(),
			'style'    => Grids::item_templates(),
			'size'     => Grids::item_sizes(),
			'ratio'    => Grids::item_ratios(),
			'position' => Grids::filters_positions(),
			'sidebar'  => Grids::sidebar_widths(),
		);
		foreach ( $choices as $key => $allowed ) {
			// "load-more" reads better in a shortcode than "load_more".
			$value = isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? str_replace( '-', '_', sanitize_key( (string) $raw[ $key ] ) ) : '';
			if ( isset( $allowed[ $value ] ) ) {
				$out[ $key ] = $value;
			}
		}
		foreach ( array( 'dark', 'labels', 'sticky' ) as $key ) {
			$value = isset( $raw[ $key ] ) ? filter_var( $raw[ $key ], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE ) : null;
			if ( null !== $value ) {
				$out[ $key ] = $value;
			}
		}

		if ( isset( $raw['filters'] ) ) {
			$keys           = self::to_list( $raw['filters'] );
			$known          = wp_list_pluck( $grid['filters'], 'url_key' );
			$out['filters'] = array( 'none' ) === $keys ? array() : array_values( array_intersect( $keys, $known ) );
		}

		if ( isset( $raw['terms'] ) ) {
			$terms = self::parse_terms( $raw['terms'], $grid['source']['post_type'] );
			if ( $terms ) {
				$out['terms'] = $terms;
			}
		}
		if ( isset( $raw['exclude'] ) ) {
			$ids = array_values( array_filter( array_map( 'absint', self::to_list( $raw['exclude'] ) ) ) );
			if ( $ids ) {
				$out['exclude'] = $ids; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- a settings key, not a get_posts() argument.
			}
		}
		if ( isset( $raw['include'] ) ) {
			$ids = array_values( array_filter( array_map( 'absint', self::to_list( $raw['include'] ) ) ) );
			// An empty list (e.g. a post with nothing related yet) shows no item, not every item.
			$out['include'] = $ids ? $ids : array( 0 );
		}

		// Two grids on one page each keep their own URL params (e.g. "a-city" and "b-city").
		if ( isset( $raw['prefix'] ) && is_scalar( $raw['prefix'] ) ) {
			$prefix = rtrim( sanitize_key( (string) $raw['prefix'] ), '-_' );
			if ( '' !== $prefix ) {
				$out['prefix'] = $prefix . '-';
			}
		}

		if ( isset( $raw['class'] ) && is_string( $raw['class'] ) ) {
			$classes = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', $raw['class'] ) ) );
			if ( $classes ) {
				$out['class'] = implode( ' ', $classes );
			}
		}

		if ( isset( $raw['query'] ) && is_array( $raw['query'] ) ) {
			$query = json_decode( (string) wp_json_encode( array_diff_key( $raw['query'], array_flip( self::RESERVED_QUERY_ARGS ) ) ), true );
			if ( $query ) {
				$out['query'] = $query;
			}
		}

		return $out;
	}

	/** The grid as this placement shows it. */
	public static function apply( array $grid, array $overrides ): array {
		$map = array(
			'per_page' => array( 'source', 'per_page' ),
			'paging'   => array( 'paging', 'mode' ),
			'style'    => array( 'item', 'template' ),
			'size'     => array( 'item', 'size' ),
			'ratio'    => array( 'item', 'ratio' ),
			'dark'     => array( 'item', 'dark' ),
			'labels'   => array( 'item', 'show_labels' ),
			'position' => array( 'layout', 'filters_position' ),
			'sidebar'  => array( 'layout', 'sidebar_width' ),
			'sticky'   => array( 'layout', 'sticky' ),
		);
		foreach ( $map as $key => $path ) {
			if ( isset( $overrides[ $key ] ) ) {
				$grid[ $path[0] ][ $path[1] ] = $overrides[ $key ];
			}
		}
		if ( isset( $overrides['filters'] ) ) {
			// In the order given, so a placement can also reorder the filters.
			$by_key          = array_column( $grid['filters'], null, 'url_key' );
			$grid['filters'] = array_values( array_intersect_key( array_replace( array_flip( $overrides['filters'] ), $by_key ), array_flip( $overrides['filters'] ) ) );
		}
		if ( isset( $overrides['prefix'] ) ) {
			foreach ( $grid['filters'] as &$filter ) {
				$filter['url_key'] = $overrides['prefix'] . $filter['url_key'];
			}
			unset( $filter );
		}
		$grid['overrides'] = $overrides;
		return $grid;
	}

	/** Query args of a placement's base restriction, added to every query of the grid (results and counts). */
	public static function query_args( array $grid, array $args ): array {
		$overrides = $grid['overrides'] ?? array();
		foreach ( $overrides['terms'] ?? array() as $taxonomy => $slugs ) {
			$args['tax_query'][] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'slug',
				'terms'    => $slugs,
			);
		}
		if ( ! empty( $overrides['exclude'] ) ) {
			$args['post__not_in'] = $overrides['exclude']; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- the developer's own exclusion list.
		}
		foreach ( $overrides['query'] ?? array() as $key => $value ) {
			// Nested as one group, so the visitor's filters still all apply on top.
			if ( in_array( $key, array( 'tax_query', 'meta_query', 'date_query' ), true ) && is_array( $value ) ) {
				$args[ $key ]   = $args[ $key ] ?? array( 'relation' => 'AND' );
				$args[ $key ][] = $value;
			} else {
				$args[ $key ] = $value;
			}
		}
		if ( ! empty( $overrides['include'] ) ) {
			// Narrows a post__in from `query` rather than replacing it.
			$ids              = isset( $args['post__in'] ) ? array_values( array_intersect( (array) $args['post__in'], $overrides['include'] ) ) : $overrides['include'];
			$args['post__in'] = $ids ? $ids : array( 0 );
		}
		return $args;
	}

	/** Query args for the endpoint URL: the placement's settings and their signature. */
	public static function url_args( string $slug, array $grid ): array {
		if ( empty( $grid['overrides'] ) ) {
			return array();
		}
		$payload = (string) wp_json_encode( $grid['overrides'] );
		// add_query_arg() doesn't encode values; the REST request hands the JSON back decoded.
		return array(
			self::PARAM     => rawurlencode( $payload ),
			self::SIG_PARAM => self::signature( $slug, $payload ),
		);
	}

	/**
	 * The placement's settings sent back by the script, or null when the signature doesn't match.
	 */
	public static function from_url_args( string $slug, string $payload, string $signature ): ?array {
		if ( ! hash_equals( self::signature( $slug, $payload ), $signature ) ) {
			return null;
		}
		// Signed by this site, and normalized again by the caller (Overrides::normalize()).
		$decoded = json_decode( $payload, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	private static function signature( string $slug, string $payload ): string {
		return hash_hmac( 'sha256', $slug . '|' . $payload, wp_salt( 'auth' ) );
	}

	private static function to_list( $value ): array {
		$items = is_array( $value ) ? $value : explode( ',', (string) $value );
		return array_values( array_filter( array_map( function ( $item ) {
			return sanitize_title( trim( (string) $item ) );
		}, $items ) ) );
	}

	/**
	 * "category:news,events|genre:rock" or array( 'category' => array( 'news', 'events' ) ); only taxonomies of the
	 * grid's content type.
	 */
	private static function parse_terms( $value, string $post_type ): array {
		if ( ! is_array( $value ) ) {
			$pairs = array();
			foreach ( explode( '|', (string) $value ) as $part ) {
				$bits = explode( ':', $part, 2 );
				if ( 2 === count( $bits ) ) {
					$pairs[ trim( $bits[0] ) ] = $bits[1];
				}
			}
			$value = $pairs;
		}
		$out = array();
		foreach ( $value as $taxonomy => $slugs ) {
			$taxonomy = sanitize_key( (string) $taxonomy );
			$slugs    = self::to_list( $slugs );
			if ( $slugs && is_object_in_taxonomy( $post_type, $taxonomy ) ) {
				$out[ $taxonomy ] = $slugs;
			}
		}
		return $out;
	}
}
