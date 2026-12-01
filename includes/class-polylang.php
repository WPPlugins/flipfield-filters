<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Polylang: a grid lists, counts and offers what is in the page's language only. On a page Polylang already narrows
 * every query; the endpoint the script calls carries the page's language (Polylang reads its lang parameter there),
 * and its queries get it too. The labels typed in the grids show in Polylang's Strings translations.
 */
class Polylang {

	const GROUP = 'Flipfield Filters';

	public static function active(): bool {
		return function_exists( 'pll_current_language' ) && function_exists( 'pll_is_translated_post_type' );
	}

	/** The current language's slug, '' without Polylang or outside a language (e.g. the admin). */
	public static function language(): string {
		return self::active() ? (string) pll_current_language( 'slug' ) : '';
	}

	public function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ), 20 );
	}

	public function init(): void {
		if ( ! self::active() ) {
			return;
		}
		add_filter( 'flipfield_filters_endpoint_args', array( $this, 'endpoint_args' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'narrow_rest_queries' ), 10, 3 );
		add_filter( 'flipfield_filters_label', array( $this, 'translate' ) );
		add_action( 'admin_init', array( $this, 'register_strings' ) );
	}

	public function endpoint_args( array $args ): array {
		$language = self::language();
		if ( '' !== $language ) {
			$args['lang'] = $language;
		}
		return $args;
	}

	/**
	 * Polylang sets the language of a REST request from its lang parameter but leaves its queries alone: during the
	 * grid endpoint, every query of a translated content type keeps to it, as on the page (results, counts, the values
	 * a filter offers, the extensions' own queries).
	 *
	 * @param mixed $response
	 * @return mixed
	 */
	public function narrow_rest_queries( $response, $handler, \WP_REST_Request $request ) {
		$language = self::language();
		if ( '' === $language || 0 !== strpos( $request->get_route(), '/' . Rest::NAMESPACE . '/' ) ) {
			return $response;
		}
		add_action( 'pre_get_posts', function ( \WP_Query $query ) use ( $language ) {
			$types = (array) ( $query->get( 'post_type' ) ? $query->get( 'post_type' ) : 'post' );
			if ( '' === (string) $query->get( 'lang' ) && array_filter( $types, 'pll_is_translated_post_type' ) ) {
				$query->set( 'lang', $language );
			}
		} );
		return $response;
	}

	/**
	 * Runs $run with every language in its queries. The admin's language menu also narrows the admin's background
	 * requests (AJAX), so work meant for the whole site, like an index, missed the other languages.
	 *
	 * @return mixed What $run returns.
	 */
	public static function in_all_languages( callable $run ) {
		if ( ! self::active() ) {
			return $run();
		}
		// Polylang reads an empty lang as "every language", for posts and terms alike; it sets its own on parse_query.
		$posts = function ( \WP_Query $query ) {
			if ( null === $query->get( 'lang', null ) ) {
				$query->set( 'lang', '' );
			}
		};
		$terms = function ( array $args ) {
			$args['lang'] = $args['lang'] ?? '';
			return $args;
		};
		add_action( 'parse_query', $posts, 0 );
		add_filter( 'get_terms_args', $terms, 0 );
		try {
			return $run();
		} finally {
			remove_action( 'parse_query', $posts, 0 );
			remove_filter( 'get_terms_args', $terms, 0 );
		}
	}

	public function translate( string $label ): string {
		return '' !== $label && function_exists( 'pll__' ) ? pll__( $label ) : $label;
	}

	/** Every text typed in a grid (its filters' names, and what extensions add), for Polylang's Strings translations. */
	public function register_strings(): void {
		if ( ! function_exists( 'pll_register_string' ) ) {
			return;
		}
		foreach ( Grids::get_all() as $grid ) {
			$strings = (array) apply_filters( 'flipfield_filters_translatable_strings', wp_list_pluck( $grid['filters'], 'label' ), $grid );
			$strings = array_filter( array_map( 'strval', $strings ), function ( $string ) {
				return '' !== trim( $string );
			} );
			foreach ( array_unique( $strings ) as $string ) {
				pll_register_string( $string, $string, self::GROUP );
			}
		}
	}
}
