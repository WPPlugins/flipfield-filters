<?php
/**
 * "Load more" button (inner markup of the pagination nav). Override in {your-theme}/flipfield-filters/parts/load-more.php.
 * Keep data-page and data-append: the script fetches that page and adds its items below. Without the script,
 * the link loads a page showing every item up to that page.
 *
 * @var array $args { url, page (next page number), remaining (items not shown yet) }
 */

defined( 'ABSPATH' ) || exit;
?>
<a class="flipfield_filters-button flipfield_filters-load-more" href="<?php echo esc_url( $args['url'] ); ?>" data-page="<?php echo esc_attr( (string) $args['page'] ); ?>" data-append>
	<?php esc_html_e( 'Load more', 'flipfield-filters' ); ?>
	<small class="flipfield_filters-load-more__count"><?php echo esc_html( Flipfield_Filters\Renderer::format_count( (int) $args['remaining'] ) ); ?></small>
</a>
