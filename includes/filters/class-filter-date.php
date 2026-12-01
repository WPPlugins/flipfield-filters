<?php
namespace Flipfield_Filters\Filters;

use Flipfield_Filters\Acf_Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Dates between two days: the post's publish date, or date and date-time fields (ACF, Meta Box, Pods). Ends are Y-m-d, as date inputs send.
 */
class Filter_Date extends Filter_Range {

	const POST_DATE   = 'post_date';
	const FIELD_TYPES = array( 'date_picker', 'date_time_picker' );

	public function id(): string {
		return 'date';
	}

	public function group_label(): string {
		return __( 'Dates', 'flipfield-filters' );
	}

	public function sources( string $post_type ): array {
		$out = array( self::POST_DATE => __( 'Publish date', 'flipfield-filters' ) );
		foreach ( Acf_Fields::get_fields( $post_type ) as $key => $field ) {
			if ( in_array( $field['type'], self::FIELD_TYPES, true ) ) {
				$out[ $key ] = $field['label'];
			}
		}
		return $out;
	}

	public function default_url_key( string $field, string $post_type ): string {
		return self::POST_DATE === $field ? 'date' : parent::default_url_key( $field, $post_type );
	}

	public function ui_choices(): array {
		return array( 'range' => __( 'From / to dates', 'flipfield-filters' ) );
	}

	public function is_date_range(): bool {
		return true;
	}

	public function input_data( array $filter, string $post_type ): array {
		$bounds = $this->bounds( $filter, $post_type );
		return $bounds ? array( 'type' => 'date', 'min' => $bounds['min'], 'max' => $bounds['max'] ) : array();
	}

	public function get_item_labels( array $filter, int $post_id, string $post_type ): array {
		$day = $this->day_of( $filter, $post_id, $post_type );
		return null !== $day ? array( date_i18n( get_option( 'date_format' ), strtotime( $day ) ) ) : array();
	}

	protected function normalize_end( string $value ): ?string {
		$date = \DateTime::createFromFormat( '!Y-m-d', $value );
		// The round trip rejects overflowing dates such as 2024-02-31, which DateTime would roll over.
		return $date && $date->format( 'Y-m-d' ) === $value ? $value : null;
	}

	protected function compare_ends( string $a, string $b ): int {
		return strcmp( $a, $b );
	}

	protected function collect_values( array $filter, string $post_type ): array {
		$out = array();
		if ( self::POST_DATE === $filter['field'] ) {
			\Flipfield_Filters\Query_Builder::each_post( $this->published_ids( $post_type ), function ( int $post_id ) use ( $filter, $post_type, &$out ) {
				$day = $this->day_of( $filter, $post_id, $post_type );
				if ( null !== $day ) {
					$out[] = $day;
				}
			} );
			return $out;
		}
		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		if ( ! $field ) {
			return $out;
		}
		foreach ( \Flipfield_Filters\Query_Builder::meta_values( $this->published_ids( $post_type ), $field['name'] ) as $rows ) {
			$day = is_scalar( reset( $rows ) ) ? Acf_Fields::day( $field, (string) reset( $rows ) ) : null;
			$day = null !== $day ? $this->normalize_end( $day ) : null;
			if ( null !== $day ) {
				$out[] = $day;
			}
		}
		return $out;
	}

	protected function apply_range( array $filter, string $min, string $max, array &$query_args, string $post_type ): void {
		if ( self::POST_DATE === $filter['field'] ) {
			$query = array( 'inclusive' => true );
			if ( '' !== $min ) {
				$query['after'] = $this->date_parts( $min );
			}
			if ( '' !== $max ) {
				$query['before'] = $this->date_parts( $max );
			}
			$query_args['date_query'][] = $query;
			return;
		}

		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		if ( ! $field ) {
			return;
		}
		$clauses = array( 'relation' => 'AND' );
		foreach ( array( '>=' => $min, '<=' => $max ) as $compare => $day ) {
			$clause = '' !== $day ? Acf_Fields::day_clause( $field, $day, $compare ) : null;
			if ( $clause ) {
				$clauses[] = $clause;
			}
		}
		if ( count( $clauses ) > 1 ) {
			$query_args['meta_query'][] = $clauses;
		}
	}

	/** The day (Y-m-d) a post holds for this source, or null. */
	private function day_of( array $filter, int $post_id, string $post_type ): ?string {
		if ( self::POST_DATE === $filter['field'] ) {
			$date = get_post_field( 'post_date', $post_id );
			return $date ? substr( $date, 0, 10 ) : null;
		}
		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		$day   = $field ? Acf_Fields::day( $field, (string) get_post_meta( $post_id, $field['name'], true ) ) : null;
		return null !== $day ? $this->normalize_end( $day ) : null;
	}

	/** Array form, so date_query stretches an inclusive "before" to the end of that day. */
	private function date_parts( string $day ): array {
		list( $year, $month, $date ) = array_map( 'intval', explode( '-', $day ) );
		return array( 'year' => $year, 'month' => $month, 'day' => $date );
	}
}
