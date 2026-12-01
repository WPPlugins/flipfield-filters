<?php
/**
 * Front-end and editor-preview output of the Flipfield grid block.
 *
 * @var array $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

$flipfield_filters_slug = sanitize_key( (string) ( $attributes['grid'] ?? '' ) );
if ( '' === $flipfield_filters_slug ) {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core escapes the attributes it builds. ?>>
	<?php echo Flipfield_Filters\Renderer::render( $flipfield_filters_slug ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- templates escape their own output. ?>
</div>
