<?php
namespace Flipfield_Filters\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Meta Box fields, described the way ACF describes its own (Acf_Fields): the same filters, sorts and item images then
 * serve them. Only fields stored in post meta, Meta Box's default; custom tables (an extension of theirs) are not read.
 */
class Meta_Box_Fields {

	const PREFIX = 'mb-';
	const PLUGIN = 'Meta Box';

	// Meta Box type => the ACF type whose filters fit it.
	const TYPES = array(
		'select'          => 'select',
		'select_advanced' => 'select',
		'select_tree'     => 'select',
		'checkbox_list'   => 'checkbox',
		'radio'           => 'radio',
		'button_group'    => 'button_group',
		'image_select'    => 'button_group',
		'checkbox'        => 'true_false',
		'switch'          => 'true_false',
		'number'          => 'number',
		'range'           => 'number',
		'slider'          => 'number',
		'date'            => 'date_picker',
		'datetime'        => 'date_time_picker',
		'text'            => 'text',
		'url'             => 'url',
		'email'           => 'email',
		'post'            => 'post_object',
		'user'            => 'user',
		'single_image'    => 'image',
		'image'           => 'gallery',
		'image_advanced'  => 'gallery',
		'image_upload'    => 'gallery',
	);

	public static function active(): bool {
		return function_exists( 'rwmb_get_object_fields' );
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
		foreach ( rwmb_get_object_fields( $post_type, 'post' ) as $id => $field ) {
			$type = self::TYPES[ $field['type'] ?? '' ] ?? '';
			if ( '' === $type || '' === (string) $id ) {
				continue;
			}
			$fields[ self::PREFIX . $id ] = self::describe( (string) $id, $field, $type );
		}
		return $fields;
	}

	private static function describe( string $id, array $field, string $type ): array {
		$multiple = ! empty( $field['multiple'] );
		$clone    = ! empty( $field['clone'] );
		// One row per value for a multiple field, and for a cloneable one saved "as multiple"; one serialized row otherwise.
		if ( ( $clone && ! empty( $field['clone_as_multiple'] ) ) || ( $multiple && ! $clone ) ) {
			$storage = 'rows';
		} else {
			$storage = $clone ? 'serialized' : 'single';
		}
		$described = array(
			'key'               => self::PREFIX . $id,
			'name'              => $id,
			'label'             => '' !== (string) ( $field['name'] ?? '' ) ? wp_strip_all_tags( (string) $field['name'] ) : $id,
			'type'              => $type,
			'choices'           => is_array( $field['options'] ?? null ) ? $field['options'] : array(),
			'multiple'          => $multiple,
			'prepend'           => (string) ( $field['prepend'] ?? '' ),
			'append'            => (string) ( $field['append'] ?? '' ),
			'post_type'         => (array) ( $field['post_type'] ?? array() ),
			'flipfield_storage' => $storage,
			'flipfield_plugin'  => self::PLUGIN,
		);
		if ( in_array( $type, array( 'date_picker', 'date_time_picker' ), true ) ) {
			$described['flipfield_date'] = ! empty( $field['timestamp'] ) ? 'U' : (string) ( $field['save_format'] ?? '' );
		}
		// A switch's own on/off texts, as for an ACF true/false field.
		if ( 'switch' === ( $field['type'] ?? '' ) ) {
			$described['ui_on_text']  = (string) ( $field['on_label'] ?? '' );
			$described['ui_off_text'] = (string) ( $field['off_label'] ?? '' );
		}
		return $described;
	}
}
