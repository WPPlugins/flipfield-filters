<?php
namespace Flipfield_Filters\Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Base for "from … to …" filters. The state holds one value, "min..max", where either end may be empty.
 */
abstract class Filter_Range extends Filter_Type {

	const SEPARATOR   = '..';
	const CACHE_GROUP = 'flipfield_filters_ranges';

	/** Validated, canonical form of one end, or null when it isn't a valid value. */
	abstract protected function normalize_end( string $value ): ?string;

	/** Negative, zero or positive, like strcmp(), for two normalized ends. */
	abstract protected function compare_ends( string $a, string $b ): int;

	/**
	 * Every normalized value the source holds across the post type's published posts.
	 *
	 * @return string[]
	 */
	abstract protected function collect_values( array $filter, string $post_type ): array;

	/** Applies the normalized ends ('' for an open end). */
	abstract protected function apply_range( array $filter, string $min, string $max, array &$query_args, string $post_type ): void;

	public function get_options( array $filter, string $post_type ): array {
		return array();
	}

	public function supports_and( array $filter, string $post_type ): bool {
		return false;
	}

	public function parse_raw( $raw ): array {
		// The no-JS form sends key[min] and key[max]; the script and every built URL send "min..max".
		if ( is_array( $raw ) ) {
			$min = isset( $raw['min'] ) && is_scalar( $raw['min'] ) ? (string) $raw['min'] : '';
			$max = isset( $raw['max'] ) && is_scalar( $raw['max'] ) ? (string) $raw['max'] : '';
			$raw = $min . self::SEPARATOR . $max;
		}
		return is_scalar( $raw ) ? array( sanitize_text_field( (string) $raw ) ) : array();
	}

	public function sanitize_values( array $filter, array $raw, string $post_type ): array {
		$ends = explode( self::SEPARATOR, (string) ( $raw[0] ?? '' ) );
		if ( 2 !== count( $ends ) ) {
			return array();
		}
		$min = '' === trim( $ends[0] ) ? '' : $this->normalize_end( trim( $ends[0] ) );
		$max = '' === trim( $ends[1] ) ? '' : $this->normalize_end( trim( $ends[1] ) );
		if ( null === $min || null === $max || ( '' === $min && '' === $max ) ) {
			return array();
		}
		if ( '' !== $min && '' !== $max && $this->compare_ends( $min, $max ) > 0 ) {
			list( $min, $max ) = array( $max, $min );
		}
		return array( $min . self::SEPARATOR . $max );
	}

	public function apply( array $filter, array $values, array &$query_args, string $post_type ): void {
		$ends = explode( self::SEPARATOR, (string) ( $values[0] ?? '' ) );
		if ( 2 === count( $ends ) ) {
			$this->apply_range( $filter, $ends[0], $ends[1], $query_args, $post_type );
		}
	}

	/**
	 * Lowest and highest value held, for the inputs' limits and placeholders. Empty when no post holds one.
	 *
	 * @return array{min?:string,max?:string}
	 */
	protected function bounds( array $filter, string $post_type ): array {
		$key    = md5( wp_json_encode( array( $this->id(), $filter['field'], $post_type, \Flipfield_Filters\Polylang::language() ) ) . wp_cache_get_last_changed( 'posts' ) );
		$bounds = wp_cache_get( $key, self::CACHE_GROUP );
		if ( false === $bounds ) {
			$values = $this->collect_values( $filter, $post_type );
			usort( $values, function ( $a, $b ) {
				return $this->compare_ends( $a, $b );
			} );
			$bounds = $values ? array( 'min' => reset( $values ), 'max' => end( $values ) ) : array();
			wp_cache_set( $key, $bounds, self::CACHE_GROUP, HOUR_IN_SECONDS );
		}
		return $bounds;
	}

	/**
	 * @return int[] Published, password-free posts of the type, the same set a grid can show.
	 */
	protected function published_ids( string $post_type ): array {
		return \Flipfield_Filters\Query_Builder::published_ids( $post_type );
	}

	/** Splits a stored state value back into its two ends, for templates. */
	public static function split( array $selected ): array {
		$ends = explode( self::SEPARATOR, (string) ( $selected[0] ?? '' ) );
		return array( 'min' => $ends[0] ?? '', 'max' => $ends[1] ?? '' );
	}
}
