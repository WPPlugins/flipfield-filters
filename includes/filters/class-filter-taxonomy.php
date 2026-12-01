<?php
namespace Flipfield_Filters\Filters;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress taxonomies attached to the grid's post type (categories, tags, custom taxonomies).
 */
class Filter_Taxonomy extends Filter_Type {

	public function id(): string {
		return 'taxonomy';
	}

	public function group_label(): string {
		return __( 'Taxonomies', 'flipfield-filters' );
	}

	public function sources( string $post_type ): array {
		$out = array();
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $name => $taxonomy ) {
			if ( $taxonomy->public && $taxonomy->show_ui ) {
				$out[ $name ] = $taxonomy->labels->name;
			}
		}
		return $out;
	}

	public function get_options( array $filter, string $post_type ): array {
		$taxonomy = $filter['field'];
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}
		$terms = get_terms( array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => true,
			'orderby'    => 'name',
		) );
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		if ( ! is_taxonomy_hierarchical( $taxonomy ) ) {
			return wp_list_pluck( $terms, 'name', 'slug' );
		}
		return wp_list_pluck( $this->hierarchy( $terms ), 'name', 'slug' );
	}

	public function get_option_depths( array $filter, string $post_type ): array {
		if ( ! is_taxonomy_hierarchical( $filter['field'] ) ) {
			return array();
		}
		$terms = get_terms( array( 'taxonomy' => $filter['field'], 'hide_empty' => true, 'orderby' => 'name' ) );
		return is_wp_error( $terms ) ? array() : wp_list_pluck( $this->hierarchy( $terms ), 'depth', 'slug' );
	}

	/**
	 * Depth-first order, so each child term directly follows its parent.
	 *
	 * @param \WP_Term[] $terms
	 * @return array<int,array{slug:string,name:string,depth:int}>
	 */
	private function hierarchy( array $terms ): array {
		$children = array();
		foreach ( $terms as $term ) {
			$children[ (int) $term->parent ][] = $term;
		}
		$out  = array();
		$walk = function ( int $parent, int $depth ) use ( &$walk, &$out, $children ) {
			foreach ( $children[ $parent ] ?? array() as $term ) {
				$out[] = array( 'slug' => $term->slug, 'name' => $term->name, 'depth' => $depth );
				$walk( (int) $term->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );
		return $out;
	}

	public function get_item_labels( array $filter, int $post_id, string $post_type ): array {
		$terms = get_the_terms( $post_id, $filter['field'] );
		return ( $terms && ! is_wp_error( $terms ) ) ? wp_list_pluck( $terms, 'name' ) : array();
	}

	public function count_options( array $filter, array $post_ids, string $post_type ): array {
		$options = $this->get_options( $filter, $post_type );
		$counts  = array_fill_keys( array_map( 'strval', array_keys( $options ) ), 0 );
		if ( ! $post_ids || ! $counts ) {
			return $counts;
		}
		$taxonomy = $filter['field'];
		$slugs    = wp_list_pluck( get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) ), 'slug', 'term_id' );
		$hits     = array();
		// One query per slice for its posts' terms, each tagged with its post (object_id): one object per post and term
		// for tens of thousands of posts at once took too much memory.
		foreach ( array_chunk( $post_ids, \Flipfield_Filters\Query_Builder::ID_CHUNK ) as $slice ) {
			$rows = wp_get_object_terms( $slice, $taxonomy, array( 'fields' => 'all_with_object_id', 'update_term_meta_cache' => false ) );
			if ( is_wp_error( $rows ) ) {
				return $counts;
			}
			foreach ( $rows as $term ) {
				// An item filed under a child term also counts for every ancestor, matching include_children in apply().
				$term_ids = array_merge( array( (int) $term->term_id ), get_ancestors( (int) $term->term_id, $taxonomy, 'taxonomy' ) );
				foreach ( $term_ids as $term_id ) {
					if ( isset( $slugs[ $term_id ] ) ) {
						$hits[ $slugs[ $term_id ] ][ (int) $term->object_id ] = true;
					}
				}
			}
		}
		foreach ( $counts as $slug => $count ) {
			$counts[ $slug ] = isset( $hits[ $slug ] ) ? count( $hits[ $slug ] ) : 0;
		}
		return $counts;
	}

	public function apply( array $filter, array $values, array &$query_args, string $post_type ): void {
		$query_args['tax_query'][] = array(
			'taxonomy'         => $filter['field'],
			'field'            => 'slug',
			'terms'            => $values,
			'operator'         => 'and' === $filter['logic'] ? 'AND' : 'IN',
			// Picking a parent term also shows items filed under its children.
			'include_children' => true,
		);
	}

	public function supports_and( array $filter, string $post_type ): bool {
		return true;
	}
}
