<?php
defined( 'ABSPATH' ) || exit;

// Written by hand (no build step): the editor script uses the wp.* globals directly.
return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
	'version'      => FLIPFIELD_FILTERS_VERSION,
);
