<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * The "Flipfield grid" block: picks a grid in the editor, rendered by PHP (blocks/grid/render.php).
 */
class Block {

	const NAME = 'flipfield-filters/grid';

	public function __construct() {
		add_action( 'init', array( $this, 'register' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'editor_data' ) );
	}

	public function register(): void {
		register_block_type( FLIPFIELD_FILTERS_PATH . 'blocks/grid' );
	}

	// The grid list the block's dropdown offers, handed to the editor script before it runs.
	public function editor_data(): void {
		$handle = generate_block_asset_handle( self::NAME, 'editorScript' );
		$grids  = array();
		foreach ( Grids::get_all() as $slug => $grid ) {
			$grids[] = array( 'value' => $slug, 'label' => $grid['label'] );
		}
		wp_add_inline_script( $handle, 'window.flipfieldFiltersBlock = ' . wp_json_encode( array(
			'grids'    => $grids,
			'adminUrl' => admin_url( 'admin.php?page=' . Admin_UI::MENU_SLUG ),
		) ) . ';', 'before' );
		wp_set_script_translations( $handle, 'flipfield-filters' );
	}
}
