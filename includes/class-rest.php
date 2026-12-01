<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Public, read-only endpoint returning a grid's results for a filter state, used by the front-end script.
 */
class Rest {

	const NAMESPACE = 'flipfield-filters/v1';

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route( self::NAMESPACE, '/grids/(?P<slug>[a-z0-9_-]+)/results', array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => array( $this, 'results' ),
			// Only ever exposes published, non-password-protected content, same as the page itself.
			'permission_callback' => '__return_true',
			'args'                => array(
				'slug'  => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ),
				'_base'   => array( 'type' => 'string', 'sanitize_callback' => array( self::class, 'sanitize_base' ) ),
				'_append' => array( 'type' => 'boolean', 'default' => false ),
				'_counts' => array( 'type' => 'boolean', 'default' => true ),
				Overrides::PARAM     => array( 'type' => 'string', 'default' => '' ),
				Overrides::SIG_PARAM => array( 'type' => 'string', 'default' => '' ),
			),
		) );
	}

	/**
	 * The page path links are built on. Only a root-relative path of this site is accepted.
	 */
	public static function sanitize_base( $value ): string {
		$value = esc_url_raw( (string) $value );
		$path  = (string) wp_parse_url( $value, PHP_URL_PATH );
		if ( '' === $path || '/' !== $path[0] || 0 === strpos( $path, '//' ) || wp_parse_url( $value, PHP_URL_HOST ) ) {
			return (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		}
		$query = (string) wp_parse_url( $value, PHP_URL_QUERY );
		return $path . ( '' !== $query ? '?' . $query : '' );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function results( \WP_REST_Request $request ) {
		$grid = Grids::get( (string) $request['slug'] );
		if ( ! $grid || '' === $grid['source']['post_type'] ) {
			return new \WP_Error( 'flipfield_filters_unknown_grid', __( 'Unknown grid.', 'flipfield-filters' ), array( 'status' => 404 ) );
		}
		if ( '' !== $request[ Overrides::PARAM ] ) {
			$overrides = Overrides::from_url_args( (string) $request['slug'], (string) $request[ Overrides::PARAM ], (string) $request[ Overrides::SIG_PARAM ] );
			if ( null === $overrides ) {
				return new \WP_Error( 'flipfield_filters_bad_context', __( 'Invalid grid settings.', 'flipfield-filters' ), array( 'status' => 400 ) );
			}
			// Normalized again: the grid may have changed since the page was rendered (e.g. a filter removed).
			$grid = Overrides::apply( $grid, Overrides::normalize( $grid, $overrides ) );
		}
		if ( $request['_base'] ) {
			Url_State::set_base_uri( (string) $request['_base'] );
		}

		// Filter values arrive as ordinary query args, read and validated exactly like a page load.
		$results = Renderer::results_view( $grid, Url_State::from_request( $grid ), (bool) $request['_append'], (bool) $request['_counts'] );
		unset( $results['state'] );

		return rest_ensure_response( $results );
	}
}
