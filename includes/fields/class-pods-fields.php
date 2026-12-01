<?php
namespace Flipfield_Filters\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Pods fields of post types (created or extended by Pods), described the way ACF describes its own (Acf_Fields).
 * Only meta storage, Pods' default for post types; table storage and Advanced Content Types are not read.
 */
class Pods_Fields {

	const PREFIX = 'pods-';
	const PLUGIN = 'Pods';

	public static function active(): bool {
		return function_exists( 'pods_api' );
	}

	public function __construct() {
		add_filter( 'flipfield_filters_field_plugin_active', array( $this, 'is_active' ) );
		add_filter( 'flipfield_filters_acf_fields', array( $this, 'add_fields' ), 5, 2 );
	}

	public function is_active( bool $active ): bool {
		return $active || self::active();
	}

	public function add_fields( array $fields, string $post_type ): array {
		if ( ! self::active() ) {
			return $fields;
		}
		$pod = pods_api()->load_pod( array( 'name' => $post_type ), false );
		if ( ! $pod || 'post_type' !== ( $pod['type'] ?? '' ) || 'meta' !== ( $pod['storage'] ?? 'meta' ) ) {
			return $fields;
		}
		foreach ( (array) $pod['fields'] as $name => $field ) {
			$described = self::describe( (string) $name, $field );
			if ( $described ) {
				$fields[ self::PREFIX . $name ] = $described;
			}
		}
		return $fields;
	}

	/** @param array|\ArrayAccess $field A Pods field. */
	private static function describe( string $name, $field ): ?array {
		$multi = 'multi' === ( $field['pick_format_type'] ?? '' ) || 'multi' === ( $field['file_format_type'] ?? '' );
		$base  = array(
			'key'               => self::PREFIX . $name,
			'name'              => $name,
			'label'             => '' !== (string) ( $field['label'] ?? '' ) ? wp_strip_all_tags( (string) $field['label'] ) : $name,
			'multiple'          => $multi,
			// A row per value for several, besides Pods' own ordered copy under "_pods_{name}".
			'flipfield_storage' => $multi ? 'rows' : 'single',
			'flipfield_plugin'  => self::PLUGIN,
		);
		switch ( $field['type'] ?? '' ) {
			case 'pick':
				return self::describe_pick( $base, $field );
			case 'boolean':
				return $base + array(
					'type'        => 'true_false',
					'ui_on_text'  => (string) ( $field['boolean_yes_label'] ?? '' ),
					'ui_off_text' => (string) ( $field['boolean_no_label'] ?? '' ),
				);
			case 'number':
			case 'currency':
				return $base + array( 'type' => 'number' );
			case 'date':
				return $base + array( 'type' => 'date_picker', 'flipfield_date' => 'Y-m-d' );
			case 'datetime':
				return $base + array( 'type' => 'date_time_picker', 'flipfield_date' => 'Y-m-d H:i:s' );
			case 'text':
				return $base + array( 'type' => 'text' );
			case 'website':
				return $base + array( 'type' => 'url' );
			case 'email':
				return $base + array( 'type' => 'email' );
			case 'file':
				return $base + array( 'type' => $multi ? 'gallery' : 'image' );
		}
		return null;
	}

	/** A relationship: to a list of its own (custom-simple), to posts or to users. */
	private static function describe_pick( array $base, $field ): ?array {
		switch ( $field['pick_object'] ?? '' ) {
			case 'custom-simple':
				$choices = array();
				// One "value|Label" (or just "value") per line.
				foreach ( preg_split( '/\r\n|\r|\n/', (string) ( $field['pick_custom'] ?? '' ) ) as $line ) {
					$parts = explode( '|', $line, 2 );
					$value = trim( $parts[0] );
					if ( '' !== $value ) {
						$choices[ $value ] = trim( $parts[1] ?? $value );
					}
				}
				$type = $base['multiple'] ? 'checkbox' : ( 'radio' === ( $field['pick_format_single'] ?? '' ) ? 'radio' : 'select' );
				return $base + array( 'type' => $type, 'choices' => $choices );
			case 'post_type':
				return $base + array( 'type' => 'post_object', 'post_type' => array( (string) ( $field['pick_val'] ?? '' ) ) );
			case 'user':
				return $base + array( 'type' => 'user' );
		}
		return null;
	}
}
