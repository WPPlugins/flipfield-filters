<?php
namespace Flipfield_Filters\Filters;

defined( 'ABSPATH' ) || exit;

/**
 * One kind of filter source (a taxonomy, an ACF field type…). Registered through flipfield_filters_filter_types.
 *
 * A filter definition, as stored in a grid, is:
 * array( 'id', 'type', 'field', 'ui', 'logic', 'counts', 'label', 'url_key' ).
 *
 * Choice UIs (checkboxes, radios…) pick among get_options(); input UIs (range, search…) take a typed-in value,
 * which the type validates itself in sanitize_values().
 */
abstract class Filter_Type {

	// Past this many values a new filter starts as "Dropdown, several choices", whose list has a search field.
	const LONG_LIST = 12;

	/** Stored in each filter definition's 'type' key. */
	abstract public function id(): string;

	/** Heading of this type's group in the admin source picker. */
	abstract public function group_label(): string;

	/**
	 * Filterable sources of this type for a post type.
	 *
	 * @return array<string,string> Field identifier => label.
	 */
	abstract public function sources( string $post_type ): array;

	/**
	 * Selectable values, in display order.
	 *
	 * @return array<string,string> Value => label.
	 */
	abstract public function get_options( array $filter, string $post_type ): array;

	/**
	 * Nesting level of each option, for hierarchical sources; absent values are top level.
	 *
	 * @return array<string,int> Value => depth.
	 */
	public function get_option_depths( array $filter, string $post_type ): array {
		return array();
	}

	/**
	 * Display labels of the values one item holds for this filter's source.
	 *
	 * @return string[]
	 */
	abstract public function get_item_labels( array $filter, int $post_id, string $post_type ): array;

	/**
	 * How many of the given posts hold each option (a post counts once per option). Input UIs have no options.
	 *
	 * @param int[] $post_ids
	 * @return array<string,int> Value => count, for every option.
	 */
	public function count_options( array $filter, array $post_ids, string $post_type ): array {
		return array();
	}

	/**
	 * What an input UI template needs besides the filter itself (e.g. the bounds of a range).
	 */
	public function input_data( array $filter, string $post_type ): array {
		return array();
	}

	/**
	 * How an item's values read without the field name before them, when get_item_labels() alone would mean nothing
	 * (a bare "Yes"). Null: the same labels.
	 *
	 * @return string[]|null
	 */
	public function get_item_bare_labels( array $filter, int $post_id, string $post_type ): ?array {
		return null;
	}

	/** Whether this is a range of numbers, which an extension can draw as a slider. */
	public function is_number_range(): bool {
		return false;
	}

	/** Whether this is a range of days (Y-m-d ends), which an extension can draw as a slider too. */
	public function is_date_range(): bool {
		return false;
	}

	/** Whether an item holds a value for this source that it can show (a keyword search doesn't). */
	public function has_item_values(): bool {
		return true;
	}

	/** Whether it is a yes/no source: an item shows its name where it is on (get_item_bare_labels()), nothing where off. */
	public function is_yes_no(): bool {
		return false;
	}

	/** Label when the admin leaves it blank: the source's name in the picker, unless that says more than visitors need. */
	public function default_label( string $field, string $source_label, string $post_type ): string {
		// A custom field's name without the plugin it comes from, which only the picker shows.
		$custom = \Flipfield_Filters\Acf_Fields::get_field( $post_type, $field );
		return $custom['flipfield_bare_label'] ?? $source_label;
	}

	/** URL key when the admin leaves it blank: the ACF field name or the source's own name (a taxonomy…). */
	public function default_url_key( string $field, string $post_type ): string {
		$acf = \Flipfield_Filters\Acf_Fields::get_field( $post_type, $field );
		// An adapter can name it better than its meta key (e.g. "venue" for "_EventVenueID").
		return $acf ? (string) ( $acf['flipfield_url_key'] ?? $acf['name'] ) : $field;
	}

	/**
	 * Candidate values from a raw URL value: a comma-separated string, or an array (e.g. a no-JS form's key[]).
	 *
	 * @param mixed $raw Unslashed.
	 * @return string[] Text-sanitized, not validated yet.
	 */
	public function parse_raw( $raw ): array {
		$raw = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
		return array_values( array_map( 'sanitize_text_field', array_filter( $raw, 'is_scalar' ) ) );
	}

	/** Adds this filter's constraint for the selected values to WP_Query arguments. */
	abstract public function apply( array $filter, array $values, array &$query_args, string $post_type ): void;

	/** Whether "match all selected values" makes sense, i.e. an item can hold several values at once. */
	abstract public function supports_and( array $filter, string $post_type ): bool;

	/**
	 * @return array<string,string> UI id => label.
	 */
	public function ui_choices(): array {
		return self::default_ui_choices();
	}

	/**
	 * The type's UIs plus those extensions add to it: what the admin offers and the save accepts.
	 *
	 * @return array<string,string> UI id => label.
	 */
	public function available_uis(): array {
		$out = array();
		foreach ( $this->ui_choices() as $ui => $label ) {
			$out[ $ui ] = $label;
			// Wherever several values can be ticked, they can also be ticked in a dropdown, for long lists.
			if ( 'checkboxes' === $ui ) {
				$out['multiselect'] = __( 'Dropdown, several choices', 'flipfield-filters' );
			}
		}
		return (array) apply_filters( 'flipfield_filters_ui_choices', $out, $this );
	}

	/** The display a new filter of this type starts with. */
	public function default_ui(): string {
		return (string) array_key_first( $this->available_uis() );
	}

	/** The display a new filter on this source starts with: a long list of checkboxes takes a whole column. */
	public function default_ui_for( string $field, string $post_type ): string {
		static $memo = array();
		$key = $this->id() . ':' . $field . ':' . $post_type;
		if ( ! isset( $memo[ $key ] ) ) {
			$ui = $this->default_ui();
			if ( 'checkboxes' === $ui && isset( $this->available_uis()['multiselect'] ) && count( $this->get_options( array( 'type' => $this->id(), 'field' => $field ), $post_type ) ) > self::LONG_LIST ) {
				$ui = 'multiselect';
			}
			$memo[ $key ] = $ui;
		}
		return $memo[ $key ];
	}

	/**
	 * @return array<string,string> UI id => label.
	 */
	public static function default_ui_choices(): array {
		return array(
			'checkboxes' => __( 'Checkboxes', 'flipfield-filters' ),
			'radios'     => __( 'Radio buttons', 'flipfield-filters' ),
			'select'     => __( 'Dropdown', 'flipfield-filters' ),
		);
	}

	/** UIs that only ever submit one value. */
	public static function is_single_value_ui( string $ui ): bool {
		return ! in_array( $ui, array( 'checkboxes', 'multiselect' ), true );
	}

	/** UIs listing the options, which can therefore show counts. */
	public static function is_choice_ui( string $ui ): bool {
		return in_array( $ui, array( 'checkboxes', 'multiselect', 'radios', 'select', 'toggle' ), true );
	}

	/**
	 * Keeps only values that exist among the filter's options (never trust the URL).
	 *
	 * @param string[] $raw Already text-sanitized values.
	 * @return string[]
	 */
	public function sanitize_values( array $filter, array $raw, string $post_type ): array {
		$options = $this->get_options( $filter, $post_type );
		$values  = array_values( array_unique( array_filter( $raw, function ( $value ) use ( $options ) {
			return isset( $options[ $value ] );
		} ) ) );
		return self::is_single_value_ui( $filter['ui'] ) ? array_slice( $values, 0, 1 ) : $values;
	}

	/** Keeps only these posts in a query, within any post__in already there (an `include` override, another filter). */
	public static function restrict( array &$query_args, array $ids ): void {
		$ids                    = isset( $query_args['post__in'] ) ? array_values( array_intersect( (array) $query_args['post__in'], $ids ) ) : $ids;
		$query_args['post__in'] = $ids ? $ids : array( 0 );
	}
}
