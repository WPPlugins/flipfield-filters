<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a grid configuration plus a filter state into WP_Query arguments.
 */
class Query_Builder {

	const META_SLICE = 1000;
	// IN() lists stay well under the database's packet size.
	const ID_CHUNK = 5000;

	/**
	 * Every published, password-free post of the type, the same set a grid can show: what filters read their values,
	 * bounds and options from. Extensions adjust it as they adjust a grid's own query (flipfield_filters_query_args).
	 *
	 * @return int[]
	 */
	public static function published_ids( string $post_type ): array {
		$args = (array) apply_filters( 'flipfield_filters_ids_query_args', array(
			'post_type'        => $post_type,
			'post_status'      => 'publish',
			'has_password'     => false,
			'numberposts'      => -1,
			'fields'           => 'ids',
			'suppress_filters' => false,
		), $post_type );
		return array_map( 'intval', get_posts( $args ) );
	}

	/**
	 * Each post's stored values of one field, as get_post_meta( $post_id, $key, false ) gives them, read for that field
	 * alone: loading every field of tens of thousands of posts took hundreds of MB, and each filter loaded them again.
	 *
	 * @param int[] $post_ids
	 * @return array<int,array> Post ID => values; posts without the field are left out.
	 */
	public static function meta_values( array $post_ids, string $key ): array {
		$out = array();
		// A plugin serving fields from elsewhere (its own table) is only read through get_post_meta().
		if ( has_filter( 'get_post_metadata' ) ) {
			self::each_with_meta( $post_ids, function ( int $post_id ) use ( $key, &$out ) {
				$values = get_post_meta( $post_id, $key, false );
				if ( $values ) {
					$out[ $post_id ] = $values;
				}
			} );
			return $out;
		}
		global $wpdb;
		// Past a few thousand posts, the field's every row read by its key and sorted out here is four times faster
		// than long IN() lists.
		if ( count( $post_ids ) > self::ID_CHUNK ) {
			$keep = array_flip( array_map( 'intval', $post_ids ) );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY meta_id", $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the meta cache would load every field.
			foreach ( (array) $rows as $row ) {
				if ( isset( $keep[ (int) $row->post_id ] ) ) {
					$out[ (int) $row->post_id ][] = maybe_unserialize( $row->meta_value );
				}
			}
			return $out;
		}
		foreach ( array_chunk( array_map( 'intval', $post_ids ), self::ID_CHUNK ) as $chunk ) {
			$in   = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ($in) ORDER BY meta_id", $key, ...$chunk ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in is one %d placeholder per id; the meta cache would load every field.
			foreach ( (array) $rows as $row ) {
				$out[ (int) $row->post_id ][] = maybe_unserialize( $row->meta_value );
			}
		}
		return $out;
	}

	/** Calls $read( $post_id ) for each post with its fields loaded, a slice at a time. Fields cached before stay cached. */
	private static function each_with_meta( array $post_ids, callable $read ): void {
		self::each_primed( $post_ids, 'post_meta', function ( array $slice ) {
			update_meta_cache( 'post', $slice );
		}, $read );
	}

	/** The same for the posts themselves (date, author…). */
	public static function each_post( array $post_ids, callable $read ): void {
		self::each_primed( $post_ids, 'posts', function ( array $slice ) {
			_prime_post_caches( $slice, false, false );
		}, $read );
	}

	private static function each_primed( array $post_ids, string $group, callable $prime, callable $read ): void {
		foreach ( array_chunk( $post_ids, self::META_SLICE ) as $slice ) {
			$fresh = array_keys( array_filter( wp_cache_get_multiple( $slice, $group ), function ( $cached ) {
				return false === $cached;
			} ) );
			$prime( $slice );
			foreach ( $slice as $post_id ) {
				$read( (int) $post_id );
			}
			wp_cache_delete_multiple( $fresh, $group );
		}
	}

	public static function build( array $grid, array $state ): array {
		$source    = $grid['source'];
		$post_type = $source['post_type'];

		$args = array(
			'post_type'           => $post_type,
			'post_status'         => 'publish',
			'has_password'        => false,
			'ignore_sticky_posts' => true,
			'posts_per_page'      => $source['per_page'],
			'paged'               => max( 1, (int) $state['page'] ),
			'tax_query'           => array( 'relation' => 'AND' ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- filtering by taxonomy is the point.
			'meta_query'          => array( 'relation' => 'AND' ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- filtering by custom field is the point.
		);

		foreach ( $grid['filters'] as $filter ) {
			$values = $state['filters'][ $filter['id'] ] ?? array();
			$type   = Filter_Types::get( $filter['type'] );
			if ( $values && $type ) {
				$type->apply( $filter, $values, $args, $post_type );
			}
		}

		$args = Overrides::query_args( $grid, $args );

		Sorts::apply( $grid, (string) ( $state['sort'] ?? '' ), $args );

		// Empty clauses (only the relation key) would still add needless joins.
		foreach ( array( 'tax_query', 'meta_query' ) as $key ) {
			if ( count( $args[ $key ] ) < 2 ) {
				unset( $args[ $key ] );
			}
		}

		return apply_filters( 'flipfield_filters_query_args', $args, $grid, $state );
	}
}
