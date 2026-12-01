<?php
/**
 * Page links (inner markup of the pagination nav). Override in {your-theme}/flipfield-filters/parts/pagination.php.
 *
 * @var array $args { links (see Renderer::pagination_view()), jump (see Renderer::page_jump_view(), empty when every page has its link) }
 */

defined( 'ABSPATH' ) || exit;

foreach ( $args['links'] as $flipfield_filters_link ) :
	if ( 'dots' === $flipfield_filters_link['type'] ) : ?>
		<span class="page-numbers dots"><?php echo esc_html( $flipfield_filters_link['label'] ); ?></span>
	<?php elseif ( $flipfield_filters_link['current'] ) : ?>
		<span class="page-numbers current" aria-current="page"><?php echo esc_html( $flipfield_filters_link['label'] ); ?></span>
	<?php else : ?>
		<a class="page-numbers <?php echo esc_attr( $flipfield_filters_link['type'] ); ?>" href="<?php echo esc_url( $flipfield_filters_link['url'] ); ?>" data-page="<?php echo esc_attr( (string) $flipfield_filters_link['page'] ); ?>"><?php echo esc_html( $flipfield_filters_link['label'] ); ?></a>
	<?php endif;
endforeach;

if ( ! empty( $args['jump'] ) ) :
	$flipfield_filters_jump = $args['jump']; ?>
	<form class="flipfield_filters-pagination__jump" method="get" action="<?php echo esc_url( $flipfield_filters_jump['action'] ); ?>" data-flipfield-filters-page-jump>
		<?php foreach ( $flipfield_filters_jump['hidden'] as $flipfield_filters_key => $flipfield_filters_value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $flipfield_filters_key ); ?>" value="<?php echo esc_attr( $flipfield_filters_value ); ?>">
		<?php endforeach; ?>
		<label class="flipfield_filters-pagination__jump-label">
			<span><?php echo esc_html_x( 'Page', 'go to page field', 'flipfield-filters' ); ?></span>
			<input type="number" class="page-numbers" name="<?php echo esc_attr( $flipfield_filters_jump['param'] ); ?>" min="1" max="<?php echo esc_attr( (string) $flipfield_filters_jump['total'] ); ?>" step="1" inputmode="numeric" required>
		</label>
		<button type="submit" class="flipfield_filters-pagination__go" aria-label="<?php esc_attr_e( 'Go to page', 'flipfield-filters' ); ?>"><?php echo esc_html_x( 'Go', 'go to page button', 'flipfield-filters' ); ?></button>
	</form>
<?php endif;
