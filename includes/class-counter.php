<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Per-option result counts for the filters that show them.
 *
 * Counts are disjunctive: a filter's numbers apply every other active filter but not its own selection,
 * so they tell what picking another value would give instead of collapsing to zero. A filter set to "all"
 * keeps its own: another value adds to the picked ones, its number is what picking it too gives.
 */
class Counter {

	const CACHE_GROUP = 'flipfield_filters_counts';

	/**
	 * @return array<string,array<string,int>> Filter id => ( value => count ), for filters that show counts or hide empty values.
	 */
	public static function for_grid( array $grid, array $state ): array {
		$out       = array();
		$id_lists  = array();
		$post_type = $grid['source']['post_type'];
		// Any post, term or meta change bumps these, which retires every cached count at once.
		$version = wp_cache_get_last_changed( 'posts' ) . wp_cache_get_last_changed( 'terms' );

		foreach ( $grid['filters'] as $filter ) {
			$type = Filter_Types::get( $filter['type'] );
			if ( ( empty( $filter['counts'] ) && empty( $filter['hide_empty'] ) ) || ! $type ) {
				continue;
			}
			$others = $state;
			if ( 'and' !== $filter['logic'] || ! $type->supports_and( $filter, $post_type ) ) {
				unset( $others['filters'][ $filter['id'] ] );
			}

			// An extension adds what else decides the items, a setting change being no post or term change (a shop's stock rule).
			$extra   = (string) apply_filters( 'flipfield_filters_counts_cache_key', '', $grid );
			$ids_key = md5( wp_json_encode( array( $grid['source'], $grid['filters'], $others['filters'], $extra, Polylang::language() ) ) );
			$key     = md5( $ids_key . $filter['id'] . $version );
			$counts  = wp_cache_get( $key, self::CACHE_GROUP );
			if ( false === $counts ) {
				if ( ! isset( $id_lists[ $ids_key ] ) ) {
					$id_lists[ $ids_key ] = self::matching_ids( $grid, $others );
				}
				// An extension (e.g. an index) can count faster, or by the other filters' values; null leaves it to the filter type.
				$counts = apply_filters( 'flipfield_filters_count_options', null, $filter, $id_lists[ $ids_key ], $post_type, $grid, $others );
				if ( ! is_array( $counts ) ) {
					$counts = $type->count_options( $filter, $id_lists[ $ids_key ], $post_type );
				}
				wp_cache_set( $key, $counts, self::CACHE_GROUP, HOUR_IN_SECONDS );
			}
			$out[ $filter['id'] ] = $counts;
		}
		return $out;
	}

	/**
	 * @return int[] Every published post matching the state, across all pages.
	 */
	private static function matching_ids( array $grid, array $state ): array {
		$args = array_merge( Query_Builder::build( $grid, $state ), array(
			'fields'                 => 'ids',
			'posts_per_page'         => -1,
			'paged'                  => 1,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'orderby'                => 'ID',
		) );
		// Counting needs no order: a sort's join only slows it down.
		unset( $args[ Sorts::META_VAR ], $args[ Sorts::CLAUSES_VAR ] );
		return array_map( 'intval', ( new \WP_Query( $args ) )->posts );
	}
}
