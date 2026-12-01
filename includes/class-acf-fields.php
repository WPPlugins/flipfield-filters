<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Custom fields attached to a post type, in ACF's shape: ACF (or Secure Custom Fields) itself, and the other field
 * plugins through adapters (includes/fields/), which describe their fields the same way plus how they store them:
 * 'flipfield_storage' (single, serialized or rows: one meta row per value) and 'flipfield_date' (the stored date
 * format). Filter types read and query values through the helpers below, never the plugins directly.
 */
class Acf_Fields {

	// UI-only field types that never hold data.
	const LAYOUT_TYPES = array( 'tab', 'accordion', 'message', 'divider' );

	public static function acf_active(): bool {
		return function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_get_fields' );
	}

	/** Whether any field plugin Flipfield reads is active. */
	public static function is_active(): bool {
		return self::acf_active() || (bool) apply_filters( 'flipfield_filters_field_plugin_active', false );
	}

	/**
	 * Top-level data fields of every field group shown on this post type, in group order.
	 * Container fields (group, repeater, flexible content) are listed too, so extensions can walk into them.
	 *
	 * @return array<string,array> Field key => field definition, ACF's shape.
	 */
	public static function get_fields( string $post_type ): array {
		if ( '' === $post_type ) {
			return array();
		}
		$fields = array();
		if ( self::acf_active() ) {
			foreach ( acf_get_field_groups( array( 'post_type' => $post_type ) ) as $group ) {
				$group_fields = acf_get_fields( $group['key'] );
				if ( ! is_array( $group_fields ) ) {
					continue;
				}
				foreach ( $group_fields as $field ) {
					if ( empty( $field['key'] ) || in_array( $field['type'] ?? '', self::LAYOUT_TYPES, true ) ) {
						continue;
					}
					$fields[ $field['key'] ] = $field;
				}
			}
		}
		// Adapters add the other plugins' fields; extensions add fields stored like top-level ones (e.g. a group's).
		$fields = apply_filters( 'flipfield_filters_acf_fields', $fields, $post_type );

		// Two plugins' fields side by side: each label says where it comes from, in the admin only.
		$plugins = array_unique( array_map( function ( $field ) {
			return $field['flipfield_plugin'] ?? 'ACF';
		}, $fields ) );
		if ( count( $plugins ) > 1 ) {
			foreach ( $fields as $key => $field ) {
				$fields[ $key ]['flipfield_bare_label'] = $field['label'];
				$fields[ $key ]['label']               .= ' (' . ( $field['flipfield_plugin'] ?? 'ACF' ) . ')';
			}
		}
		return $fields;
	}

	public static function get_field( string $post_type, string $key ): ?array {
		$fields = self::get_fields( $post_type );
		return $fields[ $key ] ?? null;
	}

	/** Whether the field can hold several values (a checkbox list, a multiple select, a cloneable field). */
	public static function is_multi( array $field ): bool {
		if ( isset( $field['flipfield_storage'] ) ) {
			return 'single' !== $field['flipfield_storage'];
		}
		return 'checkbox' === $field['type'] || ( 'select' === $field['type'] && ! empty( $field['multiple'] ) );
	}

	/**
	 * The raw values a post holds in the field, whichever way they are stored.
	 *
	 * @return string[]
	 */
	public static function values( array $field, int $post_id ): array {
		return self::values_from( $field, get_post_meta( $post_id, $field['name'], false ) );
	}

	/** The same from the field's stored rows, as get_post_meta( …, false ) or Query_Builder::meta_values() gives them. */
	public static function values_from( array $field, array $rows ): array {
		$raw = 'rows' === ( $field['flipfield_storage'] ?? '' ) ? $rows : (array) ( $rows ? reset( $rows ) : '' );
		$out = array();
		foreach ( $raw as $value ) {
			if ( is_scalar( $value ) && '' !== (string) $value ) {
				$out[] = (string) $value;
			}
		}
		return $out;
	}

	/** A meta_query clause for "holds this value", one of several or the only one. */
	public static function holds_clause( array $field, string $value ): array {
		if ( ! self::is_multi( $field ) || 'rows' === ( $field['flipfield_storage'] ?? '' ) ) {
			return array( 'key' => $field['name'], 'value' => $value );
		}
		// Serialized: matching the quoted value avoids "a" matching "ab".
		return array( 'key' => $field['name'], 'value' => '"' . $value . '"', 'compare' => 'LIKE' );
	}

	/** The day (Y-m-d) a stored date stands for, or null. */
	public static function day( array $field, string $raw ): ?string {
		if ( '' === $raw ) {
			return null;
		}
		$format = $field['flipfield_date'] ?? '';
		if ( 'U' === $format ) {
			return is_numeric( $raw ) ? wp_date( 'Y-m-d', (int) $raw ) : null;
		}
		if ( '' !== $format && ! in_array( $format, array( 'Y-m-d', 'Y-m-d H:i:s', 'Y-m-d H:i' ), true ) ) {
			$date = \DateTime::createFromFormat( '!' . $format, $raw );
			return $date ? $date->format( 'Y-m-d' ) : null;
		}
		// ACF's Ymd, and the Y-m-d (H:i:s) of ACF date-times and the other plugins.
		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $raw, $m ) ) {
			return $m[1] . '-' . $m[2] . '-' . $m[3];
		}
		return preg_match( '/^\d{4}-\d{2}-\d{2}/', $raw ) ? substr( $raw, 0, 10 ) : null;
	}

	/**
	 * A meta_query clause comparing the stored date to a day (">=" from its start, "<=" to its end).
	 * Null when the stored format can't be compared in the database.
	 */
	public static function day_clause( array $field, string $day, string $compare ): ?array {
		$format = $field['flipfield_date'] ?? '';
		if ( 'U' === $format ) {
			$time  = '>=' === $compare ? '00:00:00' : '23:59:59';
			$stamp = ( new \DateTime( $day . ' ' . $time, wp_timezone() ) )->getTimestamp();
			return array( 'key' => $field['name'], 'value' => $stamp, 'compare' => $compare, 'type' => 'NUMERIC' );
		}
		if ( '' !== $format && ! in_array( $format, array( 'Y-m-d', 'Y-m-d H:i:s', 'Y-m-d H:i' ), true ) ) {
			return null;
		}
		// Ymd and Y-m-d (H:i:s) both cast to a DATE, so a day compares to them directly.
		return array( 'key' => $field['name'], 'value' => $day, 'compare' => $compare, 'type' => 'DATE' );
	}
}
