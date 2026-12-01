<?php
/**
 * The values picked, above the results: one chip each, which removes it, then "Clear all".
 * Override in {your-theme}/flipfield-filters/parts/active-filters.php; keep the links' href: the script follows them.
 *
 * @var array $args { chips (array of { name, html, url }, see Renderer::active_view()), reset_url (string) }
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $args['chips'] ) ) {
	return;
}
?>
<ul class="flipfield_filters-active__list" aria-label="<?php esc_attr_e( 'Active filters', 'flipfield-filters' ); ?>">
	<?php foreach ( $args['chips'] as $flipfield_filters_chip ) : ?>
		<li>
			<?php /* translators: %s: filter name */ ?>
			<a class="flipfield_filters-active__chip" href="<?php echo esc_url( $flipfield_filters_chip['url'] ); ?>" title="<?php echo esc_attr( sprintf( __( 'Remove this %s filter', 'flipfield-filters' ), $flipfield_filters_chip['name'] ) ); ?>">
				<?php echo wp_kses_post( $flipfield_filters_chip['html'] ); ?>
				<span class="flipfield_filters-active__remove" aria-hidden="true">×</span>
			</a>
		</li>
	<?php endforeach; ?>
	<?php if ( count( $args['chips'] ) > 1 ) : ?>
		<li><a class="flipfield_filters-active__clear" href="<?php echo esc_url( $args['reset_url'] ); ?>"><?php esc_html_e( 'Clear all', 'flipfield-filters' ); ?></a></li>
	<?php endif; ?>
</ul>
