<?php
namespace Flipfield_Filters\Filters;

use Flipfield_Filters\Acf_Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Number and range fields (ACF, Meta Box, Pods), filtered between a minimum and a maximum.
 */
class Filter_Acf_Number extends Filter_Range {

	const FIELD_TYPES = array( 'number', 'range' );
	// Wide enough for prices and measures; meta values are strings, so the database has to cast them.
	const SQL_TYPE = 'DECIMAL(20,6)';

	public function id(): string {
		return 'acf_number';
	}

	public function group_label(): string {
		return __( 'Number fields', 'flipfield-filters' );
	}

	public function sources( string $post_type ): array {
		$out = array();
		foreach ( Acf_Fields::get_fields( $post_type ) as $key => $field ) {
			if ( in_array( $field['type'], self::FIELD_TYPES, true ) ) {
				$out[ $key ] = $field['label'];
			}
		}
		return $out;
	}

	public function ui_choices(): array {
		return array( 'range' => __( 'Min / max fields', 'flipfield-filters' ) );
	}

	public function is_number_range(): bool {
		return true;
	}

	public function input_data( array $filter, string $post_type ): array {
		$field  = Acf_Fields::get_field( $post_type, $filter['field'] );
		$bounds = $field ? $this->bounds( $filter, $post_type ) : array();
		if ( ! $bounds ) {
			return array();
		}
		return array(
			'type'    => 'number',
			'min'     => $bounds['min'],
			'max'     => $bounds['max'],
			'prepend' => wp_strip_all_tags( (string) ( $field['prepend'] ?? '' ) ),
			'append'  => wp_strip_all_tags( (string) ( $field['append'] ?? '' ) ),
		);
	}

	public function get_item_labels( array $filter, int $post_id, string $post_type ): array {
		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		$raw   = $field ? trim( (string) get_post_meta( $post_id, $field['name'], true ) ) : '';
		$value = $this->normalize_end( $raw );
		// Not a plain number (an event's price "Free", "15–20"): shown as written, without the unit.
		if ( null === $value ) {
			return '' !== $raw ? array( sanitize_text_field( $raw ) ) : array();
		}
		// A field that names its zero (an event's price: "Free") says it rather than "$0".
		if ( '0' === $value && ! empty( $field['flipfield_zero_label'] ) ) {
			return array( (string) $field['flipfield_zero_label'] );
		}
		$decimals = false !== strpos( $value, '.' ) ? strlen( substr( strrchr( $value, '.' ), 1 ) ) : 0;
		$prepend = wp_strip_all_tags( (string) ( $field['prepend'] ?? '' ) );
		// A currency symbol before the number holds on to it ("$389"); a word keeps its space.
		$glue = preg_match( '/^\p{Sc}$/u', $prepend ) ? '' : ' ';
		return array( trim( $prepend . $glue . \Flipfield_Filters\Renderer::number( (float) $value, $decimals ) . ' ' . wp_strip_all_tags( (string) ( $field['append'] ?? '' ) ) ) );
	}

	protected function normalize_end( string $value ): ?string {
		if ( ! preg_match( '/^-?\d+(\.\d+)?$/', $value ) ) {
			return null;
		}
		// One spelling per number ("10.50" and "10.5" are the same filter state and URL).
		$value = rtrim( rtrim( sprintf( '%.6F', (float) $value ), '0' ), '.' );
		return '-0' === $value ? '0' : $value;
	}

	protected function compare_ends( string $a, string $b ): int {
		return (float) $a <=> (float) $b;
	}

	protected function collect_values( array $filter, string $post_type ): array {
		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		if ( ! $field ) {
			return array();
		}
		$out = array();
		foreach ( \Flipfield_Filters\Query_Builder::meta_values( $this->published_ids( $post_type ), $field['name'] ) as $rows ) {
			$value = is_scalar( reset( $rows ) ) ? $this->normalize_end( (string) reset( $rows ) ) : null;
			if ( null !== $value ) {
				$out[] = $value;
			}
		}
		return $out;
	}

	protected function apply_range( array $filter, string $min, string $max, array &$query_args, string $post_type ): void {
		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		if ( ! $field ) {
			return;
		}
		// One clause, so one join: each clause on postmeta is a join of its own, and a few ranges made queries take seconds.
		if ( '' !== $min && '' !== $max ) {
			$clause = array( 'key' => $field['name'], 'value' => array( $min, $max ), 'compare' => 'BETWEEN', 'type' => self::SQL_TYPE );
		} elseif ( '' !== $min ) {
			$clause = array( 'key' => $field['name'], 'value' => $min, 'compare' => '>=', 'type' => self::SQL_TYPE );
		} else {
			$clause = array( 'key' => $field['name'], 'value' => $max, 'compare' => '<=', 'type' => self::SQL_TYPE );
		}
		// An empty value casts to 0, so it only needs ruling out when 0 is in the range.
		if ( '' === $min || (float) $min <= 0 ) {
			$clause = array(
				'relation' => 'AND',
				$clause,
				array( 'key' => $field['name'], 'value' => '', 'compare' => '!=' ),
			);
		}
		$query_args['meta_query'][] = $clause;
	}
}
