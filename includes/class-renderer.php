<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Server-side rendering of a grid: filters form, items and pagination. Works without any JavaScript.
 */
class Renderer {

	const TEMPLATE_DIR = 'flipfield-filters';
	// Most items a "load more" page load renders at once (pages 1 to N together).
	const MAX_CUMULATIVE = 500;
	// The class translation plugins skip (GTranslate, Google Translate…): kses strips translate="no".
	const NO_TRANSLATE = 'notranslate';

	/**
	 * @param array $args Placement settings, see Overrides::normalize().
	 */
	public static function render( string $slug, array $args = array() ): string {
		$grid = self::prepare( $slug, $args );
		if ( is_string( $grid ) ) {
			return $grid;
		}
		$results = self::results_view( $grid, Url_State::from_request( $grid ) );

		return self::template_html( 'grid', array(
			'slug'    => $slug,
			'grid'    => $grid,
			'state'   => $results['state'],
			'results' => $results,
			'filters' => self::filters_view( $slug, $grid, $results['state'], $results['counts'] ),
			'sort'    => self::sort_view( $slug, $grid, $results['state'] ),
		) );
	}

	/**
	 * Only the filters, for a page that shows the results elsewhere (render_results() with the same slug and settings).
	 *
	 * @param array $args Same as render(); "position" left or right stacks the filters in a column.
	 */
	public static function render_filters( string $slug, array $args = array() ): string {
		$grid = self::prepare( $slug, $args );
		if ( is_string( $grid ) ) {
			return $grid;
		}
		$state = Url_State::from_request( $grid );
		// No results query here: the counts are all the filters need.
		$counts = Counter::for_grid( $grid, $state );

		return self::template_html( 'standalone-filters', array(
			'slug'   => $slug,
			'column' => 'top' !== $grid['layout']['filters_position'],
			'form'   => array(
				'grid'       => $grid,
				'filters'    => self::filters_view( $slug, $grid, $state, $counts ),
				'sort'       => self::sort_view( $slug, $grid, $state ),
				'has_active' => ! empty( $state['filters'] ),
				'reset_url'  => Url_State::url_for( $grid, array( 'filters' => array(), 'sort' => $state['sort'], 'page' => 1 ) ),
			),
		) );
	}

	/**
	 * Only the results; their filters come from render_filters() anywhere on the page.
	 */
	public static function render_results( string $slug, array $args = array() ): string {
		$grid = self::prepare( $slug, $args );
		if ( is_string( $grid ) ) {
			return $grid;
		}
		return self::template_html( 'standalone-results', array(
			'slug'    => $slug,
			'grid'    => $grid,
			'results' => self::results_view( $grid, Url_State::from_request( $grid ) ),
		) );
	}

	/**
	 * The grid with this placement's settings, or the notice to print instead.
	 *
	 * @return array|string
	 */
	private static function prepare( string $slug, array $args ) {
		$grid = Grids::get( $slug );
		if ( ! $grid || '' === $grid['source']['post_type'] ) {
			return current_user_can( Settings::CAP_GRIDS )
				/* translators: %s: grid slug */
				? '<p class="flipfield_filters-notice">' . esc_html( sprintf( __( 'Flipfield Filters: no usable grid "%s". Check its slug and content type.', 'flipfield-filters' ), $slug ) ) . '</p>'
				: '';
		}
		if ( $args ) {
			$grid = Overrides::apply( $grid, Overrides::normalize( $grid, $args ) );
		}
		Frontend::enqueue_assets();
		return $grid;
	}

	private static function sort_view( string $slug, array $grid, array $state ): array {
		return array(
			'options'  => Sorts::options( $grid ),
			'selected' => $state['sort'] === Sorts::default_id( $grid ) ? '' : $state['sort'],
			'input_id' => 'flipfield-filters-' . $slug . '-sort',
			'form_id'  => 'flipfield-filters-' . $slug . '-form',
			'name'     => Url_State::sort_param( $grid ),
		);
	}

	/**
	 * Everything that changes when filters change, shared by the first render and the REST endpoint.
	 *
	 * @param bool $append "Load more" click: only the requested page's items, which the script adds to those shown.
	 * @param bool $counts False when only the page changed: counts follow the filters alone, the script keeps its own.
	 * @return array{state:array,items:array<int,array{id:int,html:string}>,total:int,page:int,pages:int,count_html:string,pagination_html:string,has_active:bool,reset_url:string,url:string,counts:array}
	 */
	public static function results_view( array $grid, array $state, bool $append = false, bool $counts = true ): array {
		$per_page  = (int) $grid['source']['per_page'];
		$load_more = 'load_more' === ( $grid['paging']['mode'] ?? '' );
		if ( $load_more && ! $append ) {
			// A page load or a filter change with "load more" shows every page up to the current one, so the URL
			// can be reloaded or shared; capped so a forged page number can't ask for the whole table.
			$state['page'] = min( $state['page'], max( 1, intdiv( self::MAX_CUMULATIVE, $per_page ) ) );
		}
		$query = new \WP_Query( self::query_args( $grid, $state, $load_more && ! $append ) );
		// Past the last page WP_Query skips counting, so it would claim "0 results"; fall back to page 1.
		if ( ! $query->have_posts() && $state['page'] > 1 ) {
			$state['page'] = 1;
			$query         = new \WP_Query( self::query_args( $grid, $state, false ) );
		}

		$items = array();
		while ( $query->have_posts() ) {
			$query->the_post();
			$items[] = array(
				'id'   => get_the_ID(),
				'html' => self::template_html( 'items/' . $grid['item']['template'], array(
					'post'       => get_post(),
					'grid'       => $grid,
					'facts'      => self::item_facts( $grid, get_the_ID() ),
					'image_size' => self::image_size( $grid ),
					'state'      => $state,
				) ),
			);
		}
		wp_reset_postdata();

		$total = (int) $query->found_posts;
		$pages = (int) ceil( $total / max( 1, $per_page ) );
		// A cumulative page past the end still returns every item; it just means "all of them".
		$state['page'] = min( $state['page'], max( 1, $pages ) );

		if ( $load_more ) {
			$pagination = $state['page'] < $pages ? self::template_html( 'parts/load-more', array(
				'url'       => Url_State::url_for( $grid, array_merge( $state, array( 'page' => $state['page'] + 1 ) ) ),
				'page'      => $state['page'] + 1,
				'remaining' => $total - $state['page'] * $per_page,
			) ) : '';
		} else {
			$links      = $pages > 1 ? self::pagination_view( $grid, $state, $pages ) : array();
			$pagination = $links ? self::template_html( 'parts/pagination', array(
				'links' => $links,
				// Only once pages hide behind dots: the others are one click away.
				'jump'  => in_array( 'dots', array_column( $links, 'type' ), true ) ? self::page_jump_view( $grid, $state, $pages ) : array(),
			) ) : '';
		}

		return array(
			'state'           => $state,
			'items'           => $items,
			'total'           => $total,
			'page'            => $state['page'],
			'pages'           => $pages,
			'count_html'      => self::template_html( 'parts/count', array( 'total' => $total ) ),
			'active_html'     => empty( $grid['layout']['active_chips'] ?? true ) ? '' : self::template_html( 'parts/active-filters', array(
				'chips'     => self::active_view( $grid, $state ),
				'reset_url' => Url_State::url_for( $grid, array( 'filters' => array(), 'sort' => $state['sort'] ?? '', 'page' => 1 ) ),
			) ),
			'pagination_html' => $pagination,
			'has_active'      => ! empty( $state['filters'] ),
			// Resetting filters keeps the visitor's chosen order.
			'reset_url'       => Url_State::url_for( $grid, array( 'filters' => array(), 'sort' => $state['sort'] ?? '', 'page' => 1 ) ),
			'url'             => Url_State::url_for( $grid, $state ),
			'counts'          => $counts ? Counter::for_grid( $grid, $state ) : array(),
		);
	}

	/**
	 * The values picked, one chip each (one per range or search), with where its removal leads.
	 *
	 * @return array<int,array{name:string,html:string,url:string,filter:string}> name: the filter's, for the chip's title
	 *                                                                            and screen readers; html: what the chip
	 *                                                                            shows, escaped; filter: its id.
	 */
	public static function active_view( array $grid, array $state ): array {
		$post_type = $grid['source']['post_type'];
		$chips     = array();
		foreach ( $grid['filters'] as $filter ) {
			$values = $state['filters'][ $filter['id'] ] ?? array();
			$type   = $values ? Filter_Types::get( $filter['type'] ) : null;
			if ( ! $type ) {
				continue;
			}
			$name    = self::label( $filter['label'] );
			$without = function ( array $kept ) use ( $grid, $state, $filter ) {
				$next = $state;
				if ( $kept ) {
					$next['filters'][ $filter['id'] ] = array_values( $kept );
				} else {
					unset( $next['filters'][ $filter['id'] ] );
				}
				$next['page'] = 1;
				return Url_State::url_for( $grid, $next );
			};
			// A range or a search is one value: its chip names the filter.
			if ( $type->is_number_range() || $type->is_date_range() || 'search' === $type->id() ) {
				$text    = 'search' === $type->id() ? '“' . $values[0] . '”' : self::range_text( $type, $filter, (string) $values[0], $post_type );
				$chips[] = array( 'name' => $name, 'html' => esc_html( $name . ': ' . $text ), 'url' => $without( array() ), 'filter' => $filter['id'] );
				continue;
			}
			$options = $type->get_options( $filter, $post_type );
			foreach ( $values as $value ) {
				$label = (string) ( $options[ $value ] ?? $value );
				// A yes/no filter on: its own name says it ("Featured"), not "Yes"; its "No" keeps its words ("Regular price").
				$html    = $type->is_yes_no() && '1' === (string) $value ? esc_html( $name ) : self::option_label( $filter, (string) $value, $label );
				$chips[] = array( 'name' => $name, 'html' => $html, 'url' => $without( array_diff( $values, array( $value ) ) ), 'filter' => $filter['id'] );
			}
		}
		return (array) apply_filters( 'flipfield_filters_active_chips', $chips, $grid, $state );
	}

	/** "10 – 50", "≥ 10", "≤ 50", with the field's unit, or dates in the site's format. */
	private static function range_text( Filters\Filter_Type $type, array $filter, string $value, string $post_type ): string {
		$ends = explode( Filters\Filter_Range::SEPARATOR, $value );
		$data = $type->input_data( $filter, $post_type );
		$show = function ( string $end ) use ( $type, $data ): string {
			if ( '' === $end ) {
				return '';
			}
			if ( $type->is_date_range() ) {
				return date_i18n( get_option( 'date_format' ), strtotime( $end ) );
			}
			if ( ! empty( $data['clock'] ) ) {
				return self::clock( (float) $end );
			}
			return trim( ( $data['prepend'] ?? '' ) . ' ' . self::number( (float) $end, (int) strpos( strrev( $end ), '.' ) ) . ' ' . ( $data['append'] ?? '' ) );
		};
		$min = $show( $ends[0] ?? '' );
		$max = $show( $ends[1] ?? '' );
		if ( '' !== $min && '' !== $max ) {
			return $min . ' – ' . $max;
		}
		return '' !== $min ? '≥ ' . $min : '≤ ' . $max;
	}

	/** A number of hours as a duration reads: "1 h 45 min", "2 h", "45 min". */
	public static function clock( float $hours ): string {
		$minutes = (int) round( $hours * 60 );
		$h       = intdiv( $minutes, 60 );
		$m       = $minutes % 60;
		if ( $h && $m ) {
			/* translators: 1: hours, 2: minutes */
			return sprintf( __( '%1$s h %2$s min', 'flipfield-filters' ), number_format_i18n( $h ), number_format_i18n( $m ) );
		}
		/* translators: %s: hours */
		return $h ? sprintf( __( '%s h', 'flipfield-filters' ), number_format_i18n( $h ) ) : sprintf( /* translators: %s: minutes */ __( '%s min', 'flipfield-filters' ), number_format_i18n( $m ) );
	}

	/** A choice's label as HTML: its text, which an extension can draw otherwise (e.g. stars for a rating). */
	public static function option_label( array $filter, string $value, string $label ): string {
		$html = (string) apply_filters( 'flipfield_filters_option_label_html', esc_html( $label ), $filter, $value, $label );
		return ! empty( $filter['no_translate'] ) ? '<span class="' . self::NO_TRANSLATE . '">' . $html . '</span>' : $html;
	}

	/** A label typed in the grid's settings, as visitors read it: an extension can translate it (e.g. Polylang). */
	public static function label( string $label ): string {
		return (string) apply_filters( 'flipfield_filters_label', $label );
	}

	/** The markup of the pagination (parts/pagination.php, parts/load-more.php): post markup plus the "go to page" form. */
	public static function pagination_tags(): array {
		return array_merge( wp_kses_allowed_html( 'post' ), array(
			'form'   => array( 'class' => true, 'method' => true, 'action' => true, 'data-*' => true ),
			'input'  => array( 'type' => true, 'name' => true, 'value' => true, 'class' => true, 'min' => true, 'max' => true, 'step' => true, 'inputmode' => true, 'required' => true, 'placeholder' => true, 'aria-label' => true ),
			'button' => array( 'type' => true, 'class' => true, 'aria-label' => true ),
		) );
	}

	/** The markup an item's value may hold (parts/facts.php "html"): a swatch, an icon, an image. */
	public static function fact_html_tags(): array {
		$common = array( 'class' => true, 'title' => true, 'aria-hidden' => true, 'aria-label' => true, 'role' => true );
		return array(
			'span'   => $common + array( 'style' => true ),
			'img'    => $common + array( 'src' => true, 'alt' => true, 'width' => true, 'height' => true, 'loading' => true ),
			// A price as a shop or a course plugin writes it: struck through on sale, in its own boxes.
			'p'      => $common,
			'div'    => $common,
			'del'    => $common,
			'ins'    => $common,
			'bdi'    => $common,
			'small'  => $common,
			'strong' => $common,
		);
	}

	/** An item's classes, which an extension can add to (e.g. room for a shop button). */
	public static function item_classes( array $args ): string {
		$classes = (array) apply_filters( 'flipfield_filters_item_classes', array( 'flipfield_filters-item' ), $args['post'], $args['grid'] ?? array() );
		return implode( ' ', array_map( 'sanitize_html_class', $classes ) );
	}

	/** Where an item links to: its page, which an extension can point further (e.g. at the variation the filters picked). */
	public static function item_url( array $args ): string {
		return (string) apply_filters( 'flipfield_filters_item_url', get_permalink( $args['post'] ), $args );
	}

	private static function query_args( array $grid, array $state, bool $cumulative ): array {
		$args = Query_Builder::build( $grid, $state );
		if ( $cumulative ) {
			$args['posts_per_page'] = (int) $grid['source']['per_page'] * $state['page'];
			$args['paged']          = 1;
		}
		return $args;
	}

	/** Smallest registered image size that stays sharp at the grid's item size (horizontal items use part of the width). */
	public static function image_size( array $grid ): string {
		$sizes = array(
			'small'  => 'medium',
			'medium' => 'medium_large',
			'large'  => 'large',
		);
		return (string) apply_filters( 'flipfield_filters_item_image_size', $sizes[ $grid['item']['size'] ] ?? 'medium_large', $grid );
	}

	/** Classes on the grid wrapper: they place the filters (top or in a sidebar) for the stylesheet. */
	public static function grid_classes( array $grid ): string {
		$layout = $grid['layout'];
		$out    = 'flipfield_filters-grid flipfield_filters-grid--filters-' . $layout['filters_position'];
		if ( 'top' !== $layout['filters_position'] ) {
			$out .= ' flipfield_filters-grid--sidebar-' . $layout['sidebar_width'] . ( $layout['sticky'] ? ' flipfield_filters-grid--sticky' : '' );
		}
		return $out . ( ! empty( $grid['overrides']['class'] ) ? ' ' . $grid['overrides']['class'] : '' );
	}

	/** Classes on the wrapper of results shown apart from their filters. */
	public static function results_classes( array $grid ): string {
		return 'flipfield_filters-grid flipfield_filters-grid--results-only' . ( ! empty( $grid['overrides']['class'] ) ? ' ' . $grid['overrides']['class'] : '' );
	}

	/** Classes on the items container: they carry the template, size and image ratio to the stylesheet. */
	public static function items_classes( array $grid ): string {
		$item = $grid['item'];
		return 'flipfield_filters-items flipfield_filters-items--' . $item['template'] . ' flipfield_filters-items--' . $item['size'] . ' flipfield_filters-items--' . $item['ratio']
			. ( 'medium' !== ( $item['text_size'] ?? 'medium' ) ? ' flipfield_filters-items--text-' . $item['text_size'] : '' )
			. ( ! empty( $item['dark'] ) ? ' flipfield_filters-items--dark' : '' )
			. ( empty( $item['show_labels'] ) ? ' flipfield_filters-items--no-labels' : '' )
			. ( 1 === (int) ( $item['small_columns'] ?? 2 ) ? '' : ' flipfield_filters-items--two-min' )
			. ( Item_Image::NONE === ( $item['image_source'] ?? '' ) ? ' flipfield_filters-items--no-image' : '' )
			. self::product_classes( $item );
	}

	// An extension's card boxes unticked (item settings named product_*, e.g. product_price): --no-price, --no-*.
	private static function product_classes( array $item ): string {
		$out = '';
		foreach ( $item as $key => $value ) {
			if ( 0 === strpos( (string) $key, 'product_' ) && is_bool( $value ) && ! $value ) {
				$out .= ' flipfield_filters-items--no-' . sanitize_html_class( substr( (string) $key, 8 ) );
			}
		}
		return $out;
	}

	public static function endpoint_url( string $slug, array $grid = array() ): string {
		// Extensions add what the endpoint needs to answer as the page would (e.g. its language).
		$args = (array) apply_filters( 'flipfield_filters_endpoint_args', Overrides::url_args( $slug, $grid ), $slug, $grid );
		return add_query_arg( $args, rest_url( Rest::NAMESPACE . '/grids/' . rawurlencode( $slug ) . '/results' ) );
	}

	/**
	 * Everything a filter template needs, so templates never touch the registry.
	 */
	private static function filters_view( string $slug, array $grid, array $state, array $counts ): array {
		$out = array();
		foreach ( $grid['filters'] as $filter ) {
			$type = Filter_Types::get( $filter['type'] );
			if ( ! $type ) {
				continue;
			}
			// A display whose plugin is off (e.g. an extension's slider while it is off) falls back to the type's own, not to nothing.
			if ( ! isset( $type->available_uis()[ $filter['ui'] ] ) ) {
				$filter['ui'] = $type->default_ui();
			}
			$is_choice = Filters\Filter_Type::is_choice_ui( $filter['ui'] );
			$options   = $is_choice ? $type->get_options( $filter, $grid['source']['post_type'] ) : array();
			$input     = $is_choice ? array() : $type->input_data( $filter, $grid['source']['post_type'] );
			// Nothing to pick from, or nothing to type in (e.g. a range over posts that have no value yet).
			if ( $is_choice ? ! $options : ! $input ) {
				continue;
			}
			$depths   = $type->get_option_depths( $filter, $grid['source']['post_type'] );
			// Narrowed to terms of this filter's own taxonomy (a term page): only what lies below them is left to pick.
			$scope = 'taxonomy' === $filter['type'] ? ( $grid['overrides']['terms'][ $filter['field'] ] ?? array() ) : array();
			if ( $scope && $is_choice ) {
				list( $options, $depths ) = self::below_terms( $filter['field'], $scope, $options, $depths );
				if ( ! $options ) {
					continue;
				}
			}
			$selected        = $state['filters'][ $filter['id'] ] ?? array();
			$filter['label'] = self::label( $filter['label'] );
			$out[]           = array(
				'filter'   => $filter,
				'options'  => $options,
				'depths'   => $depths,
				'groups'   => self::group_options( $options, $depths ),
				'input'    => $input,
				'selected' => $selected,
				'input_id' => 'flipfield-filters-' . $slug . '-' . $filter['id'],
				// Null when this filter doesn't show counts.
				'counts'   => ! empty( $filter['counts'] ) ? ( $counts[ $filter['id'] ] ?? null ) : null,
				'hidden'   => ! empty( $filter['hide_empty'] ) ? self::empty_values( $counts[ $filter['id'] ] ?? array(), $selected ) : array(),
			);
		}
		return $out;
	}

	/**
	 * The options under the given terms (their children, grandchildren…), the terms themselves left out since every
	 * result already has them; depths shifted so the shallowest left start the clusters.
	 *
	 * @param string[] $slugs
	 * @return array{0:array,1:array} Options and depths.
	 */
	private static function below_terms( string $taxonomy, array $slugs, array $options, array $depths ): array {
		$below = array();
		foreach ( $slugs as $slug ) {
			$term = get_term_by( 'slug', $slug, $taxonomy );
			if ( ! $term ) {
				continue;
			}
			$children = get_term_children( $term->term_id, $taxonomy );
			foreach ( is_wp_error( $children ) ? array() : $children as $child_id ) {
				$child = get_term( $child_id, $taxonomy );
				if ( $child instanceof \WP_Term ) {
					$below[ $child->slug ] = true;
				}
			}
		}
		$options = array_intersect_key( $options, $below );
		$depths  = array_intersect_key( $depths, $options );
		if ( $depths ) {
			$top    = min( $depths );
			$depths = array_map( function ( $depth ) use ( $top ) {
				return $depth - $top;
			}, $depths );
		}
		return array( $options, $depths );
	}

	/**
	 * Values with no result, except selected ones: hiding those would leave no way to unselect them.
	 * Mirrored by renderCounts() in frontend.js.
	 *
	 * @return string[]
	 */
	private static function empty_values( array $counts, array $selected ): array {
		$out = array();
		foreach ( $counts as $value => $count ) {
			if ( 0 === (int) $count && ! in_array( (string) $value, $selected, true ) ) {
				$out[] = (string) $value;
			}
		}
		return $out;
	}

	/**
	 * Splits hierarchical options into one group per top-level value (the parent, then its descendants).
	 * Flat options give a single group.
	 *
	 * @return array<int,array<string,string>> Groups of value => label, in display order.
	 */
	private static function group_options( array $options, array $depths ): array {
		if ( ! $depths ) {
			return array( $options );
		}
		$groups = array();
		foreach ( $options as $value => $label ) {
			if ( 0 === (int) ( $depths[ $value ] ?? 0 ) || ! $groups ) {
				$groups[] = array();
			}
			$groups[ count( $groups ) - 1 ][ $value ] = $label;
		}
		return $groups;
	}

	/**
	 * Label and value labels of every filter of the grid, for one item.
	 *
	 * @return array<int,array{id:string,label:string,values:string[],bare:string[]|null,no_translate?:bool}>
	 */
	public static function item_facts( array $grid, int $post_id ): array {
		$out = array();
		foreach ( $grid['filters'] as $filter ) {
			$type = Filter_Types::get( $filter['type'] );
			// A keyword search holds nothing to show; an extension's card may show a value already (a price).
			if ( ! $type || ! Filter_Types::shows_on_item( $filter, $grid['source']['post_type'] ) || in_array( $filter['id'], $grid['item']['hidden_facts'], true ) ) {
				continue;
			}
			// Yes/no: its name where it's on ("Eco-friendly"), not "Eco-friendly: No" where it's off.
			if ( $type->is_yes_no() ) {
				$on = $type->get_item_bare_labels( $filter, $post_id, $grid['source']['post_type'] );
				if ( $on ) {
					$out[] = array( 'id' => $filter['id'], 'label' => '', 'values' => array_map( array( self::class, 'label' ), $on ), 'bare' => null );
				}
				continue;
			}
			$values = $type->get_item_labels( $filter, $post_id, $grid['source']['post_type'] );
			if ( $values ) {
				$out[] = array(
					'id'           => $filter['id'],
					'label'        => self::label( $filter['label'] ),
					'values'       => $values,
					'bare'         => $type->get_item_bare_labels( $filter, $post_id, $grid['source']['post_type'] ),
					'no_translate' => ! empty( $filter['no_translate'] ),
				);
			}
		}
		// Extensions can show other values: an empty id means no filter behind it, an empty label no field name.
		return apply_filters( 'flipfield_filters_item_facts', $out, $grid, $post_id );
	}

	/**
	 * Page links, built from the grid's own state rather than paginate_links(), which re-injects
	 * the raw current query string (empty fields, array syntax) into every link.
	 *
	 * @return array<int,array{type:string,label:string,url:string,page:int,current:bool}>
	 */
	public static function pagination_view( array $grid, array $state, int $total ): array {
		$current = min( max( 1, (int) $state['page'] ), $total );
		$url     = function ( int $page ) use ( $grid, $state ) {
			return Url_State::url_for( $grid, array_merge( $state, array( 'page' => $page ) ) );
		};
		// First, last, and two pages either side of the current one; gaps collapse into dots.
		$pages = array_unique( array_merge( array( 1, $total ), range( max( 1, $current - 2 ), min( $total, $current + 2 ) ) ) );
		sort( $pages );

		$out = array();
		if ( $current > 1 ) {
			$out[] = array( 'type' => 'prev', 'label' => __( 'Previous', 'flipfield-filters' ), 'url' => $url( $current - 1 ), 'page' => $current - 1, 'current' => false );
		}
		$previous = 0;
		foreach ( $pages as $page ) {
			if ( $page - $previous > 1 ) {
				$out[] = array( 'type' => 'dots', 'label' => '…', 'url' => '', 'page' => 0, 'current' => false );
			}
			$out[]    = array( 'type' => 'page', 'label' => number_format_i18n( $page ), 'url' => $url( $page ), 'page' => $page, 'current' => $page === $current );
			$previous = $page;
		}
		if ( $current < $total ) {
			$out[] = array( 'type' => 'next', 'label' => __( 'Next', 'flipfield-filters' ), 'url' => $url( $current + 1 ), 'page' => $current + 1, 'current' => false );
		}
		return $out;
	}

	/**
	 * The "go to page" field: a GET form that works without JavaScript, so the filters and sort ride along as hidden
	 * fields (a form replaces the whole query string).
	 *
	 * @return array{action:string,hidden:array<string,string>,param:string,total:int}
	 */
	public static function page_jump_view( array $grid, array $state, int $total ): array {
		$url   = Url_State::url_for( $grid, array_merge( $state, array( 'page' => 1 ) ) );
		$query = array();
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		return array(
			'action' => strtok( $url, '?' ),
			'hidden' => array_filter( $query, 'is_scalar' ),
			'param'  => Url_State::page_param( $grid ),
			'total'  => $total,
		);
	}

	/**
	 * Query args already in the URL that the grid doesn't own (e.g. page_id on plain permalinks),
	 * re-sent as hidden inputs since a GET form replaces the whole query string.
	 *
	 * @return array<string,string>
	 */
	public static function preserved_params( array $grid ): array {
		$owned = Url_State::owned_keys( $grid );
		$out   = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pass-through of the current URL.
		foreach ( map_deep( wp_unslash( $_GET ), 'sanitize_text_field' ) as $key => $value ) {
			$key = sanitize_key( $key );
			if ( '' !== $key && is_scalar( $value ) && ! in_array( $key, $owned, true ) ) {
				$out[ $key ] = (string) $value;
			}
		}
		return $out;
	}

	/**
	 * A field's number in the site's language. Up to four digits it goes without a thousands separator, as typography
	 * writes them: a year reads 2022, not 2,022. Mirrored by the slider's labels (range-slider.js).
	 */
	public static function number( float $value, int $decimals = 0 ): string {
		if ( abs( $value ) >= 10000 ) {
			return number_format_i18n( $value, $decimals );
		}
		global $wp_locale;
		$point = isset( $wp_locale->number_format['decimal_point'] ) ? $wp_locale->number_format['decimal_point'] : '.';
		return number_format( $value, max( 0, $decimals ), $point, '' );
	}

	/** The text shown after an option label, e.g. "(12)". Mirrored by formatCount() in frontend.js. */
	public static function format_count( int $count ): string {
		return '(' . number_format_i18n( $count ) . ')';
	}

	public static function template_html( string $name, array $args ): string {
		ob_start();
		self::template( $name, $args );
		return (string) ob_get_clean();
	}

	/**
	 * Loads a template, letting the theme override it from {theme}/flipfield-filters/.
	 */
	public static function template( string $name, array $args ): void {
		$name = str_replace( array( '..', '\\' ), '', $name );
		$file = locate_template( self::TEMPLATE_DIR . '/' . $name . '.php' );
		if ( ! $file ) {
			$file = FLIPFIELD_FILTERS_PATH . 'templates/' . $name . '.php';
		}
		$file = apply_filters( 'flipfield_filters_template', $file, $name, $args );
		if ( file_exists( $file ) ) {
			load_template( $file, false, $args );
		}
	}
}
