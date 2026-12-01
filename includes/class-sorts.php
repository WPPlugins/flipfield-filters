<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Sort orders a grid can offer its visitors. An id reads "{key}-{asc|desc}", e.g. "date-desc" or "budget-asc"
 * (an ACF field name), and is what the sort URL parameter carries.
 */
class Sorts {

	const PARAM = 'sort';
	// Same cast as number filters, so decimals sort as numbers rather than as text.
	const NUMBER_TYPE = 'DECIMAL(20,6)';
	// Query var carrying a sort whose choice key is "clauses" (see apply()).
	const CLAUSES_VAR = 'flipfield_filters_sort_clauses';
	// Query var carrying a sort by a field (see meta_clauses()).
	const META_VAR = 'flipfield_filters_sort_meta';

	/**
	 * @return array<string,array{label:string,key:string,order:string,meta?:string,meta_type?:string,origin?:string}>
	 */
	public static function choices( string $post_type ): array {
		$out = array(
			'date-desc'     => array( 'label' => __( 'Newest first', 'flipfield-filters' ), 'key' => 'date', 'order' => 'DESC' ),
			'date-asc'      => array( 'label' => __( 'Oldest first', 'flipfield-filters' ), 'key' => 'date', 'order' => 'ASC' ),
			'title-asc'     => array( 'label' => __( 'Title, A to Z', 'flipfield-filters' ), 'key' => 'title', 'order' => 'ASC' ),
			'title-desc'    => array( 'label' => __( 'Title, Z to A', 'flipfield-filters' ), 'key' => 'title', 'order' => 'DESC' ),
			'modified-desc' => array( 'label' => __( 'Recently updated', 'flipfield-filters' ), 'key' => 'modified', 'order' => 'DESC' ),
		);

		foreach ( Acf_Fields::get_fields( $post_type ) as $field ) {
			switch ( $field['type'] ) {
				case 'number':
				case 'range':
					/* translators: %s: field label */
					$labels = array( 'asc' => __( '%s, lowest first', 'flipfield-filters' ), 'desc' => __( '%s, highest first', 'flipfield-filters' ) );
					$type   = self::NUMBER_TYPE;
					break;
				case 'date_picker':
				case 'date_time_picker':
					/* translators: %s: field label */
					$labels = array( 'asc' => __( '%s, earliest first', 'flipfield-filters' ), 'desc' => __( '%s, latest first', 'flipfield-filters' ) );
					// Both ACF date formats (Ymd, Y-m-d H:i:s) sort correctly as text.
					$type = 'CHAR';
					break;
				case 'text':
					/* translators: %s: field label */
					$labels = array( 'asc' => __( '%s, A to Z', 'flipfield-filters' ), 'desc' => __( '%s, Z to A', 'flipfield-filters' ) );
					$type   = 'CHAR';
					break;
				default:
					continue 2;
			}
			foreach ( $labels as $dir => $label ) {
				$id = sanitize_title( $field['name'] ) . '-' . $dir;
				// A core sort keeps its id if a field happens to share its name.
				if ( ! isset( $out[ $id ] ) ) {
					$out[ $id ] = array(
						// Visitors see this label: the field's plugin goes apart, for the admin only.
						'label'     => sprintf( $label, $field['flipfield_bare_label'] ?? $field['label'] ),
						'origin'    => isset( $field['flipfield_bare_label'] ) ? ( $field['flipfield_plugin'] ?? 'ACF' ) : '',
						'key'       => 'meta',
						'order'     => strtoupper( $dir ),
						'meta'      => $field['name'],
						'meta_type' => $type,
					);
				}
			}
		}
		return apply_filters( 'flipfield_filters_sort_choices', $out, $post_type );
	}

	/**
	 * Orders a grid can start in: every visitor sort, and a few that only make sense as a starting point.
	 *
	 * @return array<string,array{label:string,key:string,order:string,meta?:string,meta_type?:string,origin?:string}>
	 */
	public static function default_choices( string $post_type ): array {
		$out = array();
		// Only post types with the "Order" field (page attributes) can set it; elsewhere every item is 0.
		if ( post_type_supports( $post_type, 'page-attributes' ) ) {
			$out['menu_order-asc'] = array( 'label' => __( 'Manual order', 'flipfield-filters' ), 'key' => 'menu_order', 'order' => 'ASC' );
		}
		foreach ( self::choices( $post_type ) as $id => $choice ) {
			$out[ $id ] = $choice;
			if ( 'modified-desc' === $id ) {
				$out['modified-asc'] = array( 'label' => __( 'Least recently updated', 'flipfield-filters' ), 'key' => 'modified', 'order' => 'ASC' );
			}
		}
		return $out;
	}

	/** The grid's own default order, as a sort id; grids saved before it was one read it from their order fields. */
	public static function default_id( array $grid ): string {
		if ( '' !== ( $grid['source']['sort'] ?? '' ) ) {
			return $grid['source']['sort'];
		}
		return $grid['source']['orderby'] . '-' . strtolower( $grid['source']['order'] );
	}

	/**
	 * The sort dropdown's entries: value '' is the default order, then each offered sort.
	 *
	 * @return array<string,string> Value => label. Empty when the grid offers no sort.
	 */
	public static function options( array $grid ): array {
		$offered = $grid['sorts'] ?? array();
		if ( ! $offered ) {
			return array();
		}
		$choices = self::choices( $grid['source']['post_type'] );
		$default = self::default_id( $grid );
		$out     = array( '' => isset( $choices[ $default ] ) ? $choices[ $default ]['label'] : __( 'Default order', 'flipfield-filters' ) );
		foreach ( $offered as $id ) {
			if ( isset( $choices[ $id ] ) && $id !== $default ) {
				$out[ $id ] = $choices[ $id ]['label'];
			}
		}
		// The default alone (always sent with the offered ones) is no choice: no menu.
		return count( $out ) > 1 ? $out : array();
	}

	/** Sets WP_Query ordering for a validated sort id, or the grid's default order for ''. */
	public static function apply( array $grid, string $sort, array &$args ): void {
		$post_type = $grid['source']['post_type'];
		// No sort picked (or an unknown one): the grid's default, which may be one only a default can be (manual order).
		$id     = '' !== $sort && isset( self::choices( $post_type )[ $sort ] ) ? $sort : self::default_id( $grid );
		$choice = self::default_choices( $post_type )[ $id ] ?? null;

		if ( $choice && 'clauses' === $choice['key'] ) {
			// An integration writes its own ORDER BY from this query var (posts_clauses); ID stands in until then.
			$args[ self::CLAUSES_VAR ] = $id;
			$args['orderby']           = 'ID';
			return;
		}

		if ( ! $choice || 'meta' !== $choice['key'] ) {
			$key   = $choice ? $choice['key'] : $grid['source']['orderby'];
			$order = $choice ? $choice['order'] : $grid['source']['order'];
			// ID breaks ties (same date, same title), so an item never shows on two pages.
			$args['orderby'] = array( $key => $order, 'ID' => $order );
			return;
		}

		// Written by meta_clauses(); ID stands in until then.
		$args[ self::META_VAR ] = array( 'key' => $choice['meta'], 'type' => $choice['meta_type'], 'order' => $choice['order'] );
		$args['orderby']        = 'ID';
	}

	public static function register(): void {
		add_filter( 'posts_clauses', array( self::class, 'meta_clauses' ), 10, 2 );
	}

	/**
	 * Orders by a field with one join on that field's rows. A meta_query clause (EXISTS or NOT EXISTS, so items without
	 * a value stay) joined every field of every item and grouped them: seconds with 20,000 items. Items without a value
	 * come last either way.
	 */
	public static function meta_clauses( array $clauses, \WP_Query $query ): array {
		$sort = $query->get( self::META_VAR );
		if ( ! is_array( $sort ) || empty( $sort['key'] ) ) {
			return $clauses;
		}
		global $wpdb;
		$order = 'DESC' === ( $sort['order'] ?? '' ) ? 'DESC' : 'ASC';
		$type  = self::NUMBER_TYPE === ( $sort['type'] ?? '' ) ? self::NUMBER_TYPE : 'CHAR';

		$clauses['join']   .= $wpdb->prepare( " LEFT JOIN {$wpdb->postmeta} AS ff_sort ON ( ff_sort.post_id = {$wpdb->posts}.ID AND ff_sort.meta_key = %s )", $sort['key'] );
		$clauses['orderby'] = "( ff_sort.meta_value IS NULL OR ff_sort.meta_value = '' ) ASC, CAST( ff_sort.meta_value AS {$type} ) {$order}, {$wpdb->posts}.ID {$order}";
		// A field stored twice on one item would list it twice.
		if ( '' === trim( $clauses['groupby'] ) ) {
			$clauses['groupby'] = "{$wpdb->posts}.ID";
		}
		return $clauses;
	}

	/** Keeps only sort ids the post type offers. */
	public static function sanitize( $ids, string $post_type ): array {
		$choices = self::choices( $post_type );
		$ids     = is_array( $ids ) ? array_map( 'sanitize_key', $ids ) : array();
		return array_values( array_intersect( array_keys( $choices ), $ids ) );
	}
}
