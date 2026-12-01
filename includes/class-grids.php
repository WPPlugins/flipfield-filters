<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Grid configurations, all stored in a single non-autoloaded option keyed by slug.
 */
class Grids {

	const OPTION = 'flipfield_filters_grids';

	const MAX_PER_PAGE = 100;

	public static function get_all(): array {
		$grids = get_option( self::OPTION, array() );
		if ( ! is_array( $grids ) ) {
			return array();
		}
		$out = array();
		foreach ( $grids as $slug => $config ) {
			$out[ $slug ] = self::with_defaults( (array) $config );
		}
		return $out;
	}

	// Unsaved settings standing in for a grid during one request (the Filters tab's preview, use_draft()).
	private static $drafts = array();

	public static function get( string $slug ): ?array {
		if ( isset( self::$drafts[ $slug ] ) ) {
			return self::$drafts[ $slug ];
		}
		$grids = self::get_all();
		return $grids[ $slug ] ?? null;
	}

	/** Until the request ends, get() returns these settings for the grid, validated as a save would, but not saved. */
	public static function use_draft( string $slug, array $config ): void {
		self::$drafts[ $slug ] = self::sanitize( $slug, $config );
	}

	public static function default_config(): array {
		return apply_filters( 'flipfield_filters_default_grid_config', array(
			'label'  => '',
			'source' => array(
				'post_type' => '',
				'per_page'  => 12,
				'orderby'   => 'date',
				'order'     => 'DESC',
				// A sort id (Sorts::default_choices()); '' reads the default from orderby and order.
				'sort'      => '',
				// Shown in place of the content type's archive, and of its term pages narrowed to the term (Archives).
				'archive'       => false,
				'archive_terms' => false,
			),
			'filters' => array(),
			'sorts'   => array(),
			'paging'  => array(
				'mode' => 'numbers',
			),
			'layout'  => array(
				'filters_position' => 'top',
				'sidebar_width'    => 'medium',
				// Grids::item_text_sizes(), for the filters.
				'text_size'        => 'medium',
				'sticky'           => true,
				// The values picked as chips above the results (parts/active-filters.php).
				'active_chips'     => true,
			),
			'item'    => array(
				'template'       => 'classic',
				'size'           => 'medium',
				'text_size'      => 'medium',
				'ratio'          => 'landscape',
				// Item_Image::sources(); with the featured image instead when the source is empty.
				'image_source'   => 'featured',
				'image_fallback' => true,
				'dark'           => false,
				'show_labels'    => true,
				// Fewest columns on a narrow screen: 2 shrinks items below their size rather than stacking them one per row.
				'small_columns'  => 2,
				// Filter ids whose values items don't show; filters added later show by default.
				'hidden_facts'   => array(),
			),
			'motion'  => array(
				'duration' => 700,
				'stagger'  => 25,
			),
		) );
	}

	/**
	 * @param string $existing_slug Empty when creating a grid. A slug no grid has yet makes a new grid under it (made
	 *                              unique), e.g. one brought back from another site, whose shortcodes name it.
	 * @return string The grid's slug.
	 */
	public static function save( string $existing_slug, array $config ): string {
		$grids = get_option( self::OPTION, array() );
		$grids = is_array( $grids ) ? $grids : array();

		$slug = ( '' !== $existing_slug && isset( $grids[ $existing_slug ] ) )
			? $existing_slug
			: self::unique_slug( '' !== $existing_slug ? $existing_slug : (string) ( $config['label'] ?? '' ), array_keys( $grids ) );

		$grids[ $slug ] = self::sanitize( $slug, $config );
		update_option( self::OPTION, $grids, false );
		do_action( 'flipfield_filters_grid_saved', $slug, $grids[ $slug ] );

		return $slug;
	}

	public static function delete( string $slug ): void {
		$grids = get_option( self::OPTION, array() );
		if ( ! is_array( $grids ) || ! isset( $grids[ $slug ] ) ) {
			return;
		}
		unset( $grids[ $slug ] );
		update_option( self::OPTION, $grids, false );
		do_action( 'flipfield_filters_grid_deleted', $slug );
	}

	/**
	 * Public, UI-visible post types a grid can list.
	 *
	 * @return array<string,string> Post type name => label.
	 */
	public static function available_post_types(): array {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		$out = array();
		foreach ( $types as $name => $object ) {
			$out[ $name ] = $object->labels->name;
		}
		return $out;
	}

	/**
	 * The content types a new grid is offered: the public ones, less the parts other plugins keep public for their own
	 * pages (lessons, quizzes, page builder templates). A grid already set to one keeps it.
	 *
	 * @return array<string,string>
	 */
	public static function offered_post_types( string $current = '' ): array {
		$internal = (array) apply_filters( 'flipfield_filters_internal_post_types', array( 'lp_lesson', 'lp_quiz', 'lp_question', 'lesson', 'tutor_quiz', 'tutor_assignments', 'elementor_library', 'e-floating-buttons' ) );
		return array_filter( self::available_post_types(), function ( $name ) use ( $internal, $current ) {
			return $name === $current || ! in_array( $name, $internal, true );
		}, ARRAY_FILTER_USE_KEY );
	}

	/**
	 * Content types whose plugin keeps what matters about them (prices, dates, stock…) its own way: this plugin lists
	 * them with their taxonomies and fields, and says so until an extension reads the rest
	 * (flipfield_filters_handled_post_types). By post type, the plugin's name.
	 */
	const DEDICATED = array(
		'product'         => 'WooCommerce',
		'tribe_events'    => 'The Events Calendar',
		'tribe_venue'     => 'The Events Calendar',
		'tribe_organizer' => 'The Events Calendar',
		'courses'         => 'Tutor LMS',
		'lp_course'       => 'LearnPress',
	);

	/** The plugin a content type needs an extension for, or '' when this plugin or an extension handles it. */
	public static function needs_extension( string $post_type ): string {
		if ( ! isset( self::DEDICATED[ $post_type ] ) || in_array( $post_type, (array) apply_filters( 'flipfield_filters_handled_post_types', array() ), true ) ) {
			return '';
		}
		return self::DEDICATED[ $post_type ];
	}

	/** Item templates, each a file in templates/items/ (overridable in the theme). */
	public static function item_templates(): array {
		return apply_filters( 'flipfield_filters_item_templates', self::builtin_item_templates() + self::theme_item_templates() );
	}

	public static function builtin_item_templates(): array {
		return array(
			'classic'    => __( 'Classic', 'flipfield-filters' ),
			'horizontal' => __( 'Horizontal', 'flipfield-filters' ),
			'minimal'    => __( 'Minimal', 'flipfield-filters' ),
		);
	}

	/** The theme's own styles, not its overrides of the plugin's ones. */
	public static function theme_only_item_templates(): array {
		return array_diff_key( self::theme_item_templates(), self::builtin_item_templates() );
	}

	/**
	 * Item templates a theme adds in flipfield-filters/items/ (child theme first), named by an "Item Style:" header.
	 */
	public static function theme_item_templates(): array {
		$out = array();
		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $dir ) {
			foreach ( (array) glob( $dir . '/' . Renderer::TEMPLATE_DIR . '/items/*.php' ) as $file ) {
				$slug = sanitize_key( basename( (string) $file, '.php' ) );
				if ( '' === $slug || isset( $out[ $slug ] ) ) {
					continue;
				}
				$name         = get_file_data( (string) $file, array( 'name' => 'Item Style' ) )['name'];
				$out[ $slug ] = '' !== $name ? $name : ucwords( str_replace( array( '-', '_' ), ' ', $slug ) );
			}
		}
		return $out;
	}

	public static function item_sizes(): array {
		return array(
			'small'  => __( 'Small', 'flipfield-filters' ),
			'medium' => __( 'Medium', 'flipfield-filters' ),
			'large'  => __( 'Large', 'flipfield-filters' ),
		);
	}

	/** Text sizes, for the items (all their text scaled together: title, values, buttons) and for the filters. */
	public static function item_text_sizes(): array {
		return array(
			'small'  => __( 'Small', 'flipfield-filters' ),
			'medium' => __( 'Medium', 'flipfield-filters' ),
			'large'  => __( 'Large', 'flipfield-filters' ),
		);
	}

	public static function item_ratios(): array {
		return apply_filters( 'flipfield_filters_item_ratios', array(
			'landscape' => __( 'Landscape (3:2)', 'flipfield-filters' ),
			'wide'      => __( 'Wide (16:9)', 'flipfield-filters' ),
			'square'    => __( 'Square (1:1)', 'flipfield-filters' ),
			'portrait'  => __( 'Portrait (4:5)', 'flipfield-filters' ),
		) );
	}

	public static function filters_positions(): array {
		return array(
			'top'   => __( 'Top', 'flipfield-filters' ),
			'left'  => __( 'Left', 'flipfield-filters' ),
			'right' => __( 'Right', 'flipfield-filters' ),
		);
	}

	public static function sidebar_widths(): array {
		return array(
			'narrow' => __( 'Narrow', 'flipfield-filters' ),
			'medium' => __( 'Medium', 'flipfield-filters' ),
			'wide'   => __( 'Wide', 'flipfield-filters' ),
		);
	}

	private static function sanitize_layout( array $layout, array $defaults ): array {
		$position = sanitize_key( (string) ( $layout['filters_position'] ?? '' ) );
		$width    = sanitize_key( (string) ( $layout['sidebar_width'] ?? '' ) );
		$text     = sanitize_key( (string) ( $layout['text_size'] ?? '' ) );
		return array(
			'filters_position' => isset( self::filters_positions()[ $position ] ) ? $position : $defaults['filters_position'],
			'sidebar_width'    => isset( self::sidebar_widths()[ $width ] ) ? $width : $defaults['sidebar_width'],
			'text_size'        => isset( self::item_text_sizes()[ $text ] ) ? $text : $defaults['text_size'],
			'sticky'           => ! empty( $layout['sticky'] ),
			// Grids saved before the setting existed keep the chips.
			'active_chips'     => isset( $layout['active_chips'] ) ? ! empty( $layout['active_chips'] ) : $defaults['active_chips'],
		);
	}

	private static function sanitize_item( array $item, array $defaults, string $post_type ): array {
		$pick = function ( string $key, array $allowed ) use ( $item, $defaults ) {
			$value = sanitize_key( (string) ( $item[ $key ] ?? '' ) );
			return isset( $allowed[ $value ] ) ? $value : $defaults[ $key ];
		};
		return array(
			'template'       => $pick( 'template', self::item_templates() ),
			'size'           => $pick( 'size', self::item_sizes() ),
			'text_size'      => $pick( 'text_size', self::item_text_sizes() ),
			'ratio'          => $pick( 'ratio', self::item_ratios() ),
			'image_source'   => $pick( 'image_source', Item_Image::sources( $post_type ) ),
			'image_fallback' => isset( $item['image_fallback'] ) ? ! empty( $item['image_fallback'] ) : $defaults['image_fallback'],
			'dark'           => ! empty( $item['dark'] ),
			'show_labels'    => ! empty( $item['show_labels'] ),
			'small_columns'  => isset( self::small_columns_choices()[ (int) ( $item['small_columns'] ?? 0 ) ] ) ? (int) $item['small_columns'] : $defaults['small_columns'],
			'hidden_facts'   => array_values( array_filter( array_map( 'sanitize_key', (array) ( $item['hidden_facts'] ?? array() ) ) ) ),
		);
	}

	public static function small_columns_choices(): array {
		return array(
			1 => __( '1 column', 'flipfield-filters' ),
			2 => __( '2 columns', 'flipfield-filters' ),
		);
	}

	public static function paging_modes(): array {
		return array(
			'numbers'   => __( 'Page numbers', 'flipfield-filters' ),
			'load_more' => __( '"Load more" button', 'flipfield-filters' ),
		);
	}

	public static function orderby_choices( string $post_type ): array {
		$out = array(
			'date'     => __( 'Publication date', 'flipfield-filters' ),
			'title'    => __( 'Title', 'flipfield-filters' ),
			'modified' => __( 'Last modified', 'flipfield-filters' ),
		);
		// Only post types with the "Order" field (page attributes) can set it; elsewhere every item is 0.
		if ( post_type_supports( $post_type, 'page-attributes' ) ) {
			$out['menu_order'] = __( 'Manual order', 'flipfield-filters' );
		}
		return $out;
	}

	private static function with_defaults( array $config ): array {
		$defaults           = self::default_config();
		$config             = array_merge( $defaults, $config );
		$config['source']   = array_merge( $defaults['source'], (array) $config['source'] );
		$config['motion']   = array_merge( $defaults['motion'], (array) $config['motion'] );
		$config['paging']   = array_merge( $defaults['paging'], (array) $config['paging'] );
		$config['item']     = array_merge( $defaults['item'], (array) $config['item'] );
		$config['layout']   = array_merge( $defaults['layout'], (array) $config['layout'] );
		return $config;
	}

	private static function sanitize( string $slug, array $config ): array {
		$defaults = self::default_config();
		$source   = isset( $config['source'] ) && is_array( $config['source'] ) ? $config['source'] : array();

		$post_type = sanitize_key( $source['post_type'] ?? '' );
		if ( ! isset( self::available_post_types()[ $post_type ] ) ) {
			$post_type = '';
		}
		$orderby = sanitize_key( $source['orderby'] ?? '' );
		if ( ! isset( self::orderby_choices( $post_type )[ $orderby ] ) ) {
			$orderby = $defaults['source']['orderby'];
		}
		$order = 'ASC' === strtoupper( (string) ( $source['order'] ?? '' ) ) ? 'ASC' : 'DESC';
		$sort  = sanitize_key( $source['sort'] ?? '' );
		$sorts = Sorts::default_choices( $post_type );
		if ( isset( $sorts[ $sort ] ) ) {
			// Kept in step, for anything that still reads the order fields.
			if ( 'meta' !== $sorts[ $sort ]['key'] ) {
				$orderby = $sorts[ $sort ]['key'];
				$order   = $sorts[ $sort ]['order'];
			}
		} else {
			$sort = '';
		}

		$clean = array(
			'label'  => sanitize_text_field( $config['label'] ?? '' ),
			'source' => array(
				'post_type' => $post_type,
				'per_page'  => max( 1, min( self::MAX_PER_PAGE, absint( $source['per_page'] ?? $defaults['source']['per_page'] ) ) ),
				'orderby'   => $orderby,
				'order'     => $order,
				'sort'      => $sort,
				'archive'   => ! empty( $source['archive'] ) && '' !== Archives::target_label( $post_type ),
				'archive_terms' => ! empty( $source['archive_terms'] ) && '' !== $post_type && array() !== Archives::term_taxonomies( $post_type ),
			),
			'filters' => Filter_Types::sanitize_filters( isset( $config['filters'] ) && is_array( $config['filters'] ) ? $config['filters'] : array(), $post_type, self::stored_filters( $slug ) ),
			'sorts'   => Sorts::sanitize( $config['sorts'] ?? array(), $post_type ),
			'paging'  => array(
				'mode' => isset( self::paging_modes()[ $config['paging']['mode'] ?? '' ] ) ? $config['paging']['mode'] : $defaults['paging']['mode'],
			),
			'item'    => self::sanitize_item( isset( $config['item'] ) && is_array( $config['item'] ) ? $config['item'] : array(), $defaults['item'], $post_type ),
			'layout'  => self::sanitize_layout( isset( $config['layout'] ) && is_array( $config['layout'] ) ? $config['layout'] : array(), $defaults['layout'] ),
			'motion'  => array(
				'duration' => max( 0, min( 2000, absint( $config['motion']['duration'] ?? $defaults['motion']['duration'] ) ) ),
				'stagger'  => max( 0, min( 200, absint( $config['motion']['stagger'] ?? $defaults['motion']['stagger'] ) ) ),
			),
		);

		// A custom field sort is the default only while it is offered to visitors.
		$sort_id = $clean['source']['sort'];
		if ( '' !== $sort_id && 'meta' === $sorts[ $sort_id ]['key'] && ! in_array( $sort_id, $clean['sorts'], true ) ) {
			$clean['source']['sort'] = '';
		}

		return self::keep_unset( (array) apply_filters( 'flipfield_filters_sanitize_grid', $clean, $config, $slug ), $slug );
	}

	/**
	 * What nothing set in this save stays as it was stored: an extension's settings (its colours, item content…)
	 * survive a save made while it is switched off.
	 */
	private static function keep_unset( array $clean, string $slug ): array {
		$grids  = get_option( self::OPTION, array() );
		$stored = is_array( $grids ) && isset( $grids[ $slug ] ) && is_array( $grids[ $slug ] ) ? $grids[ $slug ] : array();
		foreach ( $stored as $key => $value ) {
			if ( ! array_key_exists( $key, $clean ) ) {
				$clean[ $key ] = $value;
			} elseif ( in_array( $key, array( 'source', 'item', 'layout', 'motion', 'paging' ), true ) && is_array( $value ) && is_array( $clean[ $key ] ) ) {
				$clean[ $key ] += $value;
			}
		}
		return $clean;
	}

	/** The grid's filters as last saved. */
	private static function stored_filters( string $slug ): array {
		$grids = get_option( self::OPTION, array() );
		return is_array( $grids ) && isset( $grids[ $slug ]['filters'] ) && is_array( $grids[ $slug ]['filters'] ) ? array_filter( $grids[ $slug ]['filters'], 'is_array' ) : array();
	}

	private static function unique_slug( string $label, array $taken ): string {
		$base = sanitize_title( $label );
		$base = '' !== $base ? $base : 'grid';
		$slug = $base;
		for ( $i = 2; in_array( $slug, $taken, true ); $i++ ) {
			$slug = $base . '-' . $i;
		}
		return $slug;
	}
}
