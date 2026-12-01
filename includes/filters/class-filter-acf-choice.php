<?php
namespace Flipfield_Filters\Filters;

use Flipfield_Filters\Acf_Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Choice fields (ACF, Meta Box, Pods): select, checkbox, radio, button group. Options and labels come from the field's
 * own choices.
 */
class Filter_Acf_Choice extends Filter_Type {

	const FIELD_TYPES = array( 'select', 'checkbox', 'radio', 'button_group' );

	public function id(): string {
		return 'acf_choice';
	}

	public function group_label(): string {
		return __( 'Choice fields', 'flipfield-filters' );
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

	public function get_options( array $filter, string $post_type ): array {
		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		if ( ! $field || empty( $field['choices'] ) || ! is_array( $field['choices'] ) ) {
			return array();
		}
		$out = array();
		foreach ( $field['choices'] as $value => $label ) {
			$out[ (string) $value ] = wp_strip_all_tags( (string) $label );
		}
		return $out;
	}

	public function get_item_labels( array $filter, int $post_id, string $post_type ): array {
		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		if ( ! $field ) {
			return array();
		}
		// Raw stored values, mapped through the field's own choices rather than ACF's return format.
		$options = $this->get_options( $filter, $post_type );
		$labels  = array();
		foreach ( Acf_Fields::values( $field, $post_id ) as $value ) {
			$labels[] = $options[ $value ] ?? $value;
		}
		return $labels;
	}

	public function count_options( array $filter, array $post_ids, string $post_type ): array {
		$options = $this->get_options( $filter, $post_type );
		$counts  = array_fill_keys( array_map( 'strval', array_keys( $options ) ), 0 );
		$field   = Acf_Fields::get_field( $post_type, $filter['field'] );
		if ( ! $post_ids || ! $counts || ! $field ) {
			return $counts;
		}
		$hits = array();
		foreach ( \Flipfield_Filters\Query_Builder::meta_values( $post_ids, $field['name'] ) as $post_id => $rows ) {
			foreach ( Acf_Fields::values_from( $field, $rows ) as $value ) {
				$hits[ $value ][ $post_id ] = true;
			}
		}
		foreach ( $counts as $value => $count ) {
			$counts[ $value ] = isset( $hits[ $value ] ) ? count( $hits[ $value ] ) : 0;
		}
		return $counts;
	}

	public function apply( array $filter, array $values, array &$query_args, string $post_type ): void {
		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		if ( ! $field ) {
			return;
		}
		if ( ! Acf_Fields::is_multi( $field ) ) {
			$query_args['meta_query'][] = array(
				'key'     => $field['name'],
				'value'   => $values,
				'compare' => 'IN',
			);
			return;
		}

		// One clause per value, however the plugin stores several (serialized, or a row each).
		$clauses = array( 'relation' => 'and' === $filter['logic'] ? 'AND' : 'OR' );
		foreach ( $values as $value ) {
			$clauses[] = Acf_Fields::holds_clause( $field, (string) $value );
		}
		$query_args['meta_query'][] = $clauses;
	}

	public function supports_and( array $filter, string $post_type ): bool {
		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		return $field && Acf_Fields::is_multi( $field );
	}
}
