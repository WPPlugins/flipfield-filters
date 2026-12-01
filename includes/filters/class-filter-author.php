<?php
namespace Flipfield_Filters\Filters;

defined( 'ABSPATH' ) || exit;

/**
 * The post's author. Values are user slugs (as in author archive URLs), never user IDs or logins.
 */
class Filter_Author extends Filter_Type {

	const FIELD = 'author';

	public function id(): string {
		return 'author';
	}

	public function group_label(): string {
		return __( 'Author', 'flipfield-filters' );
	}

	public function sources( string $post_type ): array {
		return post_type_supports( $post_type, 'author' ) ? array( self::FIELD => __( 'Author', 'flipfield-filters' ) ) : array();
	}

	public function default_url_key( string $field, string $post_type ): string {
		return 'by';
	}

	// Only people who authored a published post of this type: listing every user would expose accounts.
	public function get_options( array $filter, string $post_type ): array {
		$key = md5( $post_type . wp_cache_get_last_changed( 'posts' ) . wp_cache_get_last_changed( 'users' ) . \Flipfield_Filters\Polylang::language() );
		$out = wp_cache_get( $key, 'flipfield_filters_authors' );
		if ( false === $out ) {
			$out = $this->query_options( $post_type );
			wp_cache_set( $key, $out, 'flipfield_filters_authors', HOUR_IN_SECONDS );
		}
		return $out;
	}

	private function query_options( string $post_type ): array {
		$author_ids = array();
		\Flipfield_Filters\Query_Builder::each_post( \Flipfield_Filters\Query_Builder::published_ids( $post_type ), function ( int $post_id ) use ( &$author_ids ) {
			$author_ids[ (int) get_post_field( 'post_author', $post_id ) ] = true;
		} );
		$author_ids = array_keys( $author_ids );
		if ( ! $author_ids ) {
			return array();
		}
		$out = array();
		foreach ( get_users( array( 'include' => $author_ids, 'orderby' => 'display_name', 'fields' => array( 'user_nicename', 'display_name' ) ) ) as $user ) {
			$out[ $user->user_nicename ] = $user->display_name;
		}
		return $out;
	}

	public function get_item_labels( array $filter, int $post_id, string $post_type ): array {
		$name = get_the_author_meta( 'display_name', (int) get_post_field( 'post_author', $post_id ) );
		return '' !== $name ? array( $name ) : array();
	}

	public function count_options( array $filter, array $post_ids, string $post_type ): array {
		$options = $this->get_options( $filter, $post_type );
		$counts  = array_fill_keys( array_map( 'strval', array_keys( $options ) ), 0 );
		$slugs   = $this->slugs_by_id( array_keys( $options ) );
		\Flipfield_Filters\Query_Builder::each_post( $post_ids, function ( int $post_id ) use ( $slugs, &$counts ) {
			$slug = $slugs[ (int) get_post_field( 'post_author', $post_id ) ] ?? null;
			if ( null !== $slug ) {
				++$counts[ $slug ];
			}
		} );
		return $counts;
	}

	public function apply( array $filter, array $values, array &$query_args, string $post_type ): void {
		$ids = array_keys( $this->slugs_by_id( $values ) );
		// Values are already checked against the options, so an empty list only means those users were deleted since.
		$query_args['author__in'] = $ids ? $ids : array( 0 );
	}

	public function supports_and( array $filter, string $post_type ): bool {
		return false;
	}

	/**
	 * @param string[] $slugs
	 * @return array<int,string> User ID => slug.
	 */
	private function slugs_by_id( array $slugs ): array {
		if ( ! $slugs ) {
			return array();
		}
		$out = array();
		foreach ( get_users( array( 'nicename__in' => array_map( 'strval', $slugs ), 'fields' => array( 'ID', 'user_nicename' ) ) ) as $user ) {
			$out[ (int) $user->ID ] = $user->user_nicename;
		}
		return $out;
	}
}
