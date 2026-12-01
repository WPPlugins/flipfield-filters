<?php
namespace Flipfield_Filters\Filters;

use Flipfield_Filters\Acf_Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Keyword search in titles, excerpts and content, through WordPress' own search; as a second source, in the fields and
 * terms too (a city, a client, a country picked from a list, a category), each word found in one place or another.
 */
class Filter_Search extends Filter_Type {

	const FIELD      = 'keywords';
	const FIELDS_TOO = 'keywords_fields';
	// Query var carrying the content type whose fields and terms a search also looks in (see search_fields()).
	const QUERY_VAR  = 'flipfield_filters_search_meta';
	// Field types holding text worth searching.
	const TEXT_TYPES = array( 'text', 'textarea', 'wysiwyg', 'email', 'url' );
	const MAX_LENGTH = 100;
	// Straight, curly (closing and opening) and modifier apostrophes.
	const APOSTROPHES = array( "'", '’', '‘', 'ʼ' );

	private static function straight( string $text ): string {
		return str_replace( self::APOSTROPHES, "'", $text );
	}

	public function id(): string {
		return 'search';
	}

	public function group_label(): string {
		return __( 'Search', 'flipfield-filters' );
	}

	public function sources( string $post_type ): array {
		$out = array( self::FIELD => __( 'Keyword search', 'flipfield-filters' ) );
		if ( self::meta_keys( $post_type ) || self::choice_fields( $post_type ) || self::taxonomies( $post_type ) ) {
			$out[ self::FIELDS_TOO ] = __( 'Keyword search, fields and terms too', 'flipfield-filters' );
		}
		return $out;
	}

	// Visitors see "Keyword search" either way: where it looks is the admin's business.
	public function default_label( string $field, string $source_label, string $post_type ): string {
		return __( 'Keyword search', 'flipfield-filters' );
	}

	/** @return string[] The text fields' meta keys. */
	private static function meta_keys( string $post_type ): array {
		$keys = array();
		foreach ( Acf_Fields::get_fields( $post_type ) as $field ) {
			if ( in_array( $field['type'], self::TEXT_TYPES, true ) && '' !== (string) ( $field['name'] ?? '' ) ) {
				$keys[] = (string) $field['name'];
			}
		}
		return array_values( array_unique( $keys ) );
	}

	/** @return array<string,array> Meta key => choices (value => label) of the fields picked from a list. */
	private static function choice_fields( string $post_type ): array {
		$out = array();
		foreach ( Acf_Fields::get_fields( $post_type ) as $field ) {
			if ( in_array( $field['type'], Filter_Acf_Choice::FIELD_TYPES, true ) && '' !== (string) ( $field['name'] ?? '' ) && ! empty( $field['choices'] ) ) {
				$out[ (string) $field['name'] ] = (array) $field['choices'];
			}
		}
		return $out;
	}

	/** @return string[] The content type's public taxonomies. */
	private static function taxonomies( string $post_type ): array {
		return array_keys( array_filter( get_object_taxonomies( $post_type, 'objects' ), function ( $taxonomy ) {
			return $taxonomy->public && 'post_format' !== $taxonomy->name;
		} ) );
	}

	public function ui_choices(): array {
		return array( 'search' => __( 'Search field', 'flipfield-filters' ) );
	}

	public function default_url_key( string $field, string $post_type ): string {
		return 'q';
	}

	public function input_data( array $filter, string $post_type ): array {
		return array( 'type' => 'search', 'maxlength' => self::MAX_LENGTH );
	}

	public function get_options( array $filter, string $post_type ): array {
		return array();
	}

	public function has_item_values(): bool {
		return false;
	}

	public function get_item_labels( array $filter, int $post_id, string $post_type ): array {
		return array();
	}

	// Commas are part of the text here, not value separators.
	public function parse_raw( $raw ): array {
		return is_scalar( $raw ) ? array( sanitize_text_field( (string) $raw ) ) : array();
	}

	public function sanitize_values( array $filter, array $raw, string $post_type ): array {
		$text = trim( mb_substr( (string) ( $raw[0] ?? '' ), 0, self::MAX_LENGTH ) );
		return '' !== $text ? array( $text ) : array();
	}

	public function apply( array $filter, array $values, array &$query_args, string $post_type ): void {
		$query_args['s'] = $values[0];
		if ( self::FIELDS_TOO === $filter['field'] ) {
			$query_args[ self::QUERY_VAR ] = $post_type;
			if ( ! has_filter( 'posts_search', array( self::class, 'search_fields' ) ) ) {
				add_filter( 'posts_search', array( self::class, 'search_fields' ), 10, 2 );
			}
		}
	}

	/**
	 * WordPress' search clause, rewritten for a query that also looks in fields and terms: each word in the title, the
	 * excerpt, the content, a text field, a choice's label or a term's name. Searches with excluded words ("-word") keep
	 * WordPress' own clause.
	 */
	public static function search_fields( string $search, \WP_Query $query ): string {
		global $wpdb;
		$post_type = (string) $query->get( self::QUERY_VAR );
		$terms     = (array) $query->get( 'search_terms' );
		if ( '' === $post_type || ! $terms || '' === $search ) {
			return $search;
		}
		$keys       = self::meta_keys( $post_type );
		$choices    = self::choice_fields( $post_type );
		$taxonomies = self::taxonomies( $post_type );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter: "-word" excludes as in a core search.
		$exclude = (string) apply_filters( 'wp_query_search_exclusion_prefix', '-' );
		$clauses = array();
		foreach ( $terms as $term ) {
			if ( '' !== $exclude && 0 === strpos( (string) $term, $exclude ) ) {
				return $search;
			}
			// Typed ' or ’ (phones and Macs type the curly one), stored either way: any apostrophe matches any other.
			$like = '%' . str_replace( self::APOSTROPHES, '_', $wpdb->esc_like( (string) $term ) ) . '%';
			$or   = array( $wpdb->prepare( "{$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_excerpt LIKE %s OR {$wpdb->posts}.post_content LIKE %s", $like, $like, $like ) );
			if ( $keys ) {
				$in   = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
				$or[] = $wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in holds one %s per key.
					"EXISTS (SELECT 1 FROM {$wpdb->postmeta} flipfield_search WHERE flipfield_search.post_id = {$wpdb->posts}.ID AND flipfield_search.meta_key IN ($in) AND flipfield_search.meta_value LIKE %s)",
					array_merge( $keys, array( $like ) )
				);
			}
			// A choice is stored by its value, while visitors read (and type) its label.
			foreach ( $choices as $key => $list ) {
				foreach ( $list as $value => $label ) {
					if ( false === mb_stripos( self::straight( (string) $label ), self::straight( (string) $term ) ) && false === mb_stripos( self::straight( (string) $value ), self::straight( (string) $term ) ) ) {
						continue;
					}
					// One value per row, or several serialized: matching the quoted value avoids "a" matching "ab".
					$or[] = $wpdb->prepare(
						"EXISTS (SELECT 1 FROM {$wpdb->postmeta} flipfield_search WHERE flipfield_search.post_id = {$wpdb->posts}.ID AND flipfield_search.meta_key = %s AND (flipfield_search.meta_value = %s OR flipfield_search.meta_value LIKE %s))",
						$key,
						(string) $value,
						'%"' . $wpdb->esc_like( (string) $value ) . '"%'
					);
				}
			}
			if ( $taxonomies ) {
				$found = array();
				// name__like escapes its wildcards: each apostrophe spelling is asked for in turn.
				foreach ( array_unique( array( (string) $term, str_replace( self::APOSTROPHES, "'", (string) $term ), str_replace( self::APOSTROPHES, '’', (string) $term ) ) ) as $spelling ) {
					$ids = get_terms( array(
						'taxonomy'   => $taxonomies,
						'name__like' => $spelling,
						'hide_empty' => true,
						'fields'     => 'tt_ids',
					) );
					if ( is_array( $ids ) ) {
						$found = array_merge( $found, $ids );
					}
				}
				$found = array_unique( $found );
				if ( is_array( $found ) && $found ) {
					$or[] = "{$wpdb->posts}.ID IN (SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN (" . implode( ', ', array_map( 'absint', $found ) ) . '))';
				}
			}
			$clauses[] = '(' . implode( ' OR ', $or ) . ')';
		}
		$out = ' AND (' . implode( ' AND ', $clauses ) . ')';
		// As WordPress' own: protected posts' content stays out of a visitor's search.
		if ( ! is_user_logged_in() ) {
			$out .= " AND ({$wpdb->posts}.post_password = '')";
		}
		return $out;
	}

	public function supports_and( array $filter, string $post_type ): bool {
		return false;
	}
}
