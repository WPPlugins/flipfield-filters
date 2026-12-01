<?php
/**
 * Result count. Override in {your-theme}/flipfield-filters/parts/count.php.
 *
 * @var array $args { total (int) }
 */

defined( 'ABSPATH' ) || exit;

echo esc_html( sprintf(
	/* translators: %s: number of results */
	_n( '%s result', '%s results', $args['total'], 'flipfield-filters' ),
	number_format_i18n( $args['total'] )
) );
