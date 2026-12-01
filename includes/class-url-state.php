<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Reads a grid's filter state from the URL and builds URLs back from a state.
 *
 * A state is array( 'filters' => array( filter id => string[] values ), 'sort' => sort id or '', 'page' => int ).
 */
class Url_State {

	const PAGE_PARAM = 'pg';

	/** @var string|null Page URI to build links on, when the request itself isn't that page (REST). */
	private static $base_uri = null;

	public static function set_base_uri( string $uri ): void {
		self::$base_uri = $uri;
	}

	public static function from_request( array $grid ): array {
		$state     = array( 'filters' => array(), 'sort' => '', 'page' => 1 );
		$post_type = $grid['source']['post_type'];

		foreach ( $grid['filters'] as $filter ) {
			$type = Filter_Types::get( $filter['type'] );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public, read-only filtering of published content.
			if ( ! $type || ! isset( $_GET[ $filter['url_key'] ] ) ) {
				continue;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same as above; sanitize_values() then validates against the filter itself.
			$raw    = $type->parse_raw( map_deep( wp_unslash( $_GET[ $filter['url_key'] ] ), 'sanitize_text_field' ) );
			$values = $type->sanitize_values( $filter, $raw, $post_type );
			if ( $values ) {
				$state['filters'][ $filter['id'] ] = $values;
			}
		}

		$sort_param = self::sort_param( $grid );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same as above.
		$sort = isset( $_GET[ $sort_param ] ) && is_string( $_GET[ $sort_param ] ) ? sanitize_key( wp_unslash( $_GET[ $sort_param ] ) ) : '';
		// Only the sorts this grid offers: the URL must not reach orderings the admin didn't choose.
		$state['sort'] = in_array( $sort, $grid['sorts'] ?? array(), true ) ? $sort : '';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same as above.
		$state['page'] = isset( $_GET[ self::page_param( $grid ) ] ) ? max( 1, absint( $_GET[ self::page_param( $grid ) ] ) ) : 1;
		return $state;
	}

	/** Query args every grid URL carries, comma-joined so links stay short and readable. */
	public static function to_query_args( array $grid, array $state ): array {
		$args = array();
		foreach ( $grid['filters'] as $filter ) {
			if ( ! empty( $state['filters'][ $filter['id'] ] ) ) {
				$args[ $filter['url_key'] ] = implode( ',', $state['filters'][ $filter['id'] ] );
			}
		}
		if ( ! empty( $state['sort'] ) ) {
			$args[ self::sort_param( $grid ) ] = $state['sort'];
		}
		if ( $state['page'] > 1 ) {
			$args[ self::page_param( $grid ) ] = $state['page'];
		}
		return $args;
	}

	/** Every query arg name this grid owns. */
	public static function owned_keys( array $grid ): array {
		// "paged" too: a filter change starts over from the first page, whatever paginated the page before.
		return array_merge( wp_list_pluck( $grid['filters'], 'url_key' ), array( self::sort_param( $grid ), self::page_param( $grid ), 'paged' ) );
	}

	/** Sort and page params, prefixed when a placement sets a prefix (two grids on one page). */
	public static function sort_param( array $grid ): string {
		return ( $grid['overrides']['prefix'] ?? '' ) . Sorts::PARAM;
	}

	public static function page_param( array $grid ): string {
		return ( $grid['overrides']['prefix'] ?? '' ) . self::PAGE_PARAM;
	}

	/** The current page URL without any of this grid's own query args. */
	public static function base_url( array $grid ): string {
		// Kept root-relative: prefixing home_url() would double the path on subdirectory installs.
		$uri = self::$base_uri ?? ( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/' );
		// Paginated permalinks (/page/2/) too, same as "paged" in owned_keys().
		return remove_query_arg( self::owned_keys( $grid ), (string) preg_replace( '#/page/\d+/?(?=\?|$)#', '/', $uri ) );
	}

	public static function url_for( array $grid, array $state ): string {
		$args = array_map( function ( $value ) {
			// Commas stay literal: they separate values and read better than %2C.
			return str_replace( '%2C', ',', rawurlencode( (string) $value ) );
		}, self::to_query_args( $grid, $state ) );
		return add_query_arg( $args, self::base_url( $grid ) );
	}
}
