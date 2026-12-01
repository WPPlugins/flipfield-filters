<?php
namespace Flipfield_Filters\Filters;

use Flipfield_Filters\Acf_Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Yes/no fields (ACF true/false, Meta Box checkbox and switch, Pods yes/no). Values are "1" (on) and "0" (off, which also covers posts saved before the field existed).
 */
class Filter_Acf_Boolean extends Filter_Type {

	public function is_yes_no(): bool {
		return true;
	}

	public function id(): string {
		return 'acf_boolean';
	}

	public function group_label(): string {
		return __( 'Yes/no fields', 'flipfield-filters' );
	}

	public function sources( string $post_type ): array {
		$out = array();
		foreach ( Acf_Fields::get_fields( $post_type ) as $key => $field ) {
			if ( 'true_false' === $field['type'] ) {
				$out[ $key ] = $field['label'];
			}
		}
		return $out;
	}

	public function ui_choices(): array {
		return array(
			'toggle' => __( 'Single toggle', 'flipfield-filters' ),
			'radios' => __( 'Radio buttons', 'flipfield-filters' ),
			'select' => __( 'Dropdown', 'flipfield-filters' ),
		);
	}

	public function get_options( array $filter, string $post_type ): array {
		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		if ( ! $field ) {
			return array();
		}
		// The field's own switch texts when its editors set them.
		$on  = ! empty( $field['ui_on_text'] ) ? wp_strip_all_tags( $field['ui_on_text'] ) : __( 'Yes', 'flipfield-filters' );
		$off = ! empty( $field['ui_off_text'] ) ? wp_strip_all_tags( $field['ui_off_text'] ) : __( 'No', 'flipfield-filters' );
		return array( '1' => $on, '0' => $off );
	}

	public function get_item_labels( array $filter, int $post_id, string $post_type ): array {
		$field   = Acf_Fields::get_field( $post_type, $filter['field'] );
		$options = $this->get_options( $filter, $post_type );
		if ( ! $field || ! $options ) {
			return array();
		}
		return array( $options[ $this->is_on( get_post_meta( $post_id, $field['name'], true ) ) ? '1' : '0' ] );
	}

	// The filter's own label where it's on (e.g. "Featured"), nothing where it's off: a lone "Yes" or "No" says nothing.
	public function get_item_bare_labels( array $filter, int $post_id, string $post_type ): ?array {
		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		if ( ! $field ) {
			return array();
		}
		return $this->is_on( get_post_meta( $post_id, $field['name'], true ) ) ? array( $filter['label'] ) : array();
	}

	public function count_options( array $filter, array $post_ids, string $post_type ): array {
		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		if ( ! $field ) {
			return array();
		}
		$on = 0;
		foreach ( \Flipfield_Filters\Query_Builder::meta_values( $post_ids, $field['name'] ) as $rows ) {
			$on += $this->is_on( reset( $rows ) ) ? 1 : 0;
		}
		return array( '1' => $on, '0' => count( $post_ids ) - $on );
	}

	public function apply( array $filter, array $values, array &$query_args, string $post_type ): void {
		$field = Acf_Fields::get_field( $post_type, $filter['field'] );
		// Both values selected means no constraint at all.
		if ( ! $field || 1 !== count( $values ) ) {
			return;
		}
		if ( '1' === $values[0] ) {
			$query_args['meta_query'][] = array( 'key' => $field['name'], 'value' => '1' );
			return;
		}
		$query_args['meta_query'][] = array(
			'relation' => 'OR',
			array( 'key' => $field['name'], 'value' => '1', 'compare' => '!=' ),
			array( 'key' => $field['name'], 'compare' => 'NOT EXISTS' ),
		);
	}

	public function supports_and( array $filter, string $post_type ): bool {
		return false;
	}

	public function sanitize_values( array $filter, array $raw, string $post_type ): array {
		$values = parent::sanitize_values( $filter, $raw, $post_type );
		// A toggle only ever means "on"; its unchecked state is no filter, not "off".
		return 'toggle' === $filter['ui'] ? array_values( array_intersect( $values, array( '1' ) ) ) : $values;
	}

	private function is_on( $value ): bool {
		return '1' === (string) $value;
	}
}
