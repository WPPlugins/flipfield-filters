<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Public entry points: shortcode and front-end assets.
 */
class Frontend {

	const SHORTCODE = 'flipfield_filters';

	public function __construct() {
		add_shortcode( self::SHORTCODE, array( $this, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_early' ) );
	}

	/**
	 * [flipfield_filters grid="slug" part="filters|results" per_page="6" style="minimal" filters="city,by" terms="category:news" ...]
	 * See Overrides::normalize() for every setting.
	 */
	public function shortcode( $atts ): string {
		$defaults = array_fill_keys( array( 'grid', 'part', 'per_page', 'paging', 'style', 'dark', 'size', 'ratio', 'labels', 'position', 'sidebar', 'sticky', 'filters', 'terms', 'include', 'exclude', 'class', 'prefix' ), '' );
		$atts     = shortcode_atts( $defaults, (array) $atts, self::SHORTCODE );
		$slug     = sanitize_key( $atts['grid'] );
		$part     = $atts['part'];
		unset( $atts['grid'], $atts['part'] );
		// part="filters" and part="results" split one grid in two places on the page.
		if ( 'filters' === $part ) {
			return Renderer::render_filters( $slug, $atts );
		}
		return 'results' === $part ? Renderer::render_results( $slug, $atts ) : Renderer::render( $slug, $atts );
	}

	// Enqueued in <head> when we can tell the page uses a grid; render() still enqueues as a fallback (printed in the footer).
	public function maybe_enqueue_early(): void {
		if ( get_option( Settings::OPTION_STYLES_ALL, false ) ) {
			wp_enqueue_style( 'flipfield-filters-frontend' );
		}
		$post = get_post();
		if ( is_singular() && $post && ( has_shortcode( $post->post_content, self::SHORTCODE ) || has_block( Block::NAME, $post ) ) ) {
			self::enqueue_assets();
		}
	}

	public static function enqueue_assets(): void {
		wp_enqueue_style( 'flipfield-filters-frontend', FLIPFIELD_FILTERS_URL . 'assets/frontend.css', array( 'flipfield-filters-palette' ), FLIPFIELD_FILTERS_VERSION );
		wp_enqueue_script( 'flipfield-filters-animator', FLIPFIELD_FILTERS_URL . 'assets/animator.js', array(), FLIPFIELD_FILTERS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_enqueue_script( 'flipfield-filters-frontend', FLIPFIELD_FILTERS_URL . 'assets/frontend.js', array( 'flipfield-filters-animator' ), FLIPFIELD_FILTERS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		do_action( 'flipfield_filters_frontend_assets' );
	}
}
