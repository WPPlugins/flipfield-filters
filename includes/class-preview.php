<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * "Full preview": one saved grid alone on a bare page of the site (its styles and scripts, none of the theme's header
 * or footer), which the grids screen opens in a large popup (preview-modal.js). For administrators only, never indexed.
 */
class Preview {

	const PARAM = 'flipfield_filters_preview';

	public function __construct() {
		add_action( 'init', array( $this, 'maybe_hide_admin_bar' ) );
		// Early: before the theme's own template_redirect work.
		add_action( 'template_redirect', array( $this, 'maybe_render' ), 1 );
	}

	// One item of a content type in a theme's item style, for the Items tab: its look needs the theme's stylesheet.
	const ITEM_PARAM = 'flipfield_filters_preview_item';
	// The grid form's unsaved settings, posted by the Filters tab's preview (filters-preview.js).
	const DRAFT_PARAM = 'flipfield_filters_preview_draft';
	// Enough items to show where the filters sit, and not so many that each change waits for them.
	const DRAFT_ITEMS = 8;
	// Light or dark page under the draft, sent by filters-preview.js (an extension's switch sets it).
	const SCHEME_FIELD = 'flipfield_filters_preview_scheme';

	private static $draft_scheme = '';

	/** In the Filters tab's preview: "light" or "dark", the page it is shown on; '' anywhere else. */
	public static function draft_scheme(): string {
		return self::$draft_scheme;
	}

	public static function draft_url(): string {
		return add_query_arg( self::DRAFT_PARAM, '1', home_url( '/' ) );
	}

	public static function url( string $slug ): string {
		return add_query_arg( self::PARAM, $slug, home_url( '/' ) );
	}

	/** The item preview's base URL; the Items tab adds the style, size, format and options being edited. */
	public static function item_url( string $post_type, string $slug ): string {
		return add_query_arg( array( self::ITEM_PARAM => $post_type, self::PARAM => $slug ), home_url( '/' ) );
	}

	private static function requested(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page, gated by capability below.
		return isset( $_GET[ self::PARAM ] ) ? sanitize_key( wp_unslash( $_GET[ self::PARAM ] ) ) : '';
	}

	private static function requested_item(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page, gated by capability below.
		return isset( $_GET[ self::ITEM_PARAM ] ) ? sanitize_key( wp_unslash( $_GET[ self::ITEM_PARAM ] ) ) : '';
	}

	// The admin bar would sit over the grid in the popup; it is set up before template_redirect.
	public function maybe_hide_admin_bar(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only hides the admin bar; the page checks the nonce.
		if ( '' !== self::requested() || '' !== self::requested_item() || isset( $_GET[ self::DRAFT_PARAM ] ) ) {
			add_filter( 'show_admin_bar', '__return_false' );
		}
	}

	public function maybe_render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the draft checks its nonce itself.
		if ( isset( $_GET[ self::DRAFT_PARAM ] ) ) {
			$this->render_draft();
			return;
		}
		$slug = self::requested();
		if ( '' !== self::requested_item() ) {
			$this->render_item( self::requested_item(), $slug );
			return;
		}
		if ( '' === $slug ) {
			return;
		}
		if ( ! current_user_can( Settings::CAP_GRIDS ) ) {
			wp_die( esc_html__( 'You are not allowed to preview this grid.', 'flipfield-filters' ), '', array( 'response' => 403 ) );
		}
		if ( ! Grids::get( $slug ) ) {
			wp_die( esc_html__( 'This grid does not exist.', 'flipfield-filters' ), '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		Frontend::enqueue_assets();
		// Rendered before wp_head(), so whatever the grid enqueues lands in <head>.
		$html = Renderer::render( $slug );
		Renderer::template( 'preview-page', array( 'html' => $html ) );
		exit;
	}

	/**
	 * The grid in the settings being edited, posted by the grid form (same fields, same nonce as its save), on a bare
	 * page of the site: the Filters tab shows it small, to see what each setting changes.
	 */
	private function render_draft(): void {
		$nonce = isset( $_POST['flipfield_filters_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['flipfield_filters_nonce'] ) ) : '';
		if ( ! current_user_can( Settings::CAP_GRIDS ) || ! wp_verify_nonce( $nonce, Grids_Admin::NONCE_ACTION ) ) {
			wp_die( esc_html__( 'You are not allowed to preview this grid.', 'flipfield-filters' ), '', array( 'response' => 403 ) );
		}
		$slug = isset( $_POST['original_slug'] ) ? sanitize_key( wp_unslash( $_POST['original_slug'] ) ) : '';
		if ( '' === $slug || ! Grids::get( $slug ) ) {
			wp_die( esc_html__( 'This grid does not exist.', 'flipfield-filters' ), '', array( 'response' => 404 ) );
		}
		$scheme             = isset( $_POST[ self::SCHEME_FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ self::SCHEME_FIELD ] ) ) : '';
		self::$draft_scheme = 'dark' === $scheme ? 'dark' : 'light';
		$config             = Grids_Admin::config_from_post( $slug );
		$config['source']['per_page'] = min( self::DRAFT_ITEMS, (int) ( $config['source']['per_page'] ?? self::DRAFT_ITEMS ) );
		// Nothing is picked in the preview: a couple of example chips show where "Active filters" go.
		add_filter( 'flipfield_filters_active_chips', array( $this, 'example_chips' ), 10, 3 );
		Grids::use_draft( $slug, $config );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		add_filter( 'body_class', function ( array $classes ): array {
			$classes[] = 'flipfield_filters-preview-page--draft';
			$classes[] = 'flipfield_filters-preview-page--' . self::$draft_scheme;
			return $classes;
		} );
		// Grey shapes for the items: no images to wait for, and the eye goes to the filters.
		add_filter( 'flipfield_filters_template', function ( string $file, string $name ): string {
			return 0 === strpos( $name, 'items/' ) ? FLIPFIELD_FILTERS_PATH . 'templates/parts/preview-item.php' : $file;
		}, 10, 2 );
		Frontend::enqueue_assets();
		$html = Renderer::render( $slug );
		Renderer::template( 'preview-page', array( 'html' => $html ) );
		exit;
	}

	/** The first value of the first two filters that list some, as chips that lead nowhere. */
	public function example_chips( array $chips, array $grid, array $state ): array {
		if ( $chips ) {
			return $chips;
		}
		foreach ( $grid['filters'] as $filter ) {
			$type = Filter_Types::get( $filter['type'] );
			if ( ! $type || $type->is_number_range() || $type->is_date_range() || 'search' === $type->id() ) {
				continue;
			}
			$options = $type->get_options( $filter, $grid['source']['post_type'] );
			$value   = (string) array_key_first( $options );
			if ( '' === $value ) {
				continue;
			}
			$name    = Renderer::label( $filter['label'] );
			$chips[] = array(
				'name' => $name,
				'html' => 'acf_boolean' === $type->id() ? esc_html( $name ) : Renderer::option_label( $filter, $value, (string) $options[ $value ] ),
				'url'  => '#',
			);
			if ( 2 === count( $chips ) ) {
				break;
			}
		}
		return $chips;
	}

	/**
	 * The Items tab's item, in the settings being edited (unsaved, from the URL): same post and same template call as
	 * the tab's own preview, but on the site, with the theme's styles.
	 */
	private function render_item( string $post_type, string $slug ): void {
		if ( ! current_user_can( Settings::CAP_GRIDS ) ) {
			wp_die( esc_html__( 'You are not allowed to preview this grid.', 'flipfield-filters' ), '', array( 'response' => 403 ) );
		}
		$grid = ( '' !== $slug ? Grids::get( $slug ) : null ) ?: Grids::default_config();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only page, gated by capability above.
		$pick = function ( string $key, array $allowed, string $fallback ): string {
			$value = isset( $_GET[ $key ] ) ? sanitize_key( wp_unslash( $_GET[ $key ] ) ) : '';
			return isset( $allowed[ $value ] ) ? $value : $fallback;
		};
		$grid['source']['post_type']  = $post_type;
		$grid['item']['template']     = $pick( 'style', Grids::item_templates(), $grid['item']['template'] );
		$grid['item']['size']         = $pick( 'size', Grids::item_sizes(), $grid['item']['size'] );
		$grid['item']['text_size']    = $pick( 'text', Grids::item_text_sizes(), $grid['item']['text_size'] ?? 'medium' );
		$grid['item']['ratio']        = $pick( 'ratio', Grids::item_ratios(), $grid['item']['ratio'] );
		$grid['item']['dark']         = ! empty( $_GET['dark'] );
		$grid['item']['show_labels']  = ! empty( $_GET['labels'] );
		// An extension's yes/no item settings, marked data-flipfield-filters-preview-switch; only those that are yes/no.
		$switches = isset( $_GET['switch'] ) && is_array( $_GET['switch'] ) ? map_deep( wp_unslash( $_GET['switch'] ), 'sanitize_key' ) : array();
		foreach ( $switches as $key => $on ) {
			$key = sanitize_key( (string) $key );
			if ( isset( $grid['item'][ $key ] ) && is_bool( $grid['item'][ $key ] ) ) {
				$grid['item'][ $key ] = '1' === $on;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$post = Grids_Admin::preview_post( $post_type );
		if ( ! $post ) {
			wp_die( esc_html__( 'The preview appears once this content type has a published item.', 'flipfield-filters' ), '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		add_filter( 'body_class', function ( array $classes ): array {
			$classes[] = 'flipfield_filters-preview-page--item';
			return $classes;
		} );
		Frontend::enqueue_assets();
		$html = '<div class="' . esc_attr( Renderer::items_classes( $grid ) ) . '">' . Renderer::template_html( 'items/' . $grid['item']['template'], array(
			'post'       => $post,
			'grid'       => $grid,
			'facts'      => Renderer::item_facts( $grid, $post->ID ),
			'image_size' => 'medium_large',
		) ) . '</div>';
		Renderer::template( 'preview-page', array( 'html' => $html ) );
		exit;
	}
}
