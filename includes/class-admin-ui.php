<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Shared admin chrome: shell header, tab bar, toasts and asset loading for every screen of the plugin.
 */
class Admin_UI {

	const MENU_SLUG     = 'flipfield-filters';
	const SETTINGS_SLUG = 'flipfield-filters-settings';

	public static function enqueue_base_assets(): void {
		wp_enqueue_style( 'flipfield-filters-admin', FLIPFIELD_FILTERS_URL . 'assets/admin.css', array( 'flipfield-filters-palette' ), FLIPFIELD_FILTERS_VERSION );
		wp_enqueue_script( 'flipfield-filters-admin', FLIPFIELD_FILTERS_URL . 'assets/admin.js', array(), FLIPFIELD_FILTERS_VERSION, true );
		wp_enqueue_script( 'flipfield-filters-tabs', FLIPFIELD_FILTERS_URL . 'assets/tabs.js', array(), FLIPFIELD_FILTERS_VERSION, true );
	}

	/**
	 * @param string   $page_title Second line of the brand block.
	 * @param callable $actions    Echoes the header's action buttons.
	 * @param string   $pro_anchor Id of a section of this page about the PRO version: the button goes there instead.
	 */
	public static function render_header( string $page_title, callable $actions, string $pro_anchor = '' ): void {
		?>
		<div class="flipfield_filters-shell__header">
			<h1 class="flipfield_filters-shell__brand">
				<?php echo wp_kses( self::read_svg( FLIPFIELD_FILTERS_PATH . 'includes/images/flipfield-icon.svg' ), self::svg_tags_allowed() ); ?>
				<div>
					<div class="flipfield_filters-title__plugin"><?php echo esc_html( apply_filters( 'flipfield_filters_plugin_title', __( 'Flipfield Filters', 'flipfield-filters' ) ) ); ?></div>
					<div class="flipfield_filters-title__page"><?php echo esc_html( $page_title ); ?></div>
				</div>
			</h1>
			<div class="flipfield_filters-shell__header-actions">
				<?php call_user_func( $actions ); ?>
				<?php if ( apply_filters( 'flipfield_filters_show_upsell', true ) ) : ?>
					<?php if ( '' !== $pro_anchor ) : ?>
						<a href="#<?php echo esc_attr( $pro_anchor ); ?>" class="flipfield_filters-buy"><?php esc_html_e( 'PRO version', 'flipfield-filters' ); ?></a>
					<?php else : ?>
						<a href="<?php echo esc_url( FLIPFIELD_FILTERS_PRO_URL ); ?>" target="_blank" rel="noopener noreferrer" class="flipfield_filters-buy"><?php esc_html_e( 'PRO version', 'flipfield-filters' ); ?></a>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * One button per tab; sections are matched by data-tab (see assets/tabs.js).
	 *
	 * @param array<string,string> $tabs Tab id => label.
	 */
	public static function render_tabs( array $tabs ): void {
		$first = (string) array_key_first( $tabs );
		?>
		<div class="flipfield_filters-tabs" role="tablist">
			<?php foreach ( $tabs as $tab_id => $tab_label ) : ?>
				<button type="button" class="flipfield_filters-tabs__item<?php echo $first === $tab_id ? ' is-active' : ''; ?>" data-tab="<?php echo esc_attr( $tab_id ); ?>" role="tab" aria-selected="<?php echo $first === $tab_id ? 'true' : 'false'; ?>">
					<?php
					$icon_path = FLIPFIELD_FILTERS_PATH . 'assets/icons/tabs/' . sanitize_file_name( $tab_id ) . '.svg';
					// Tabs added by an extension ship their own icon through this filter.
					$icon = file_exists( $icon_path ) ? self::read_svg( $icon_path ) : apply_filters( 'flipfield_filters_tab_icon', '', $tab_id );
					echo wp_kses( $icon, self::svg_tags_allowed() );
					?>
					<span><?php echo esc_html( $tab_label ); ?></span>
				</button>
			<?php endforeach; ?>
		</div>
		<?php
	}

	public static function render_toast( string $type, string $message ): void {
		?>
		<div class="flipfield_filters-toast flipfield_filters-toast--<?php echo esc_attr( $type ); ?>" role="status">
			<p><?php echo esc_html( $message ); ?></p>
			<button type="button" class="flipfield_filters-toast__close" aria-label="<?php esc_attr_e( 'Dismiss', 'flipfield-filters' ); ?>">&#x2715;</button>
		</div>
		<?php
	}

	public static function settings_icon(): string {
		return self::read_svg( FLIPFIELD_FILTERS_PATH . 'includes/images/settings.svg' );
	}

	public static function read_svg( string $path ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file, not a remote request.
		$svg = file_exists( $path ) ? file_get_contents( $path ) : '';
		return is_string( $svg ) ? $svg : '';
	}

	public static function svg_tags_allowed(): array {
		$common = array( 'class' => true, 'fill' => true, 'fill-rule' => true, 'clip-rule' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'opacity' => true, 'transform' => true );
		return array(
			'svg'      => array_merge( $common, array( 'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'aria-hidden' => true, 'focusable' => true, 'role' => true ) ),
			'g'        => $common,
			'path'     => array_merge( $common, array( 'd' => true ) ),
			'rect'     => array_merge( $common, array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ) ),
			'circle'   => array_merge( $common, array( 'cx' => true, 'cy' => true, 'r' => true ) ),
			'line'     => array_merge( $common, array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ) ),
			'polyline' => array_merge( $common, array( 'points' => true ) ),
			'polygon'  => array_merge( $common, array( 'points' => true ) ),
		);
	}
}
