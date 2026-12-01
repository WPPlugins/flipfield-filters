<?php
namespace Flipfield_Filters;

use Flipfield_Filters\Filters\Filter_Type;

defined( 'ABSPATH' ) || exit;

/**
 * Registry of filter types, and validation of the filter definitions a grid stores.
 */
class Filter_Types {

	/** @var Filter_Type[]|null */
	private static $types = null;

	/**
	 * @return Filter_Type[] Keyed by type id.
	 */
	public static function all(): array {
		if ( null === self::$types ) {
			$types = apply_filters( 'flipfield_filters_filter_types', array(
				new Filters\Filter_Taxonomy(),
				new Filters\Filter_Acf_Choice(),
				new Filters\Filter_Acf_Boolean(),
				new Filters\Filter_Acf_Number(),
				new Filters\Filter_Date(),
				new Filters\Filter_Acf_Text(),
				new Filters\Filter_Author(),
				new Filters\Filter_Search(),
			) );
			self::$types = array();
			foreach ( $types as $type ) {
				if ( $type instanceof Filter_Type ) {
					self::$types[ $type->id() ] = $type;
				}
			}
		}
		return self::$types;
	}

	public static function get( string $id ): ?Filter_Type {
		return self::all()[ $id ] ?? null;
	}

	/** Whether items list this filter's values by default: an extension can leave out what its cards show already. */
	public static function shows_on_item( array $filter, string $post_type ): bool {
		$type = self::get( $filter['type'] );
		return $type && $type->has_item_values() && (bool) apply_filters( 'flipfield_filters_shows_on_item', true, $filter, $post_type );
	}

	/**
	 * Every filterable source for a post type, grouped by filter type, for the admin picker.
	 *
	 * @return array<string,array{label:string,sources:array<string,string>}>
	 */
	public static function sources_for( string $post_type ): array {
		$out = array();
		foreach ( self::all() as $id => $type ) {
			$sources = $type->sources( $post_type );
			if ( $sources ) {
				$out[ $id ] = array( 'label' => $type->group_label(), 'sources' => $sources );
			}
		}
		return $out;
	}

	/** Whether the filter's type and source are there now: turning off a plugin or an extension takes them away. */
	public static function is_available( array $filter, string $post_type ): bool {
		static $sources = array();
		$sources[ $post_type ] = $sources[ $post_type ] ?? self::sources_for( $post_type );
		return isset( $sources[ $post_type ][ $filter['type'] ?? '' ]['sources'][ $filter['field'] ?? '' ] );
	}

	/**
	 * Validates every row against the registry and the post type's real sources; invalid rows are dropped, except a
	 * stored one (type and field) whose type or source is away for now: kept as it is, so it comes back with them.
	 *
	 * @param array $stored The grid's filters as last saved: a filter deleted in this save keeps its id from a new one
	 *                      (what pointed at it, e.g. item content, would show the new one), and a display whose plugin is
	 *                      off for now (a slider) stays.
	 */
	public static function sanitize_filters( array $raw, string $post_type, array $stored = array() ): array {
		$sources  = self::sources_for( $post_type );
		$reserved = self::reserved_url_keys();
		$clean    = array();
		$used_ids = array();
		$used_url = array();
		$used_src = array();
		// Every id already given, wherever its row now sits: a new filter moved above the others mustn't take one, which
		// would shift theirs, and with them what points at them (item content, hidden values, URL keys left to "auto").
		$claimed = array_values( array_filter( array_map( 'sanitize_key', array_column( $stored, 'id' ) ) ) );
		$was     = array_column( $stored, 'ui', 'id' );
		foreach ( $raw as $row ) {
			if ( is_array( $row ) && '' !== sanitize_key( $row['id'] ?? '' ) ) {
				$claimed[] = sanitize_key( $row['id'] );
			}
		}

		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( ! isset( $row['source'] ) && isset( $row['type'], $row['field'] ) ) {
				if ( ! self::is_available( $row, $post_type ) ) {
					$kept = self::sanitize_away( $row, $used_ids, $used_url );
					if ( $kept ) {
						$used_ids[] = $kept['id'];
						$used_url[] = $kept['url_key'];
						$clean[]    = $kept;
					}
					continue;
				}
				$row['source'] = $row['type'] . ':' . $row['field'];
			}
			// The admin picker submits "type:field" as one value.
			$source = explode( ':', (string) ( $row['source'] ?? '' ), 2 );
			$type   = self::get( sanitize_key( $source[0] ) );
			$field  = isset( $source[1] ) ? sanitize_text_field( $source[1] ) : '';
			if ( ! $type || ! isset( $sources[ $type->id() ]['sources'][ $field ] ) ) {
				continue;
			}
			// Two filters on one source would constrain each other (AND), and radios on both could only yield no results.
			if ( in_array( $type->id() . ':' . $field, $used_src, true ) ) {
				continue;
			}
			$used_src[] = $type->id() . ':' . $field;

			$filter = array(
				'id'    => sanitize_key( $row['id'] ?? '' ),
				'type'  => $type->id(),
				'field' => $field,
			);
			if ( '' === $filter['id'] || in_array( $filter['id'], $used_ids, true ) ) {
				$filter['id'] = self::new_id( array_merge( $used_ids, $claimed ) );
			}
			$used_ids[] = $filter['id'];

			$ui           = sanitize_key( $row['ui'] ?? '' );
			$kept         = '' !== $ui && $ui === ( $was[ $filter['id'] ] ?? '' );
			$filter['ui'] = isset( $type->available_uis()[ $ui ] ) || $kept ? $ui : $type->default_ui_for( $field, $post_type );

			$logic           = 'and' === ( $row['logic'] ?? '' ) ? 'and' : 'or';
			$filter['logic'] = ( 'and' === $logic && ! Filter_Type::is_single_value_ui( $filter['ui'] ) && $type->supports_and( $filter, $post_type ) ) ? 'and' : 'or';

			$filter['counts']       = ! empty( $row['counts'] ) && Filter_Type::is_choice_ui( $filter['ui'] );
			$filter['hide_empty']   = ! empty( $row['hide_empty'] ) && Filter_Type::is_choice_ui( $filter['ui'] );
			// Values a translation plugin must leave as they are (brand names…).
			$filter['no_translate'] = ! empty( $row['no_translate'] ) && Filter_Type::is_choice_ui( $filter['ui'] );

			$label           = sanitize_text_field( $row['label'] ?? '' );
			$filter['label'] = '' !== $label ? $label : $type->default_label( $field, $sources[ $type->id() ]['sources'][ $field ], $post_type );

			$url_key = sanitize_title( $row['url_key'] ?? '' );
			$url_key = '' !== $url_key ? $url_key : sanitize_title( $type->default_url_key( $field, $post_type ) );
			$url_key = '' !== $url_key ? $url_key : $filter['id'];
			// A WordPress query var here would hijack the page's own query instead of filtering the grid.
			if ( in_array( $url_key, $reserved, true ) ) {
				$url_key = 'f-' . $url_key;
			}
			$base = $url_key;
			for ( $i = 2; in_array( $url_key, $used_url, true ); $i++ ) {
				$url_key = $base . '-' . $i;
			}
			$used_url[]        = $url_key;
			$filter['url_key'] = $url_key;

			$clean[] = $filter;
		}
		return $clean;
	}

	/**
	 * Every UI any registered type offers, for the admin script that rebuilds a row's Display list.
	 *
	 * @return array<string,string> UI id => label.
	 */
	public static function ui_labels(): array {
		$out = array();
		foreach ( self::all() as $type ) {
			$out += $type->available_uis();
		}
		return $out;
	}

	/** A stored filter whose type or source is away: its values can't be checked against them, only cleaned. */
	private static function sanitize_away( array $row, array $used_ids, array $used_url ): ?array {
		$filter = array(
			'id'           => sanitize_key( $row['id'] ?? '' ),
			'type'         => sanitize_key( $row['type'] ),
			'field'        => sanitize_text_field( $row['field'] ),
			'ui'           => sanitize_key( $row['ui'] ?? '' ),
			'logic'        => 'and' === ( $row['logic'] ?? '' ) ? 'and' : 'or',
			'counts'       => ! empty( $row['counts'] ),
			'hide_empty'   => ! empty( $row['hide_empty'] ),
			'no_translate' => ! empty( $row['no_translate'] ),
			'label'        => sanitize_text_field( $row['label'] ?? '' ),
			'url_key'      => sanitize_title( $row['url_key'] ?? '' ),
		);
		$taken = '' === $filter['id'] || in_array( $filter['id'], $used_ids, true ) || in_array( $filter['url_key'], $used_url, true );
		return '' === $filter['type'] || '' === $filter['url_key'] || $taken ? null : $filter;
	}

	public static function reserved_url_keys(): array {
		global $wp;
		$public = ( $wp instanceof \WP && is_array( $wp->public_query_vars ) ) ? $wp->public_query_vars : array();
		return array_merge( $public, array( 'page', 'paged', 'page_id', 'preview', Sorts::PARAM, Url_State::PAGE_PARAM ) );
	}

	private static function new_id( array $used ): string {
		for ( $i = 1; in_array( 'f' . $i, $used, true ); $i++ ) {
			continue;
		}
		return 'f' . $i;
	}
}
