<?php
/**
 * Removes grids and settings on "Delete", only when the admin opted in (Settings → Flipfield Filters).
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( get_option( 'flipfield_filters_delete_data', false ) ) {
	delete_option( 'flipfield_filters_grids' );
	delete_option( 'flipfield_filters_delete_data' );
	delete_option( 'flipfield_filters_styles_everywhere' );
	delete_option( 'flipfield_filters_grid_roles' );
}
