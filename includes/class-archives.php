<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * A grid in place of a content type's archive (setting source.archive), or of its term pages narrowed to the term
 * (source.archive_terms): the theme keeps its header, title and footer, only its list of posts and their pagination
 * give way. Block themes: the archive's inherited Query Loop block. Classic themes: the main loop's output. An extension
 * can capture another stretch of the page (a shop's own loop hooks) with capture_start() and capture_end().
 */
class Archives {

	// Blocks that list the archive's own posts (query.inherit) with their pagination.
	const LOOP_BLOCKS = array( 'core/query' );

	// Settings for archives of a whole content type, and for its term pages.
	const KEYS = array( 'archive', 'archive_terms' );

	private static $slug = null;
	// The term page's restriction, as a placement's settings (Overrides).
	private static $args = array();

	private static $done      = false;
	// What started the capture, 'loop' or an extension's name: each one ends its own (a shop's products run a loop too).
	private static $buffering = '';

	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'pre_render_block', array( $this, 'replace_block' ), 10, 2 );
		add_action( 'loop_start', array( $this, 'start_loop' ), -1000 );
		add_action( 'loop_end', array( $this, 'end_loop' ), 1000 );
		add_action( 'flipfield_filters_grid_saved', array( $this, 'one_per_archive' ), 10, 2 );
	}

	/**
	 * What "the archive" of a content type is, for the setting's label: empty when it has none.
	 */
	public static function target_label( string $post_type ): string {
		// An extension names the page it shows a content type on (a shop page); null leaves it to the archive.
		$label = apply_filters( 'flipfield_filters_archive_label', null, $post_type );
		if ( null !== $label ) {
			return (string) $label;
		}
		if ( 'post' === $post_type ) {
			return __( 'the posts page', 'flipfield-filters' );
		}
		$object = get_post_type_object( $post_type );
		if ( ! $object || ! $object->has_archive ) {
			return '';
		}
		/* translators: %s: content type name, e.g. Projects. */
		return sprintf( __( 'the %s archive', 'flipfield-filters' ), $object->labels->name );
	}

	public static function target_url( string $post_type ): string {
		$url = apply_filters( 'flipfield_filters_archive_url', null, $post_type );
		if ( null !== $url ) {
			return (string) $url;
		}
		if ( 'post' === $post_type ) {
			$page = (int) get_option( 'page_for_posts' );
			return $page ? (string) get_permalink( $page ) : home_url( '/' );
		}
		return (string) get_post_type_archive_link( $post_type );
	}

	/** The term pages a content type has, by taxonomy name: the label of the second setting. */
	public static function term_taxonomies( string $post_type ): array {
		$out = array();
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $name => $taxonomy ) {
			if ( $taxonomy->public && $taxonomy->publicly_queryable && $taxonomy->show_ui ) {
				$out[ $name ] = $taxonomy->labels->name;
			}
		}
		return $out;
	}

	/** The grid shown on this request's archive, or ''. */
	public static function slug(): string {
		if ( null !== self::$slug ) {
			return self::$slug;
		}
		self::$slug = '';
		if ( is_admin() || is_feed() || ! did_action( 'wp' ) ) {
			return '';
		}
		$term = is_tax() || is_category() || is_tag() ? get_queried_object() : null;
		if ( $term instanceof \WP_Term ) {
			foreach ( Grids::get_all() as $slug => $grid ) {
				if ( ! empty( $grid['source']['archive_terms'] ) && is_object_in_taxonomy( $grid['source']['post_type'], $term->taxonomy ) ) {
					self::$slug = (string) $slug;
					// Its children's posts too, as WordPress' own term page lists them.
					self::$args = array( 'terms' => array( $term->taxonomy => array( $term->slug ) ) );
					break;
				}
			}
			return self::$slug;
		}
		$post_type = self::archive_post_type();
		if ( '' === $post_type ) {
			return '';
		}
		foreach ( Grids::get_all() as $slug => $grid ) {
			if ( ! empty( $grid['source']['archive'] ) && $grid['source']['post_type'] === $post_type ) {
				self::$slug = (string) $slug;
				break;
			}
		}
		return self::$slug;
	}

	private static function render(): string {
		return Renderer::render( self::slug(), self::$args );
	}

	private static function archive_post_type(): string {
		// An extension's own archive page (a shop page), which WordPress doesn't see as one.
		$own = (string) apply_filters( 'flipfield_filters_archive_post_type', '' );
		if ( '' !== $own ) {
			return $own;
		}
		if ( is_home() ) {
			return 'post';
		}
		if ( is_post_type_archive() ) {
			$post_type = get_query_var( 'post_type' );
			return is_array( $post_type ) ? (string) reset( $post_type ) : (string) $post_type;
		}
		return '';
	}

	public function enqueue(): void {
		if ( '' !== self::slug() ) {
			Frontend::enqueue_assets();
		}
	}

	public function replace_block( $content, array $block ) {
		$name = $block['blockName'] ?? '';
		// Blocks beside the list that the grid stands in for too (an extension's: a shop's count and sorting).
		if ( null === $content && in_array( $name, (array) apply_filters( 'flipfield_filters_archive_dropped_blocks', array() ), true ) && '' !== self::slug() ) {
			return '';
		}
		$loops = array_merge( self::LOOP_BLOCKS, (array) apply_filters( 'flipfield_filters_archive_loop_blocks', array() ) );
		if ( null !== $content || self::$done || ! in_array( $name, $loops, true ) || empty( $block['attrs']['query']['inherit'] ) || '' === self::slug() ) {
			return $content;
		}
		self::$done = true;
		$html       = self::render();
		// As wide as the list it replaces: in a constrained layout, a bare block gets the text's width.
		if ( in_array( $block['attrs']['align'] ?? '', array( 'wide', 'full' ), true ) ) {
			$html = '<div class="alignwide">' . $html . '</div>';
		}
		return $html;
	}

	/** Whether this page will show a grid in place of its list, and nothing has taken the list's place yet. */
	public static function can_capture(): bool {
		return ! self::$done && '' === self::$buffering && '' !== self::slug();
	}

	/** Starts holding back the page's output, from $from ('loop', or an extension's name), to show the grid instead. */
	public static function capture_start( string $from ): void {
		if ( self::can_capture() ) {
			self::$buffering = $from;
			ob_start();
		}
	}

	/** Drops what was held back since capture_start( $from ) and prints the grid; false when $from wasn't capturing. */
	public static function capture_end( string $from ): bool {
		if ( $from !== self::$buffering ) {
			return false;
		}
		self::finish();
		return true;
	}

	public function start_loop( \WP_Query $query ): void {
		// A block theme's loop is its Query Loop block; an extension's page may capture its own way (a shop's hooks).
		if ( ! $query->is_main_query() || wp_is_block_theme() || apply_filters( 'flipfield_filters_archive_skip_loop', false ) ) {
			return;
		}
		self::capture_start( 'loop' );
	}

	public function end_loop( \WP_Query $query ): void {
		if ( $query->is_main_query() && self::capture_end( 'loop' ) ) {
			// The theme's pagination comes after the loop, from the main query: one page leaves it out.
			$query->max_num_pages = 1;
		}
	}

	private static function finish(): void {
		ob_end_clean();
		self::$buffering = '';
		self::$done      = true;
		// Its own box: the theme's list wrapper is often a flex or grid row of post cards.
		echo '<div class="flipfield_filters-archive">' . self::render() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the grid's templates escape their own output.
	}

	// One grid per archive, and per content type's term pages: the one just saved with a setting takes it from any other.
	public function one_per_archive( string $slug, array $grid ): void {
		$grids   = get_option( Grids::OPTION, array() );
		$changed = false;
		foreach ( self::KEYS as $key ) {
			if ( empty( $grid['source'][ $key ] ) ) {
				continue;
			}
			foreach ( (array) $grids as $other => $config ) {
				if ( $other !== $slug && ! empty( $config['source'][ $key ] ) && ( $config['source']['post_type'] ?? '' ) === $grid['source']['post_type'] ) {
					$grids[ $other ]['source'][ $key ] = false;
					$changed                           = true;
				}
			}
		}
		if ( $changed ) {
			update_option( Grids::OPTION, $grids, false );
		}
	}

	/** The other grid shown there now (archive or term pages, by setting key), for the setting's note. */
	public static function owner( string $post_type, string $except, string $key = 'archive' ): ?array {
		foreach ( Grids::get_all() as $slug => $grid ) {
			if ( $slug !== $except && ! empty( $grid['source'][ $key ] ) && $grid['source']['post_type'] === $post_type ) {
				return array( 'slug' => $slug, 'label' => $grid['label'] );
			}
		}
		return null;
	}
}
