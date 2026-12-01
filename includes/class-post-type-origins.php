<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Which plugin or theme a content type comes from ("Courses — Tutor LMS" next to "Courses — LearnPress"), for the
 * admin's lists of content types. WordPress doesn't keep it: the file that called register_post_type() is noted as it
 * runs. Admin screens only, where the lists are.
 */
class Post_Type_Origins {

	/** @var array<string,string> Post type => file that registered it. */
	private static $files = array();

	public static function register(): void {
		if ( is_admin() ) {
			add_action( 'registered_post_type', array( self::class, 'note' ) );
		}
	}

	public static function note( string $post_type ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- the only way to know the caller.
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) {
			$file = wp_normalize_path( $frame['file'] ?? '' );
			if ( '' !== $file && false === strpos( $file, wp_normalize_path( ABSPATH . WPINC ) ) && self::is_extension_file( $file ) ) {
				self::$files[ $post_type ] = $file;
				return;
			}
		}
	}

	private static function is_extension_file( string $file ): bool {
		foreach ( array( WP_PLUGIN_DIR, WPMU_PLUGIN_DIR, get_theme_root() ) as $dir ) {
			if ( 0 === strpos( $file, trailingslashit( wp_normalize_path( $dir ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** The plugin or theme name; '' for WordPress' own types, or when unknown. */
	public static function origin( string $post_type ): string {
		$file   = self::$files[ $post_type ] ?? '';
		$origin = '' !== $file ? self::name_of( $file ) : '';
		return (string) apply_filters( 'flipfield_filters_post_type_origin', $origin, $post_type );
	}

	private static function name_of( string $file ): string {
		$plugins = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
		if ( 0 === strpos( $file, $plugins ) ) {
			$folder = strtok( substr( $file, strlen( $plugins ) ), '/' );
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			foreach ( get_plugins() as $main => $data ) {
				if ( 0 === strpos( $main, $folder . '/' ) || $main === $folder ) {
					return (string) $data['Name'];
				}
			}
			return '';
		}
		$themes = trailingslashit( wp_normalize_path( get_theme_root() ) );
		if ( 0 === strpos( $file, $themes ) ) {
			$theme = wp_get_theme( strtok( substr( $file, strlen( $themes ) ), '/' ) );
			return $theme->exists() ? (string) $theme->get( 'Name' ) : '';
		}
		return '';
	}

	/** "Courses — Tutor LMS", or the name alone when the origin is unknown or WordPress itself. */
	public static function label( string $post_type, string $name ): string {
		$origin = self::origin( $post_type );
		/* translators: 1: content type name, 2: plugin or theme it comes from */
		return '' !== $origin ? sprintf( __( '%1$s — %2$s', 'flipfield-filters' ), $name, $origin ) : $name;
	}
}
