<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * What the PRO version adds, said where it helps, on this plugin's own screens only: a line under "Content type" when
 * the site has a plugin whose content the PRO reads, with Elementor how to place a grid in it today and the PRO's
 * widget, and a short list at the foot of "Your grids". Text and links, nothing locked; the PRO turns all of it off
 * (flipfield_filters_show_upsell).
 */
class Pro_Notes {

	// The features' section, which the header's "PRO version" button of "Your grids" leads to.
	const ANCHOR = 'flipfield_filters-pro-features';

	private static function shown(): bool {
		return (bool) apply_filters( 'flipfield_filters_show_upsell', true );
	}

	/**
	 * The plugins on this site whose content only an extension reads (Grids::DEDICATED).
	 *
	 * @return string[]
	 */
	public static function detected(): array {
		$out = array();
		foreach ( Grids::DEDICATED as $post_type => $plugin ) {
			if ( post_type_exists( $post_type ) && '' !== Grids::needs_extension( $post_type ) ) {
				$out[ $plugin ] = $plugin;
			}
		}
		return array_values( $out );
	}

	private static function pro_link( string $text ): string {
		return '<a href="' . esc_url( FLIPFIELD_FILTERS_PRO_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $text ) . '</a>';
	}

	/** Under "Content type", for whoever looks for their products, events or courses there. */
	public static function render_type_line( string $post_type ): void {
		$detected = self::shown() ? self::detected() : array();
		if ( ! $detected || '' !== Grids::needs_extension( $post_type ) ) {
			return;
		}
		$text = sprintf(
			/* translators: 1: plugin names, e.g. "WooCommerce, LearnPress"; 2: link to the PRO version */
			_n( 'Detected: %1$s. Its own details (prices, dates…) are read by %2$s.', 'Detected: %1$s. Their own details (prices, dates…) are read by %2$s.', count( $detected ), 'flipfield-filters' ),
			esc_html( implode( ', ', $detected ) ),
			self::pro_link( __( 'Flipfield Filters PRO', 'flipfield-filters' ) )
		);
		echo '<p class="description flipfield_filters-pro-line">' . wp_kses( $text, array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ) ) ) . '</p>';
	}

	/** "Show your grids on your site", after the block, with Elementor active: its Shortcode widget, and the PRO's own. */
	public static function render_elementor(): void {
		if ( ! self::shown() || ! did_action( 'elementor/loaded' ) ) {
			return;
		}
		$text = sprintf(
			/* translators: %s: link to the PRO version */
			__( 'With Elementor, paste a grid\'s shortcode into its Shortcode widget. %s adds a "Flipfield grid" widget, with the grid\'s settings in Elementor\'s panel.', 'flipfield-filters' ),
			self::pro_link( __( 'Flipfield Filters PRO', 'flipfield-filters' ) )
		);
		?>
		<strong><?php esc_html_e( 'Elementor', 'flipfield-filters' ); ?></strong>
		<p><?php echo wp_kses( $text, array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ) ) ); ?></p>
		<?php
	}

	/** Foot of "Your grids": the PRO's features in a few words each. */
	public static function render_features(): void {
		if ( ! self::shown() ) {
			return;
		}
		$features = array(
			__( 'WooCommerce', 'flipfield-filters' )                 => __( 'Price, stock, sale, rating, featured and variations in stock as filters; the price, rating and "Add to cart" on cards; the grid on the Shop page.', 'flipfield-filters' ),
			__( 'Events and courses', 'flipfield-filters' )          => __( 'The Events Calendar (when, dates, venue, free), Tutor LMS and LearnPress (level, price, duration, rating, instructor), with their sorts and card details.', 'flipfield-filters' ),
			__( 'Comparison', 'flipfield-filters' )                  => __( 'Visitors pick items and see them side by side, full screen, one row per value, with their differences highlighted.', 'flipfield-filters' ),
			__( 'Item content', 'flipfield-filters' )                => __( 'What each card shows: any field, in any order, with its own format; prices shown large.', 'flipfield-filters' ),
			__( 'Sliders', 'flipfield-filters' )                     => __( 'Numbers, prices and dates picked with a two-handle slider.', 'flipfield-filters' ),
			__( 'Index', 'flipfield-filters' )                       => __( 'Counts from a single query, even with tens of thousands of items.', 'flipfield-filters' ),
			__( 'Search and saved searches', 'flipfield-filters' )   => __( 'The passage where the words were found under each result; visitors keep their searches and share them as links.', 'flipfield-filters' ),
			__( 'Quick view and favourites', 'flipfield-filters' )   => __( 'An item opened in a window without leaving the grid; a heart to keep it, and a filter to find it again.', 'flipfield-filters' ),
			__( 'Compact bar and drawer', 'flipfield-filters' )      => __( 'Each filter behind a button; on phones, the filters in a side panel.', 'flipfield-filters' ),
			__( 'More fields', 'flipfield-filters' )                 => __( 'ACF relationship, post object, user, group, repeater and colour picker fields as filters.', 'flipfield-filters' ),
			__( 'Elementor widget', 'flipfield-filters' )            => __( 'A grid placed from Elementor\'s panel, with its settings in the editor.', 'flipfield-filters' ),
			__( 'Colours and dark mode', 'flipfield-filters' )       => __( 'Your own colours, or your theme\'s, for each grid\'s filters and items, with a dark version for dark sites; a dark interface for these screens.', 'flipfield-filters' ),
			__( 'Galleries and masonry', 'flipfield-filters' )       => __( 'Several pictures in a card; images in their own proportions.', 'flipfield-filters' ),
			__( 'Animations', 'flipfield-filters' )                  => __( 'Presets for how items enter, leave and move, with a live preview.', 'flipfield-filters' ),
			__( 'Calendar date', 'flipfield-filters' )               => __( 'An event\'s or a field\'s date as a small calendar on the picture.', 'flipfield-filters' ),
			__( 'Shop and Agenda starters', 'flipfield-filters' )    => __( 'New grids set up for products or events in one click.', 'flipfield-filters' ),
			__( 'Import / Export', 'flipfield-filters' )             => __( 'Grids moved from one site to another in a file.', 'flipfield-filters' ),
		);
		?>
		<div class="flipfield_filters-section" id="<?php echo esc_attr( self::ANCHOR ); ?>">
			<h2 class="flipfield_filters-section-title"><?php esc_html_e( 'What the PRO version adds', 'flipfield-filters' ); ?></h2>
			<ul class="flipfield_filters-pro-features">
				<?php foreach ( $features as $title => $text ) : ?>
					<li><strong><?php echo esc_html( $title ); ?></strong> <?php echo esc_html( $text ); ?></li>
				<?php endforeach; ?>
			</ul>
			<a href="<?php echo esc_url( FLIPFIELD_FILTERS_PRO_URL ); ?>" target="_blank" rel="noopener noreferrer" class="flipfield_filters-buy"><?php esc_html_e( 'PRO version', 'flipfield-filters' ); ?></a>
		</div>
		<?php
	}
}
