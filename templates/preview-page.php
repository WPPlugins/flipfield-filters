<?php
/**
 * The "Full preview" page: one grid alone, with the site's styles but none of the theme's header or footer.
 * Override in {your-theme}/flipfield-filters/preview-page.php.
 *
 * @var array $args { html (string, the rendered grid) }
 */

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'flipfield_filters-preview-page' ); ?>>
	<?php wp_body_open(); ?>
	<main class="flipfield_filters-preview-page__main">
		<?php echo $args['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the grid's templates escape their own output. ?>
	</main>
	<?php wp_footer(); ?>
</body>
</html>
