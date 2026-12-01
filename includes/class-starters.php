<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * Starting points for a new grid ("Start from", Content tab): settings that suit a kind of page, and filters picked
 * among what the content type offers. Applied once, as the grid is created; everything stays editable afterwards.
 */
class Starters {

	const BLANK = '';
	// Most filters a starter adds: enough to show the idea, few enough to stay readable.
	const MAX_FILTERS = 5;

	/**
	 * Starter id => { label, description, picture (top or left: where its filters go) }.
	 *
	 * @return array<string,array{label:string,description:string,picture:string}>
	 */
	public static function all(): array {
		return (array) apply_filters( 'flipfield_filters_starters', array(
			self::BLANK  => array(
				'label'       => __( 'Blank', 'flipfield-filters' ),
				'description' => __( 'The default settings; you add the filters.', 'flipfield-filters' ),
				'picture'     => 'blank',
			),
			'portfolio'  => array(
				'label'       => __( 'Portfolio', 'flipfield-filters' ),
				'description' => __( 'Pictures first: square cards, categories above, "Load more".', 'flipfield-filters' ),
				'picture'     => 'top',
			),
			'directory'  => array(
				'label'       => __( 'Directory', 'flipfield-filters' ),
				'description' => __( 'A search and the fields in a sidebar, cards with their picture beside the text.', 'flipfield-filters' ),
				'picture'     => 'left',
			),
		) );
	}

	/** The new grid's settings with a starter's applied, before they are validated (Grids::save()). */
	public static function apply( array $config, string $starter ): array {
		$post_type = (string) ( $config['source']['post_type'] ?? '' );
		if ( self::BLANK === $starter || '' === $post_type || ! isset( self::all()[ $starter ] ) ) {
			return $config;
		}
		$sources = Filter_Types::sources_for( $post_type );
		switch ( $starter ) {
			case 'portfolio':
				$config['filters'] = self::pick( $sources, array( 'taxonomy' => 2 ) );
				$config['layout']  = array_merge( $config['layout'] ?? array(), array( 'filters_position' => 'top' ) );
				$config['item']    = array_merge( $config['item'] ?? array(), array( 'template' => 'classic', 'ratio' => 'square', 'show_labels' => '' ) );
				$config['paging']  = array( 'mode' => 'load_more' );
				break;
			case 'directory':
				// The search through the fields too, where there are any.
				$search            = isset( $sources['search']['sources'][ Filters\Filter_Search::FIELDS_TOO ] ) ? Filters\Filter_Search::FIELDS_TOO : Filters\Filter_Search::FIELD;
				$config['filters'] = array_merge(
					array( array( 'source' => 'search:' . $search ) ),
					self::pick( $sources, array( 'taxonomy' => 2, 'acf_choice' => 2, 'acf_boolean' => 1 ) )
				);
				$config['layout']  = array_merge( $config['layout'] ?? array(), array( 'filters_position' => 'left', 'sticky' => '1', 'active_chips' => '1' ) );
				$config['item']    = array_merge( $config['item'] ?? array(), array( 'template' => 'horizontal', 'ratio' => 'square', 'show_labels' => '1' ) );
				break;
		}
		$config['filters'] = self::number( $config['filters'] ?? array() );
		return (array) apply_filters( 'flipfield_filters_starter_config', $config, $starter, $sources );
	}

	/** Each new filter row its id now (f1, f2…), so what refers to the filters can be set up with them. */
	public static function number( array $rows ): array {
		$rows = array_values( $rows );
		foreach ( $rows as $index => $row ) {
			$rows[ $index ]['id'] = $row['id'] ?? 'f' . ( $index + 1 );
		}
		return $rows;
	}

	/**
	 * Filter rows from the first sources of some types, in the order asked, as the grid form would send them.
	 *
	 * @param array<string,int> $wanted Filter type id => how many of its sources.
	 */
	public static function pick( array $sources, array $wanted ): array {
		$rows = array();
		foreach ( $wanted as $type => $count ) {
			foreach ( array_slice( array_keys( $sources[ $type ]['sources'] ?? array() ), 0, $count ) as $field ) {
				if ( count( $rows ) < self::MAX_FILTERS ) {
					$rows[] = array( 'source' => $type . ':' . $field, 'counts' => '1' );
				}
			}
		}
		return $rows;
	}
}
