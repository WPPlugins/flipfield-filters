<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Connected loop: a theme's own WP_Query (or the main query) filtered by a grid's filters, with the theme's own markup.
 * The query opts in with the "flipfield_filters" query var; the script then swaps the loop's items from the page itself.
 */
class Loop {

	const QUERY_VAR = 'flipfield_filters';

	public function __construct() {
		// Late, so a theme setting the query var on the main query in its own pre_get_posts runs first.
		add_action( 'pre_get_posts', array( $this, 'filter_query' ), 100 );
	}

	public function filter_query( \WP_Query $query ): void {
		$grid = self::grid( $query->get( self::QUERY_VAR ) );
		if ( ! $grid ) {
			return;
		}
		foreach ( self::query_args( $grid, Url_State::from_request( $grid ), $query->query_vars ) as $key => $value ) {
			$query->set( $key, $value );
		}
	}

	/**
	 * The grid a loop is connected to: its slug, or array( 'grid' => slug, ...placement settings ).
	 */
	public static function grid( $setting ): ?array {
		$args = is_array( $setting ) ? $setting : array( 'grid' => $setting );
		$slug = is_scalar( $args['grid'] ?? null ) ? sanitize_key( (string) $args['grid'] ) : '';
		$grid = '' !== $slug ? Grids::get( $slug ) : null;
		if ( ! $grid || '' === $grid['source']['post_type'] ) {
			return null;
		}
		unset( $args['grid'] );
		return $args ? Overrides::apply( $grid, Overrides::normalize( $grid, $args ) ) : $grid;
	}

	/**
	 * The loop's own query args with the visitor's filters, sort and page added. The loop keeps its content type,
	 * restrictions and page size.
	 */
	public static function query_args( array $grid, array $state, array $args ): array {
		// The loop's own clauses become one group, so a relation OR of theirs can't loosen the filters.
		foreach ( array( 'tax_query', 'meta_query', 'date_query' ) as $key ) {
			$args[ $key ] = ! empty( $args[ $key ] ) && is_array( $args[ $key ] ) ? array( 'relation' => 'AND', $args[ $key ] ) : array( 'relation' => 'AND' );
		}
		foreach ( $grid['filters'] as $filter ) {
			$values = $state['filters'][ $filter['id'] ] ?? array();
			$type   = Filter_Types::get( $filter['type'] );
			if ( $values && $type ) {
				$type->apply( $filter, $values, $args, $grid['source']['post_type'] );
			}
		}
		// The loop's own order stays unless the visitor picked one.
		if ( '' !== $state['sort'] ) {
			Sorts::apply( $grid, $state['sort'], $args );
		}
		if ( $state['page'] > 1 ) {
			$args['paged'] = $state['page'];
		}
		foreach ( array( 'tax_query', 'meta_query', 'date_query' ) as $key ) {
			if ( count( $args[ $key ] ) < 2 ) {
				unset( $args[ $key ] );
			}
		}
		return apply_filters( 'flipfield_filters_loop_query_args', $args, $grid, $state );
	}

	/**
	 * Attributes for the element wrapping the loop's items. Each item must be a direct child with data-id="{post ID}".
	 */
	public static function attributes( $setting ): string {
		$grid = self::grid( $setting );
		if ( ! $grid ) {
			return '';
		}
		Frontend::enqueue_assets();
		$slug = sanitize_key( (string) ( is_array( $setting ) ? $setting['grid'] : $setting ) );
		return sprintf(
			'data-flipfield-filters-loop="%s" data-motion="%s" data-page-param="%s"',
			esc_attr( $slug ),
			esc_attr( (string) wp_json_encode( $grid['motion'] ) ),
			esc_attr( Url_State::page_param( $grid ) )
		);
	}
}
