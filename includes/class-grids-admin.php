<?php
namespace Flipfield_Filters;

defined( 'ABSPATH' ) || exit;

/**
 * "Your grids" list (cards) and the tabbed Add/Edit grid form.
 */
class Grids_Admin {

	const NONCE_ACTION        = 'flipfield_filters_save_grid';
	const DELETE_NONCE_ACTION = 'flipfield_filters_delete_grid_';
	// Pages switch in the browser (admin.js), so the search still finds a grid on any page.
	const CARDS_PER_PAGE = 9;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 5 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_flipfield_filters_save_grid', array( $this, 'handle_save' ) );
		add_action( 'admin_post_flipfield_filters_delete_grid', array( $this, 'handle_delete' ) );
	}

	// No position argument: WP.org review asks plugins not to compete with core menu items.
	public function register_menu(): void {
		add_menu_page(
			__( 'Flipfield Filters', 'flipfield-filters' ),
			__( 'Flipfield Filters', 'flipfield-filters' ),
			Settings::CAP_GRIDS,
			Admin_UI::MENU_SLUG,
			array( $this, 'render' ),
			// Base64 data URI so WP scales it like a dashicon and recolours it to the admin colour scheme (svg-painter).
			'data:image/svg+xml;base64,' . base64_encode( Admin_UI::read_svg( FLIPFIELD_FILTERS_PATH . 'includes/images/menu-icon.svg' ) )
		);
	}

	public function enqueue_assets( string $hook ): void {
		if ( 'toplevel_page_' . Admin_UI::MENU_SLUG !== $hook ) {
			return;
		}
		Admin_UI::enqueue_base_assets();
		wp_enqueue_script( 'flipfield-filters-filters-admin', FLIPFIELD_FILTERS_URL . 'assets/filters-admin.js', array(), FLIPFIELD_FILTERS_VERSION, true );
		// The Items tab's preview is drawn by the real front-end stylesheet.
		wp_enqueue_style( 'flipfield-filters-frontend' );
		wp_enqueue_script( 'flipfield-filters-layout-preview', FLIPFIELD_FILTERS_URL . 'assets/layout-preview.js', array(), FLIPFIELD_FILTERS_VERSION, true );
		wp_enqueue_script( 'flipfield-filters-preview-modal', FLIPFIELD_FILTERS_URL . 'assets/preview-modal.js', array(), FLIPFIELD_FILTERS_VERSION, true );
		wp_enqueue_script( 'flipfield-filters-filters-preview', FLIPFIELD_FILTERS_URL . 'assets/filters-preview.js', array(), FLIPFIELD_FILTERS_VERSION, true );
		do_action( 'flipfield_filters_grid_admin_assets' );
	}

	public function render(): void {
		if ( ! current_user_can( Settings::CAP_GRIDS ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view routing.
		$editing = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : '';
		$is_new  = isset( $_GET['new'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		echo '<div class="wrap flipfield_filters-wrap">';
		if ( '' !== $editing || $is_new ) {
			$this->render_form( $editing );
		} else {
			$this->render_list();
		}
		echo '</div>';
	}

	private function list_url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . Admin_UI::MENU_SLUG ) );
	}

	private function render_list(): void {
		$grids      = Grids::get_all();
		$post_types = Grids::available_post_types();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view flag.
		if ( isset( $_GET['deleted'] ) ) {
			Admin_UI::render_toast( 'success', __( 'Grid deleted.', 'flipfield-filters' ) );
		}
		?>
		<div class="flipfield_filters-shell">
			<?php
			Admin_UI::render_header( __( 'Your grids', 'flipfield-filters' ), function () {
				?>
				<a href="<?php echo esc_url( $this->list_url( array( 'new' => 1 ) ) ); ?>" class="button button-primary"><?php esc_html_e( 'Add a grid', 'flipfield-filters' ); ?></a>
				<?php // The settings stay with administrators, even for the roles given the grids. ?>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<a href="<?php echo esc_url( admin_url( 'options-general.php?page=' . Admin_UI::SETTINGS_SLUG ) ); ?>" class="button button-secondary flipfield_filters-btn-settings">
						<?php esc_html_e( 'General settings', 'flipfield-filters' ); ?>
						<?php echo wp_kses( Admin_UI::settings_icon(), Admin_UI::svg_tags_allowed() ); ?>
					</a>
				<?php endif; ?>
				<?php
			}, Pro_Notes::ANCHOR );
			?>
			<?php $this->render_preview_modal(); ?>
			<div class="flipfield_filters-shell__body">
				<?php if ( empty( $grids ) ) : ?>
					<div class="flipfield_filters-section">
						<p><?php esc_html_e( 'No grid yet. A grid displays the items of one content type, with filters your visitors can combine.', 'flipfield-filters' ); ?></p>
						<p><a href="<?php echo esc_url( $this->list_url( array( 'new' => 1 ) ) ); ?>" class="button button-primary"><?php esc_html_e( 'Create your first grid', 'flipfield-filters' ); ?></a></p>
					</div>
				<?php else : ?>
					<?php if ( count( $grids ) > 1 ) : ?>
						<div class="flipfield_filters-grids-search">
							<span class="flipfield_filters-grids-search__icon" aria-hidden="true">
								<?php echo wp_kses( Admin_UI::read_svg( FLIPFIELD_FILTERS_PATH . 'includes/images/search.svg' ), Admin_UI::svg_tags_allowed() ); ?>
							</span>
							<input type="search" class="flipfield_filters-grids-search__input" placeholder="<?php esc_attr_e( 'Search a grid by name…', 'flipfield-filters' ); ?>" aria-label="<?php esc_attr_e( 'Search a grid by name…', 'flipfield-filters' ); ?>" autocomplete="off" />
							<button type="button" class="flipfield_filters-grids-search__clear" aria-label="<?php esc_attr_e( 'Clear search', 'flipfield-filters' ); ?>" title="<?php esc_attr_e( 'Clear search', 'flipfield-filters' ); ?>" hidden>
								<svg viewBox="0 0 20 20" width="11" height="11" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M5 5l10 10M15 5L5 15"/></svg>
							</button>
						</div>
						<p class="flipfield_filters-grids-search__empty" hidden><?php esc_html_e( 'No grid matches your search.', 'flipfield-filters' ); ?></p>
					<?php endif; ?>
					<div class="flipfield_filters-cards">
						<?php
						$flipfield_filters_i = 0;
						foreach ( $grids as $slug => $config ) {
							$this->render_card( $slug, $config, $post_types, (int) floor( $flipfield_filters_i / self::CARDS_PER_PAGE ) + 1 );
							++$flipfield_filters_i;
						}
						?>
					</div>
					<?php $this->render_pagination( (int) ceil( count( $grids ) / self::CARDS_PER_PAGE ) ); ?>
				<?php endif; ?>
				<?php $this->render_howto(); ?>
				<?php Pro_Notes::render_features(); ?>
			</div>
		</div>
		<?php
	}

	/** A grid of a content type only an extension reads (Grids::DEDICATED): what it shows here, and where the rest is. */
	private function render_needs_extension( string $post_type, string $class ): void {
		$plugin = Grids::needs_extension( $post_type );
		if ( '' === $plugin ) {
			return;
		}
		$link = '<a href="' . esc_url( FLIPFIELD_FILTERS_PRO_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Flipfield Filters PRO', 'flipfield-filters' ) . '</a>';
		$text = 'description' === $class
			/* translators: 1: plugin name, e.g. WooCommerce; 2: link to the PRO version */
			? __( 'Its %1$s details (prices, dates…) need %2$s; here, the items show with their taxonomies and fields only.', 'flipfield-filters' )
			/* translators: 1: plugin name, e.g. WooCommerce; 2: link to the PRO version */
			: __( '%1$s details need %2$s', 'flipfield-filters' );
		// On the card, a warning sign in front: there it sits among the grid's figures and would go unseen.
		$icon = 'description' === $class ? '' : Admin_UI::read_svg( FLIPFIELD_FILTERS_PATH . 'includes/images/warning.svg' );
		echo '<p class="' . esc_attr( $class ) . '">' . wp_kses( $icon, Admin_UI::svg_tags_allowed() ) . '<span>' . wp_kses( sprintf( $text, esc_html( $plugin ), $link ), array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ) ) ) . '</span></p>';
	}

	private function render_preview_button( string $slug, array $config ): void {
		?>
		<?php // A lighter action than Edit beside it: no frame, the eye in front. ?>
		<button type="button" class="flipfield_filters-preview-btn" data-flipfield-filters-full-preview="<?php echo esc_url( Preview::url( $slug ) ); ?>" data-name="<?php echo esc_attr( $config['label'] ); ?>">
			<?php echo wp_kses( Admin_UI::read_svg( FLIPFIELD_FILTERS_PATH . 'includes/images/eye.svg' ), Admin_UI::svg_tags_allowed() ); ?>
			<?php esc_html_e( 'Full preview', 'flipfield-filters' ); ?>
		</button>
		<?php
	}

	/** The popup the "Full preview" buttons open (preview-modal.js), once per screen. */
	private function render_preview_modal(): void {
		?>
		<dialog class="flipfield_filters-preview-modal" data-flipfield-filters-preview-modal aria-labelledby="flipfield_filters-preview-title">
			<div class="flipfield_filters-preview-modal__bar">
				<div class="flipfield_filters-preview-modal__titles">
					<strong id="flipfield_filters-preview-title" data-title></strong>
					<span class="flipfield_filters-preview-modal__note"><?php esc_html_e( 'As saved, the way visitors see it', 'flipfield-filters' ); ?></span>
				</div>
				<button type="button" class="flipfield_filters-icon-btn" data-close aria-label="<?php esc_attr_e( 'Close the preview', 'flipfield-filters' ); ?>">&#x2715;</button>
			</div>
			<iframe class="flipfield_filters-preview-modal__frame" title="<?php esc_attr_e( 'Grid preview', 'flipfield-filters' ); ?>"></iframe>
		</dialog>
		<?php
	}

	/** Page buttons for the cards (admin.js switches them); none for a single page. */
	private function render_pagination( int $total_pages ): void {
		if ( $total_pages <= 1 ) {
			return;
		}
		// Hides the cards of page 2 on before admin.js runs, so they don't flash in first.
		wp_add_inline_script(
			'flipfield-filters-admin',
			"document.querySelectorAll( '.flipfield_filters-card' ).forEach( function ( card ) {\n" .
			"\tif ( '1' !== card.dataset.page ) card.hidden = true;\n" .
			'} );',
			'before'
		);
		?>
		<nav class="flipfield_filters-grids-pagination" aria-label="<?php esc_attr_e( 'Grids pagination', 'flipfield-filters' ); ?>">
			<button type="button" class="flipfield_filters-grids-pagination__prev button button-secondary" disabled><?php esc_html_e( '‹ Previous', 'flipfield-filters' ); ?></button>
			<span class="flipfield_filters-grids-pagination__pages">
				<?php for ( $p = 1; $p <= $total_pages; $p++ ) : ?>
					<button type="button" class="flipfield_filters-grids-pagination__page<?php echo 1 === $p ? ' is-current' : ''; ?>" data-page="<?php echo esc_attr( (string) $p ); ?>"><?php echo esc_html( (string) $p ); ?></button>
				<?php endfor; ?>
			</span>
			<button type="button" class="flipfield_filters-grids-pagination__next button button-secondary"><?php esc_html_e( 'Next ›', 'flipfield-filters' ); ?></button>
		</nav>
		<?php
	}

	private function render_card( string $slug, array $config, array $post_types, int $page = 1 ): void {
		$post_type  = $config['source']['post_type'];
		$type_label = $post_types[ $post_type ] ?? __( 'No content type', 'flipfield-filters' );
		$count      = $post_type ? (int) ( wp_count_posts( $post_type )->publish ?? 0 ) : 0;
		$edit_url   = $this->list_url( array( 'edit' => $slug ) );
		$origin     = $post_type ? Post_Type_Origins::origin( $post_type ) : '';
		$filters    = count( $config['filters'] ?? array() );
		$facts      = array(
			/* translators: %s: number of published items */
			sprintf( _n( '%s item', '%s items', $count, 'flipfield-filters' ), '<strong>' . number_format_i18n( $count ) . '</strong>' ),
			/* translators: %s: items shown per page */
			sprintf( __( '%s per page', 'flipfield-filters' ), '<strong>' . number_format_i18n( $config['source']['per_page'] ) . '</strong>' ),
			/* translators: %s: number of filters */
			sprintf( _n( '%s filter', '%s filters', $filters, 'flipfield-filters' ), '<strong>' . number_format_i18n( $filters ) . '</strong>' ),
		);
		?>
		<div class="flipfield_filters-card" data-page="<?php echo esc_attr( (string) $page ); ?>">
			<div class="flipfield_filters-card__header">
				<div class="flipfield_filters-card__titles">
					<a class="flipfield_filters-card__name" href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $config['label'] ); ?></a>
					<span class="flipfield_filters-card__type">
						<?php echo esc_html( $type_label ); ?>
						<?php if ( '' !== $origin ) : ?>
							<small class="flipfield_filters-card__origin">(<?php echo esc_html( $origin ); ?>)</small>
						<?php endif; ?>
					</span>
					<?php $this->render_needs_extension( $post_type, 'flipfield_filters-card__needs' ); ?>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-flipfield-filters-confirm="<?php echo esc_attr( sprintf( /* translators: %s: grid name */ __( 'Delete the grid "%s"? Your content itself is not affected.', 'flipfield-filters' ), $config['label'] ) ); ?>">
					<?php wp_nonce_field( self::DELETE_NONCE_ACTION . $slug ); ?>
					<input type="hidden" name="action" value="flipfield_filters_delete_grid" />
					<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
					<button type="submit" class="flipfield_filters-delete-btn" aria-label="<?php esc_attr_e( 'Delete', 'flipfield-filters' ); ?>" title="<?php esc_attr_e( 'Delete', 'flipfield-filters' ); ?>">
						<?php echo wp_kses( Admin_UI::read_svg( FLIPFIELD_FILTERS_PATH . 'includes/images/trash.svg' ), Admin_UI::svg_tags_allowed() ); ?>
					</button>
				</form>
			</div>
			<p class="flipfield_filters-card__facts"><?php echo wp_kses( '<span>' . implode( '</span><span aria-hidden="true">·</span><span>', $facts ) . '</span>', array( 'strong' => array(), 'span' => array( 'aria-hidden' => true ) ) ); ?></p>
			<div class="flipfield_filters-card__shortcode flipfield_filters-shortcode-cell">
				<code class="flipfield_filters-card__code">[<?php echo esc_html( Frontend::SHORTCODE ); ?> grid="<?php echo esc_html( $slug ); ?>"]</code>
				<button type="button" class="flipfield_filters-copy-shortcode" aria-label="<?php esc_attr_e( 'Copy shortcode', 'flipfield-filters' ); ?>" title="<?php esc_attr_e( 'Copy shortcode', 'flipfield-filters' ); ?>">
					<svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="7" y="7" width="10" height="10" rx="1.5"/><path d="M4 13V4.5A1.5 1.5 0 0 1 5.5 3H13"/></svg>
				</button>
			</div>
			<div class="flipfield_filters-card__actions">
				<?php $this->render_preview_button( $slug, $config ); ?>
				<a href="<?php echo esc_url( $edit_url ); ?>" class="button button-secondary"><?php esc_html_e( 'Edit', 'flipfield-filters' ); ?></a>
			</div>
		</div>
		<?php
	}

	private function render_howto(): void {
		?>
		<div class="flipfield_filters-section">
			<h2 class="flipfield_filters-section-title"><?php esc_html_e( 'Show your grids on your site', 'flipfield-filters' ); ?></h2>
			<p><?php esc_html_e( 'Each grid above can be added anywhere on your site, whichever of these fits best:', 'flipfield-filters' ); ?></p>
			<div class="flipfield_filters-howto-cards">
				<div class="flipfield_filters-howto-card">
					<strong><?php esc_html_e( 'WordPress block', 'flipfield-filters' ); ?></strong>
					<?php // Looks like the block's own placeholder (blocks/grid/index.js), so readers recognise it in the editor. ?>
					<div class="flipfield_filters-howto-block-preview" aria-hidden="true">
						<?php echo wp_kses( Admin_UI::read_svg( FLIPFIELD_FILTERS_PATH . 'includes/images/block-icon.svg' ), Admin_UI::svg_tags_allowed() ); ?>
						<strong><?php esc_html_e( 'Flipfield grid', 'flipfield-filters' ); ?></strong>
					</div>
					<p><?php esc_html_e( 'Add the "Flipfield grid" block in the post/page editor, or in Appearance → Widgets for a sidebar or footer area, then pick a grid. Filters, layout and items follow the grid\'s own settings.', 'flipfield-filters' ); ?></p>
					<?php // Extensions add their own editors' way here (a page builder's widget). ?>
					<?php do_action( 'flipfield_filters_howto_block_card' ); ?>
					<?php Pro_Notes::render_elementor(); ?>
				</div>
				<div class="flipfield_filters-howto-card">
					<strong><?php esc_html_e( 'Shortcode', 'flipfield-filters' ); ?></strong>
					<p><?php esc_html_e( 'Copy a grid\'s shortcode with the button above and paste it into any post, page, or page builder\'s shortcode/text module — Elementor, Divi, and most others all support it. Optional settings, for this placement only:', 'flipfield-filters' ); ?></p>
					<?php $this->render_howto_shared_params(); ?>
					<pre><code>[flipfield_filters grid="…" per_page="6" style="minimal" position="left" filters="city,by"]</code></pre>
				</div>
				<div class="flipfield_filters-howto-card">
					<strong><?php esc_html_e( 'Theme template', 'flipfield-filters' ); ?></strong>
					<p>
						<?php
						/* translators: %s: the flipfield_filters_render() function name */
						printf( esc_html__( 'For developers: call %s directly from a theme template. Same optional settings, as array keys:', 'flipfield-filters' ), '<code>flipfield_filters_render()</code>' );
						?>
					</p>
					<?php $this->render_howto_shared_params(); ?>
					<?php
					// A flat string: inside <pre>, this file's own tab indentation would leak into the output.
					$example = "echo flipfield_filters_render( 'projects', array(\n"
						. "    'per_page' => 6,\n"
						. "    'style'    => 'minimal',\n"
						. "    'position' => 'left',\n"
						. "    'filters'  => 'city,by',\n"
						. ') );';
					?>
					<pre><code><?php echo esc_html( $example ); ?></code></pre>
					<p>
						<?php
						/* translators: 1: flipfield_filters_render_filters(), 2: flipfield_filters_render_results(), 3: readme.txt */
						printf( esc_html__( 'Filters and results in two places: %1$s and %2$s. Your own loop driven by a grid\'s filters, your own item templates: see %3$s.', 'flipfield-filters' ), '<code>flipfield_filters_render_filters()</code>', '<code>flipfield_filters_render_results()</code>', '<code>readme.txt</code>' );
						?>
					</p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Optional settings shared by the shortcode attributes and flipfield_filters_render()'s $args (identical keys).
	 * Printed once per card so each reads standalone.
	 */
	private function render_howto_shared_params(): void {
		?>
		<ul class="flipfield_filters-howto-card__params">
			<li><code>per_page</code> — <?php esc_html_e( 'items per page.', 'flipfield-filters' ); ?></li>
			<li><code>style</code> — <?php esc_html_e( 'item style: classic, horizontal, minimal, or one of your theme\'s; dark="yes" for its Dark option.', 'flipfield-filters' ); ?></li>
			<li><code>position</code> — <?php esc_html_e( 'filters on top, left or right.', 'flipfield-filters' ); ?></li>
			<li><code>filters</code> — <?php esc_html_e( 'which filters to show, by URL key (comma-separated), or none.', 'flipfield-filters' ); ?></li>
			<li><code>terms</code> — <?php esc_html_e( 'only items in these terms, e.g. category:news,events.', 'flipfield-filters' ); ?></li>
			<li><code>prefix</code> — <?php esc_html_e( 'for two grids on one page: each keeps its own URL params.', 'flipfield-filters' ); ?></li>
		</ul>
		<?php
	}

	private function render_form( string $slug ): void {
		$config = '' !== $slug ? Grids::get( $slug ) : null;
		if ( '' !== $slug && ! $config ) {
			wp_die( esc_html__( 'Unknown grid.', 'flipfield-filters' ) );
		}
		$config = $config ?: Grids::default_config();
		$is_new = '' === $slug;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view flags.
		if ( isset( $_GET['updated'] ) ) {
			Admin_UI::render_toast( 'success', __( 'Grid saved.', 'flipfield-filters' ) );
		} elseif ( ! $is_new && isset( $_GET['created'] ) ) {
			Admin_UI::render_toast( 'success', __( 'Grid created.', 'flipfield-filters' ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		/* translators: %s: grid name */
		$page_title = $is_new ? __( 'Add a grid', 'flipfield-filters' ) : sprintf( __( 'Grid settings — %s', 'flipfield-filters' ), $config['label'] );

		// Each tab id needs a matching section below (or one rendered on flipfield_filters_grid_tab_sections).
		$tabs = apply_filters( 'flipfield_filters_grid_tabs', array(
			'content' => __( 'Content', 'flipfield-filters' ),
			'filters' => __( 'Filters', 'flipfield-filters' ),
			'layout'  => __( 'Items', 'flipfield-filters' ),
		), $slug, $config );
		?>
		<div class="flipfield_filters-shell">
			<?php
			Admin_UI::render_header( $page_title, function () use ( $is_new, $slug, $config ) {
				if ( ! $is_new ) {
					$this->render_preview_button( $slug, $config );
				}
				?>
				<a href="<?php echo esc_url( $this->list_url() ); ?>" class="button button-secondary"><?php esc_html_e( 'Back to your grids', 'flipfield-filters' ); ?></a>
				<?php
			} );
			?>
			<?php $this->render_preview_modal(); ?>
			<div class="flipfield_filters-shell__body">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="flipfield_filters-grid-form" class="flipfield_filters-tabbed-form">
					<?php wp_nonce_field( self::NONCE_ACTION, 'flipfield_filters_nonce' ); ?>
					<input type="hidden" name="action" value="flipfield_filters_save_grid" />
					<input type="hidden" name="original_slug" value="<?php echo esc_attr( $slug ); ?>" />
					<input type="hidden" name="active_tab" value="<?php echo esc_attr( (string) array_key_first( $tabs ) ); ?>" />

					<?php if ( $is_new ) : ?>
						<?php // Created first, with what it needs; its settings come next, on the full screen, filled in by the starter. ?>
						<div class="flipfield_filters-section flipfield_filters-new-grid">
							<div class="flipfield_filters-content-head flipfield_filters-content-head--new">
								<?php $this->render_name_type_fields( $config ); ?>
							</div>
							<?php $this->render_starter_field(); ?>
						</div>
					<?php else : ?>
					<?php Admin_UI::render_tabs( $tabs ); ?>

					<div class="flipfield_filters-section" data-tab="content">
						<h2 class="flipfield_filters-section-title"><?php esc_html_e( 'Content', 'flipfield-filters' ); ?></h2>
						<?php $this->render_content_fields( $config, $slug ); ?>
					</div>

					<div class="flipfield_filters-section" data-tab="filters">
						<h2 class="flipfield_filters-section-title"><?php esc_html_e( 'Filters', 'flipfield-filters' ); ?></h2>
						<?php $this->render_filters_fields( $config ); ?>
					</div>

					<div class="flipfield_filters-section" data-tab="layout">
						<h2 class="flipfield_filters-section-title"><?php esc_html_e( 'Items', 'flipfield-filters' ); ?></h2>
						<?php $this->render_layout_fields( $slug, $config ); ?>
					</div>

					<?php do_action( 'flipfield_filters_grid_tab_sections', $slug, $config ); ?>
					<?php endif; ?>
				</form>
			</div>
			<div class="flipfield_filters-shell__footer">
				<div></div>
				<button type="submit" form="flipfield_filters-grid-form" id="flipfield_filters-save-btn" class="button button-primary">
					<?php $is_new ? esc_html_e( 'Create grid', 'flipfield-filters' ) : esc_html_e( 'Save Changes', 'flipfield-filters' ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	private function render_content_fields( array $config, string $slug ): void {
		$source = $config['source'];
		?>
		<?php // The four settings every grid needs, side by side; a narrow screen stacks them. ?>
		<div class="flipfield_filters-content-head">
			<?php $this->render_name_type_fields( $config ); ?>
			<div class="flipfield_filters-field">
				<label class="flipfield_filters-field__label" for="flipfield_filters-per-page"><?php esc_html_e( 'Items per page', 'flipfield-filters' ); ?></label>
				<input type="number" id="flipfield_filters-per-page" name="source[per_page]" min="1" max="<?php echo esc_attr( (string) Grids::MAX_PER_PAGE ); ?>"
					value="<?php echo esc_attr( (string) $source['per_page'] ); ?>" />
			</div>
			<div class="flipfield_filters-field">
				<label class="flipfield_filters-field__label" for="flipfield_filters-paging"><?php esc_html_e( 'Pagination', 'flipfield-filters' ); ?></label>
				<select id="flipfield_filters-paging" name="paging[mode]">
					<?php foreach ( Grids::paging_modes() as $mode => $mode_label ) : ?>
						<option value="<?php echo esc_attr( $mode ); ?>" <?php selected( $config['paging']['mode'] ?? 'numbers', $mode ); ?>><?php echo esc_html( $mode_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>
		<?php $this->render_archive_fields( $source, $slug ); ?>
		<?php $this->render_order_fields( $config ); ?>
		<?php // Extensions add settings of their own here (e.g. for a content type they know). ?>
		<?php do_action( 'flipfield_filters_after_content_fields', $config ); ?>
		<?php
	}

	/** The grid's name and content type: the two settings a grid is created with. */
	private function render_name_type_fields( array $config ): void {
		$source     = $config['source'];
		$post_types = Grids::offered_post_types( $source['post_type'] );
		?>
			<div class="flipfield_filters-field">
				<label class="flipfield_filters-field__label" for="flipfield_filters-label"><?php esc_html_e( 'Grid name', 'flipfield-filters' ); ?></label>
				<input type="text" id="flipfield_filters-label" name="label" required
					value="<?php echo esc_attr( $config['label'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Our projects', 'flipfield-filters' ); ?>" />
				<p class="description"><?php esc_html_e( 'Only shown in this admin.', 'flipfield-filters' ); ?></p>
			</div>
			<div class="flipfield_filters-field">
				<label class="flipfield_filters-field__label" for="flipfield_filters-post-type"><?php esc_html_e( 'Content type', 'flipfield-filters' ); ?></label>
				<select id="flipfield_filters-post-type" name="source[post_type]" required>
					<option value=""><?php esc_html_e( '— Choose —', 'flipfield-filters' ); ?></option>
					<?php foreach ( $post_types as $name => $label ) : ?>
						<option value="<?php echo esc_attr( $name ); ?>" <?php selected( $source['post_type'], $name ); ?>><?php echo esc_html( Post_Type_Origins::label( $name, $label ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php $this->render_needs_extension( $source['post_type'], 'description' ); ?>
				<?php Pro_Notes::render_type_line( $source['post_type'] ); ?>
				<?php // Extensions add a note on the picked content type here (e.g. a shop's own listing rules). ?>
				<?php do_action( 'flipfield_filters_after_post_type_field', $source['post_type'] ); ?>
			</div>
		<?php
	}

	/** A new grid only: the kind of page it starts as (Starters), applied as it is created. */
	private function render_starter_field(): void {
		?>
		<div class="flipfield_filters-field flipfield_filters-starter-field">
			<span class="flipfield_filters-field__label"><?php esc_html_e( 'Start from', 'flipfield-filters' ); ?></span>
			<p class="description"><?php esc_html_e( 'Settings and filters suited to a kind of page, picked among what the content type offers. Everything stays editable once the grid is created.', 'flipfield-filters' ); ?></p>
			<div class="flipfield_filters-style-picker flipfield_filters-starter-picker">
				<?php foreach ( Starters::all() as $starter => $info ) : ?>
					<label class="flipfield_filters-style-picker__option">
						<input type="radio" name="starter" value="<?php echo esc_attr( $starter ); ?>" <?php checked( Starters::BLANK, $starter ); ?> />
						<span class="flipfield_filters-style-picker__preview flipfield_filters-position-preview flipfield_filters-position-preview--<?php echo esc_attr( $info['picture'] ); ?>" aria-hidden="true">
							<span class="flipfield_filters-position-preview__bar"></span>
							<span class="flipfield_filters-position-preview__cells"><span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span></span>
						</span>
						<span class="flipfield_filters-style-picker__name"><?php echo esc_html( $info['label'] ); ?></span>
						<small class="flipfield_filters-starter-picker__note"><?php echo esc_html( $info['description'] ); ?></small>
					</label>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/** One switch per place the grid can stand in for the theme's list: the archive, the term pages. */
	private function render_archive_fields( array $source, string $slug ): void {
		$archive    = '' !== $source['post_type'] ? Archives::target_label( $source['post_type'] ) : '';
		$term_pages = '' !== $source['post_type'] ? Archives::term_taxonomies( $source['post_type'] ) : array();
		if ( '' === $archive && ! $term_pages ) {
			return;
		}
		$switches = array();
		if ( '' !== $archive ) {
			/* translators: %s: the archive, e.g. "the Shop page" or "the Projects archive", linked. */
			$switches['archive'] = sprintf( esc_html__( 'Show this grid on %s', 'flipfield-filters' ), '<a href="' . esc_url( Archives::target_url( $source['post_type'] ) ) . '" target="_blank" rel="noopener">' . esc_html( $archive ) . '</a>' );
		}
		if ( $term_pages ) {
			/* translators: %s: taxonomy names, e.g. "Product categories, Product tags". */
			$switches['archive_terms'] = sprintf( esc_html__( 'Show it on the pages of each term too (%s), narrowed to that term', 'flipfield-filters' ), esc_html( implode( ', ', $term_pages ) ) );
		}
		?>
		<div class="flipfield_filters-field flipfield_filters-content-box">
			<span class="flipfield_filters-field__label"><?php esc_html_e( 'Archive pages', 'flipfield-filters' ); ?></span>
			<p class="description"><?php esc_html_e( 'The grid takes the place of the theme\'s list and its pagination; the theme\'s header, title and footer stay.', 'flipfield-filters' ); ?></p>
			<?php foreach ( $switches as $key => $text ) : ?>
				<div class="flipfield_filters-content-box__switch">
					<?php // Sent unticked too, so switching off reaches the save. ?>
					<input type="hidden" name="source[<?php echo esc_attr( $key ); ?>]" value="0" />
					<label class="flipfield_filters-toggle-field">
						<span class="flipfield_filters-toggle">
							<input type="checkbox" class="flipfield_filters-toggle__input" name="source[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $source[ $key ] ) ); ?> />
							<span class="flipfield_filters-toggle__track"></span>
							<span class="flipfield_filters-toggle__thumb"></span>
						</span>
						<span><?php echo wp_kses( $text, array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ) ) ); ?></span>
					</label>
					<?php $owner = Archives::owner( $source['post_type'], $slug, $key ); ?>
					<?php if ( $owner ) : ?>
						<p class="description">
							<?php
							/* translators: %s: another grid's name. */
							printf( esc_html__( 'The grid "%s" shows there now: switching this one on replaces it.', 'flipfield-filters' ), esc_html( $owner['label'] ) );
							?>
						</p>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/** The default order, then the sorts offered to visitors, one row per field with its directions. */
	private function render_order_fields( array $config ): void {
		$source       = $config['source'];
		$default_sort = Sorts::default_id( $config );
		?>
		<div class="flipfield_filters-field flipfield_filters-content-box">
			<span class="flipfield_filters-field__label"><?php esc_html_e( 'Order', 'flipfield-filters' ); ?></span>
			<div class="flipfield_filters-order-default">
				<label for="flipfield_filters-default-sort"><?php esc_html_e( 'Default order', 'flipfield-filters' ); ?></label>
				<select id="flipfield_filters-default-sort" name="source[sort]" data-flipfield-filters-default-sort>
					<?php foreach ( Sorts::default_choices( $source['post_type'] ) as $sort_id => $sort ) : ?>
						<?php // A custom field sort only while ticked in the list below (filters-admin.js keeps it in step). ?>
						<?php $field_sort = 'meta' === $sort['key']; ?>
						<?php $offered = ! $field_sort || in_array( $sort_id, $config['sorts'] ?? array(), true ); ?>
						<option value="<?php echo esc_attr( $sort_id ); ?>" <?php selected( $default_sort, $sort_id ); ?><?php echo $field_sort ? ' data-field-sort' : ''; ?><?php echo $offered ? '' : ' hidden disabled'; ?>><?php echo esc_html( $sort['label'] . ( empty( $sort['origin'] ) ? '' : ' (' . $sort['origin'] . ')' ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'Before a visitor picks a sort. A custom field sort ticked below can be it too.', 'flipfield-filters' ); ?></p>
			</div>
			<?php if ( '' !== $source['post_type'] ) : ?>
				<div class="flipfield_filters-order-offered">
					<span class="flipfield_filters-order-offered__title"><?php esc_html_e( 'Sorting offered to visitors', 'flipfield-filters' ); ?></span>
					<p class="description"><?php esc_html_e( 'Ticked orders appear in a "Sort by" menu above the grid, after the default order. Leave all others unticked to hide the menu.', 'flipfield-filters' ); ?></p>
					<input type="hidden" name="sorts[]" value="" />
					<?php // The default order's box is ticked and fixed (a disabled box isn't sent): this sends it. ?>
					<input type="hidden" name="sorts[]" value="<?php echo esc_attr( $default_sort ); ?>" data-flipfield-filters-default-sort-value />
					<div class="flipfield_filters-checklist-actions">
						<button type="button" class="button-link flipfield_filters-btn-outline-sm" data-flipfield-filters-check="all" aria-controls="flipfield_filters-sorts"><?php esc_html_e( 'Check all', 'flipfield-filters' ); ?></button>
						<button type="button" class="button-link flipfield_filters-btn-outline-sm" data-flipfield-filters-check="none" aria-controls="flipfield_filters-sorts"><?php esc_html_e( 'Uncheck all', 'flipfield-filters' ); ?></button>
					</div>
					<div class="flipfield_filters-sort-rows" id="flipfield_filters-sorts">
						<?php foreach ( self::sort_groups( Sorts::choices( $source['post_type'] ) ) as $group ) : ?>
							<div class="flipfield_filters-sort-row">
								<?php // Even empty ("Most popular" alone): the directions keep their columns. ?>
								<?php if ( '' === $group['name'] ) : ?>
									<span class="flipfield_filters-sort-row__name"></span>
								<?php else : ?>
									<span class="flipfield_filters-sort-row__name">
										<?php echo esc_html( $group['name'] ); ?>
										<?php if ( '' !== $group['origin'] ) : ?>
											<small><?php echo esc_html( $group['origin'] ); ?></small>
										<?php endif; ?>
									</span>
								<?php endif; ?>
								<span class="flipfield_filters-sort-row__choices">
									<?php foreach ( $group['choices'] as $sort_id => $text ) : ?>
										<?php $ticked = in_array( $sort_id, $config['sorts'] ?? array(), true ); ?>
										<?php $is_default = $sort_id === $default_sort; ?>
										<label class="flipfield_filters-sort-choice">
											<input type="checkbox" name="sorts[]" value="<?php echo esc_attr( $sort_id ); ?>" <?php checked( $ticked || $is_default ); ?><?php echo $is_default ? ' disabled data-was-checked="' . ( $ticked ? '1' : '' ) . '"' : ''; ?> />
											<?php echo esc_html( $text ); ?>
											<span class="screen-reader-text" data-flipfield-filters-default-mark <?php echo $is_default ? '' : 'hidden'; ?>><?php esc_html_e( '(default order)', 'flipfield-filters' ); ?></span>
										</label>
									<?php endforeach; ?>
								</span>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Sorts gathered by what they order by ("budget-asc" and "budget-desc"), each named once: "Budget (€)", from
	 * "ACF", then "lowest first" and "highest first". A label without a comma ("Newest first") is shown whole.
	 *
	 * @return array<int,array{name:string,origin:string,choices:array<string,string>}>
	 */
	private static function sort_groups( array $choices ): array {
		$names  = array(
			'date'     => __( 'Publish date', 'flipfield-filters' ),
			'title'    => __( 'Title', 'flipfield-filters' ),
			'modified' => __( 'Last update', 'flipfield-filters' ),
		);
		$groups = array();
		foreach ( $choices as $sort_id => $sort ) {
			$key   = (string) preg_replace( '/-(asc|desc)$/', '', $sort_id );
			$comma = strrpos( $sort['label'], ', ' );
			$name  = false !== $comma ? substr( $sort['label'], 0, $comma ) : ( $names[ $key ] ?? '' );
			$text  = false !== $comma ? substr( $sort['label'], $comma + 2 ) : $sort['label'];
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array( 'name' => $name, 'origin' => $sort['origin'] ?? '', 'choices' => array() );
			}
			$groups[ $key ]['choices'][ $sort_id ] = $text;
		}
		return array_values( $groups );
	}

	/** The filters "Content of items" offers: those with values to show, and there now. */
	private static function listed_facts( array $config ): array {
		$post_type = $config['source']['post_type'];
		return array_filter( $config['filters'], function ( $filter ) use ( $post_type ) {
			return Filter_Types::is_available( $filter, $post_type ) && Filter_Types::shows_on_item( $filter, $post_type );
		} );
	}

	private function render_layout_fields( string $slug, array $config ): void {
		$item  = $config['item'];
		$facts = self::listed_facts( $config );
		$gaps  = self::theme_template_gaps( $config, self::preview_post( $config['source']['post_type'] ) );
		?>
		<div class="flipfield_filters-layout-row">
		<div class="flipfield_filters-layout-settings">
		<div class="flipfield_filters-field">
			<span class="flipfield_filters-field__label"><?php esc_html_e( 'Item style', 'flipfield-filters' ); ?></span>
			<?php // Styles the theme draws (its own and its overrides): notes marked data-flipfield-filters-theme-note show while one is picked. ?>
			<div class="flipfield_filters-style-picker<?php echo $item['dark'] ? ' flipfield_filters-style-picker--dark' : ''; ?>" data-flipfield-filters-style-picker data-themed="<?php echo esc_attr( implode( ',', array_keys( Grids::theme_item_templates() ) ) ); ?>" data-gaps="<?php echo esc_attr( (string) wp_json_encode( (object) $gaps ) ); ?>" data-gap-tip="<?php esc_attr_e( 'Not used by your theme\'s template', 'flipfield-filters' ); ?>">
				<?php $themed = Grids::theme_only_item_templates(); ?>
				<?php foreach ( array_diff_key( Grids::item_templates(), $themed ) as $template => $template_label ) : ?>
					<label class="flipfield_filters-style-picker__option">
						<input type="radio" name="item[template]" value="<?php echo esc_attr( $template ); ?>" <?php checked( $item['template'], $template ); ?> />
						<?php // A schematic of the style, drawn in CSS (admin.css), so the choice reads at a glance; an extension's styles get the classic one. ?>
						<span class="flipfield_filters-style-picker__preview flipfield_filters-style-picker__preview--<?php echo esc_attr( in_array( $template, array( 'horizontal', 'minimal' ), true ) ? $template : 'classic' ); ?>" aria-hidden="true">
							<span class="flipfield_filters-style-picker__image"></span>
							<span class="flipfield_filters-style-picker__lines"><span></span><span></span><span></span></span>
						</span>
						<span class="flipfield_filters-style-picker__name"><?php echo esc_html( $template_label ); ?></span>
					</label>
				<?php endforeach; ?>
				<?php if ( $themed ) : ?>
					<span class="flipfield_filters-style-picker__group"><?php esc_html_e( 'From your theme', 'flipfield-filters' ); ?></span>
					<?php foreach ( $themed as $template => $template_label ) : ?>
						<label class="flipfield_filters-style-picker__option flipfield_filters-style-picker__option--theme">
							<input type="radio" name="item[template]" value="<?php echo esc_attr( $template ); ?>" <?php checked( $item['template'], $template ); ?> />
							<?php // No schematic: the theme draws it. Its file, so it can be found. ?>
							<span class="flipfield_filters-style-picker__preview flipfield_filters-style-picker__preview--theme" aria-hidden="true">
								<?php echo wp_kses( Admin_UI::read_svg( FLIPFIELD_FILTERS_PATH . 'includes/images/theme-style.svg' ), Admin_UI::svg_tags_allowed() ); ?>
								<code title="<?php echo esc_attr( Renderer::TEMPLATE_DIR . '/items/' . $template . '.php' ); ?>">items/<wbr><?php echo esc_html( $template . '.php' ); ?></code>
							</span>
							<span class="flipfield_filters-style-picker__name"><?php echo esc_html( $template_label ); ?></span>
						</label>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
			<?php // Settings marked data-flipfield-filters-needs grey out where the theme's style leaves out that part (layout-preview.js). ?>
			<label class="flipfield_filters-toggle-field" data-flipfield-filters-needs="classes">
				<span class="flipfield_filters-toggle">
					<input type="checkbox" class="flipfield_filters-toggle__input" name="item[dark]" value="1" <?php checked( $item['dark'] ); ?> />
					<span class="flipfield_filters-toggle__track"></span>
					<span class="flipfield_filters-toggle__thumb"></span>
				</span>
				<?php esc_html_e( 'Dark: light text on a dark background', 'flipfield-filters' ); ?>
			</label>
			<?php // Shown by layout-preview.js while one of the theme's styles is picked. ?>
			<p class="description flipfield_filters-theme-style-note" data-flipfield-filters-theme-note<?php echo isset( Grids::theme_item_templates()[ $item['template'] ] ) ? '' : ' hidden'; ?>><?php esc_html_e( 'This style comes from your theme, which draws the items: the settings its template doesn\'t use are greyed out.', 'flipfield-filters' ); ?></p>
		</div>
		<div class="flipfield_filters-field">
			<span class="flipfield_filters-field__label"><?php esc_html_e( 'Size, picture and buttons', 'flipfield-filters' ); ?></span>
			<?php // Small pictures of each choice: cards per row, image shape, columns on a phone (admin.css). In groups, so the eye finds its way. ?>
			<span class="flipfield_filters-tile-group__title"><?php esc_html_e( 'Size', 'flipfield-filters' ); ?></span>
			<div class="flipfield_filters-tile-rows">
				<div class="flipfield_filters-tile-row">
					<span class="flipfield_filters-sublabel"><?php esc_html_e( 'Card size', 'flipfield-filters' ); ?></span>
					<div class="flipfield_filters-style-picker flipfield_filters-style-picker--compact">
						<?php foreach ( Grids::item_sizes() as $size => $size_label ) : ?>
							<label class="flipfield_filters-style-picker__option">
								<input type="radio" name="item[size]" value="<?php echo esc_attr( $size ); ?>" <?php checked( $item['size'], $size ); ?> />
								<span class="flipfield_filters-style-picker__preview flipfield_filters-tile flipfield_filters-tile--size-<?php echo esc_attr( $size ); ?>" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></span>
								<span class="flipfield_filters-style-picker__name"><?php echo esc_html( $size_label ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				</div>
				<div class="flipfield_filters-tile-row" data-flipfield-filters-needs="classes">
					<span class="flipfield_filters-sublabel"><?php esc_html_e( 'Text size', 'flipfield-filters' ); ?></span>
					<div class="flipfield_filters-style-picker flipfield_filters-style-picker--compact">
						<?php foreach ( Grids::item_text_sizes() as $text_size => $text_size_label ) : ?>
							<label class="flipfield_filters-style-picker__option">
								<input type="radio" name="item[text_size]" value="<?php echo esc_attr( $text_size ); ?>" <?php checked( $item['text_size'] ?? 'medium', $text_size ); ?> />
								<span class="flipfield_filters-style-picker__preview flipfield_filters-tile flipfield_filters-tile--text-<?php echo esc_attr( $text_size ); ?>" aria-hidden="true"><span>Aa</span></span>
								<span class="flipfield_filters-style-picker__name"><?php echo esc_html( $text_size_label ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				</div>
				<div class="flipfield_filters-tile-row">
					<span class="flipfield_filters-sublabel"><?php esc_html_e( 'Small screens', 'flipfield-filters' ); ?></span>
					<div class="flipfield_filters-style-picker flipfield_filters-style-picker--compact">
						<?php foreach ( Grids::small_columns_choices() as $columns => $columns_label ) : ?>
							<label class="flipfield_filters-style-picker__option">
								<input type="radio" name="item[small_columns]" value="<?php echo esc_attr( (string) $columns ); ?>" <?php checked( (int) $item['small_columns'], $columns ); ?> />
								<span class="flipfield_filters-style-picker__preview flipfield_filters-tile flipfield_filters-tile--phone-<?php echo esc_attr( (string) $columns ); ?>" aria-hidden="true"><span></span><span></span><span></span><span></span></span>
								<span class="flipfield_filters-style-picker__name"><?php echo esc_html( $columns_label ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
			<span class="flipfield_filters-tile-group__title"><?php esc_html_e( 'Picture', 'flipfield-filters' ); ?></span>
			<div class="flipfield_filters-tile-rows">
				<div class="flipfield_filters-tile-row" data-flipfield-filters-needs="image">
					<label class="flipfield_filters-sublabel" for="flipfield_filters-image-source"><?php esc_html_e( 'Image', 'flipfield-filters' ); ?></label>
					<div>
						<select id="flipfield_filters-image-source" name="item[image_source]">
							<?php foreach ( Item_Image::sources( $config['source']['post_type'] ) as $image_source => $image_label ) : ?>
								<option value="<?php echo esc_attr( $image_source ); ?>" <?php selected( $item['image_source'], $image_source ); ?>><?php echo esc_html( $image_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php // Sent unticked too, so unticking reaches the save. ?>
						<input type="hidden" name="item[image_fallback]" value="0" />
						<label class="flipfield_filters-checkbox flipfield_filters-checkbox--spaced" data-flipfield-filters-image-fallback>
							<input type="checkbox" name="item[image_fallback]" value="1" <?php checked( $item['image_fallback'] ); ?> />
							<?php esc_html_e( 'Use the featured image when this one is empty', 'flipfield-filters' ); ?>
						</label>
					</div>
				</div>
				<div class="flipfield_filters-tile-row" data-flipfield-filters-needs="image">
					<span class="flipfield_filters-sublabel"><?php esc_html_e( 'Image format', 'flipfield-filters' ); ?></span>
					<div class="flipfield_filters-style-picker flipfield_filters-style-picker--compact">
						<?php foreach ( Grids::item_ratios() as $ratio => $ratio_label ) : ?>
							<?php // An extension's format (e.g. images at their own size) gets the mixed-heights picture. ?>
							<?php $shape = in_array( $ratio, array( 'landscape', 'wide', 'square', 'portrait' ), true ) ? $ratio : 'mixed'; ?>
							<label class="flipfield_filters-style-picker__option">
								<input type="radio" name="item[ratio]" value="<?php echo esc_attr( $ratio ); ?>" <?php checked( $item['ratio'], $ratio ); ?> />
								<span class="flipfield_filters-style-picker__preview flipfield_filters-tile flipfield_filters-tile--ratio-<?php echo esc_attr( $shape ); ?>" aria-hidden="true"><span></span><span></span><span></span></span>
								<span class="flipfield_filters-style-picker__name"><?php echo esc_html( $ratio_label ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				</div>
				<?php // Extensions' settings for the picture (a gallery, a calendar date), after its format. ?>
				<?php do_action( 'flipfield_filters_item_image_fields', $config ); ?>
			</div>
			<?php if ( has_action( 'flipfield_filters_item_button_fields' ) ) : ?>
				<?php // Extensions' buttons on items (a quick view, a heart), one card each, side by side. ?>
				<span class="flipfield_filters-tile-group__title"><?php esc_html_e( 'Buttons on items', 'flipfield-filters' ); ?></span>
				<div class="flipfield_filters-howto-cards flipfield_filters-settings-cards flipfield_filters-button-cards">
					<?php do_action( 'flipfield_filters_item_button_fields', $config ); ?>
				</div>
			<?php endif; ?>
		</div>
		<?php // Extensions add settings of their own cards here (e.g. a product's price and button). ?>
		<?php do_action( 'flipfield_filters_before_item_values_field', $config ); ?>
		<?php if ( $facts ) : ?>
			<div class="flipfield_filters-field" data-flipfield-filters-item-values data-flipfield-filters-needs="values">
				<span class="flipfield_filters-field__label"><?php esc_html_e( 'Content of items', 'flipfield-filters' ); ?></span>
				<p class="description"><?php esc_html_e( 'Under its title, each item lists its values for the ticked filters, in the order of the Filters tab.', 'flipfield-filters' ); ?></p>
				<label class="flipfield_filters-checkbox flipfield_filters-checkbox--spaced">
					<input type="checkbox" name="item[show_labels]" value="1" <?php checked( $item['show_labels'] ); ?> />
					<?php esc_html_e( 'Show each value with its field name (e.g. "City: Lyon")', 'flipfield-filters' ); ?>
				</label>
				<?php // Tells the save handler the list was on screen, so an all-unticked list means "show none". ?>
				<input type="hidden" name="item[facts_listed]" value="1" />
				<div class="flipfield_filters-checklist-actions">
					<button type="button" class="button-link flipfield_filters-btn-outline-sm" data-flipfield-filters-check="all" aria-controls="flipfield_filters-facts"><?php esc_html_e( 'Check all', 'flipfield-filters' ); ?></button>
					<button type="button" class="button-link flipfield_filters-btn-outline-sm" data-flipfield-filters-check="none" aria-controls="flipfield_filters-facts"><?php esc_html_e( 'Uncheck all', 'flipfield-filters' ); ?></button>
				</div>
				<div class="flipfield_filters-checkbox-list" id="flipfield_filters-facts">
					<?php foreach ( $facts as $filter ) : ?>
						<label class="flipfield_filters-checkbox" data-filter-id="<?php echo esc_attr( $filter['id'] ); ?>">
							<input type="checkbox" name="item[shown_facts][]" value="<?php echo esc_attr( $filter['id'] ); ?>" <?php checked( ! in_array( $filter['id'], $item['hidden_facts'], true ) ); ?> />
							<span data-flipfield-filters-fact-label><?php echo esc_html( $filter['label'] ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>
		<?php do_action( 'flipfield_filters_after_item_values_field', $config ); ?>
		</div>
		<?php $this->render_layout_preview( $slug, $config ); ?>
		</div>
		<?php
	}

	/**
	 * What each of the theme's styles leaves out of the plugin's item: its classes, picture, values or closing hook, found
	 * by rendering it, so the settings that rely on them can say they do nothing there.
	 *
	 * @return array<string,string[]> Style => missing parts (classes, image, values, end).
	 */
	private static function theme_template_gaps( array $config, ?\WP_Post $post ): array {
		$out = array();
		if ( ! $post ) {
			return $out;
		}
		foreach ( array_keys( Grids::theme_item_templates() ) as $template ) {
			$used    = array();
			$watch   = function ( $file, $name ) use ( &$used ) {
				$used[ $name ] = true;
				return $file;
			};
			$classes = function ( $classes ) use ( &$used ) {
				$used['classes'] = true;
				return $classes;
			};
			$ends    = did_action( 'flipfield_filters_item_end' );
			add_filter( 'flipfield_filters_template', $watch, 10, 2 );
			add_filter( 'flipfield_filters_item_classes', $classes );
			try {
				Renderer::template_html( 'items/' . $template, array(
					'post'       => $post,
					'grid'       => $config,
					'facts'      => Renderer::item_facts( $config, $post->ID ),
					'image_size' => 'medium_large',
				) );
			} catch ( \Throwable $e ) {
				// A template that fails here can't be judged: nothing is greyed out for it.
				$used = null;
			}
			remove_filter( 'flipfield_filters_template', $watch, 10 );
			remove_filter( 'flipfield_filters_item_classes', $classes );
			if ( null === $used ) {
				continue;
			}
			$out[ $template ] = array_keys( array_filter( array(
				'classes' => empty( $used['classes'] ),
				'image'   => empty( $used['parts/item-image'] ),
				'values'  => empty( $used['parts/facts'] ),
				'end'     => did_action( 'flipfield_filters_item_end' ) === $ends,
			) ) );
		}
		return $out;
	}

	/** The item the Items tab previews: one with an image if there is any, so it shows the image format. */
	public static function preview_post( string $post_type ): ?\WP_Post {
		if ( '' === $post_type ) {
			return null;
		}
		// An extension can pick a better one (a product on sale, to show its price struck through).
		$picked = apply_filters( 'flipfield_filters_preview_post', null, $post_type );
		if ( $picked instanceof \WP_Post ) {
			return $picked;
		}
		$posts = get_posts( array(
			'post_type'   => $post_type,
			'post_status' => 'publish',
			'numberposts' => 1,
			'meta_key'    => '_thumbnail_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a single post, admin screen only.
		) );
		if ( ! $posts ) {
			$posts = get_posts( array( 'post_type' => $post_type, 'post_status' => 'publish', 'numberposts' => 1 ) );
		}
		return $posts ? $posts[0] : null;
	}

	/**
	 * One real item of the grid, rendered in every style; layout-preview.js shows the picked style, size, format and
	 * values as the settings change, without saving. A theme's styles need the theme's stylesheet: they show in a
	 * frame of the site instead (Preview::render_item()).
	 */
	private function render_layout_preview( string $slug, array $config ): void {
		$post   = self::preview_post( $config['source']['post_type'] );
		$themed = Grids::theme_item_templates();
		// Every value listed, so unticking one in the settings can hide it live.
		$grid                         = $config;
		$grid['item']['hidden_facts'] = array();
		?>
		<div class="flipfield_filters-layout-preview">
			<p class="flipfield_filters-layout-preview__caption"><?php esc_html_e( 'Preview', 'flipfield-filters' ); ?></p>
			<?php if ( ! $post ) : ?>
				<p class="description"><?php esc_html_e( 'The preview appears once this content type has a published item.', 'flipfield-filters' ); ?></p>
			<?php else : ?>
				<?php
				// Each image source's picture of this item, so layout-preview.js can switch them without saving.
				$images = array();
				foreach ( array_keys( Item_Image::sources( $config['source']['post_type'] ) ) as $image_source ) {
					$image_id                = Item_Image::from_source( $image_source, $post, $config['source']['post_type'] );
					$images[ $image_source ] = $image_id ? wp_get_attachment_image( $image_id, 'medium_large', false, array( 'class' => 'flipfield_filters-item__image', 'alt' => '' ) ) : '';
				}
				?>
				<div class="<?php echo esc_attr( Renderer::items_classes( $config ) ); ?>" data-flipfield-filters-preview data-images="<?php echo esc_attr( (string) wp_json_encode( $images ) ); ?>"<?php echo isset( $themed[ $config['item']['template'] ] ) ? ' hidden' : ''; ?>>
					<?php
					foreach ( array_diff_key( Grids::item_templates(), $themed ) as $template => $template_label ) {
						// Each style's own template, tagged so the script can show only the picked one.
						$html = Renderer::template_html( 'items/' . $template, array(
							'post'       => $post,
							'grid'       => $grid,
							'facts'      => Renderer::item_facts( $grid, $post->ID ),
							'image_size' => 'medium_large',
						) );
						$hidden = $template === $config['item']['template'] ? '' : ' hidden';
						echo '<div data-flipfield-filters-preview-template="' . esc_attr( $template ) . '"' . $hidden . '>' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- item templates escape their own output; $hidden is a fixed string.
					}
					?>
				</div>
				<?php if ( $themed ) : ?>
					<?php // The frame is as wide as the screen, so the theme lays the item out as on a desktop; only the item's width shows. ?>
					<div class="flipfield_filters-layout-preview__crop" hidden>
						<iframe class="flipfield_filters-layout-preview__frame" title="<?php esc_attr_e( 'Item preview', 'flipfield-filters' ); ?>" data-flipfield-filters-preview-frame="<?php echo esc_url( Preview::item_url( $config['source']['post_type'], $slug ) ); ?>"></iframe>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_active_chips_field( array $config ): void {
		?>
		<div class="flipfield_filters-field">
			<span class="flipfield_filters-field__label"><?php esc_html_e( 'Active filters', 'flipfield-filters' ); ?></span>
			<label class="flipfield_filters-toggle-field">
				<?php // Unticked, the box sends nothing: this says it was off rather than missing. ?>
				<input type="hidden" name="layout[active_chips]" value="0" />
				<span class="flipfield_filters-toggle">
					<input type="checkbox" class="flipfield_filters-toggle__input" name="layout[active_chips]" value="1" <?php checked( $config['layout']['active_chips'] ?? true ); ?> />
					<span class="flipfield_filters-toggle__track"></span>
					<span class="flipfield_filters-toggle__thumb"></span>
				</span>
				<?php esc_html_e( 'Above the results, the values picked, each removable with one click', 'flipfield-filters' ); ?>
			</label>
		</div>
		<?php
	}

	private function render_position_field( array $config ): void {
		$layout = $config['layout'];
		?>
		<div class="flipfield_filters-field flipfield_filters-position-field">
			<span class="flipfield_filters-field__label"><?php esc_html_e( 'Filters position', 'flipfield-filters' ); ?></span>
			<?php // The sidebar width class follows the width setting below (filters-admin.js), so the pictures show it. ?>
			<div class="flipfield_filters-style-picker flipfield_filters-position-picker--<?php echo esc_attr( $layout['sidebar_width'] ); ?>" data-flipfield-filters-position-picker>
				<?php foreach ( Grids::filters_positions() as $position => $position_label ) : ?>
					<label class="flipfield_filters-style-picker__option">
						<input type="radio" name="layout[filters_position]" value="<?php echo esc_attr( $position ); ?>" <?php checked( $layout['filters_position'], $position ); ?> />
						<span class="flipfield_filters-style-picker__preview flipfield_filters-position-preview flipfield_filters-position-preview--<?php echo esc_attr( $position ); ?>" aria-hidden="true">
							<span class="flipfield_filters-position-preview__bar"></span>
							<span class="flipfield_filters-position-preview__cells"><span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span></span>
						</span>
						<span class="flipfield_filters-style-picker__name"><?php echo esc_html( $position_label ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
			<div class="flipfield_filters-inline-fields flipfield_filters-sidebar-options" data-flipfield-filters-sidebar-options <?php echo 'top' === $layout['filters_position'] ? 'hidden' : ''; ?>>
				<select name="layout[sidebar_width]" aria-label="<?php esc_attr_e( 'Sidebar width', 'flipfield-filters' ); ?>">
					<?php foreach ( Grids::sidebar_widths() as $width => $width_label ) : ?>
						<?php /* translators: %s: Narrow, Medium or Wide */ ?>
						<option value="<?php echo esc_attr( $width ); ?>" <?php selected( $layout['sidebar_width'], $width ); ?>><?php echo esc_html( sprintf( __( '%s sidebar', 'flipfield-filters' ), $width_label ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<label class="flipfield_filters-toggle-field">
					<span class="flipfield_filters-toggle">
						<input type="checkbox" class="flipfield_filters-toggle__input" name="layout[sticky]" value="1" <?php checked( $layout['sticky'] ); ?> />
						<span class="flipfield_filters-toggle__track"></span>
						<span class="flipfield_filters-toggle__thumb"></span>
					</span>
					<?php esc_html_e( 'Stays in view while scrolling', 'flipfield-filters' ); ?>
				</label>
			</div>
			<div class="flipfield_filters-tile-row flipfield_filters-filters-text-size">
				<span class="flipfield_filters-sublabel"><?php esc_html_e( 'Text size', 'flipfield-filters' ); ?></span>
				<div class="flipfield_filters-style-picker flipfield_filters-style-picker--compact">
					<?php foreach ( Grids::item_text_sizes() as $text_size => $text_size_label ) : ?>
						<label class="flipfield_filters-style-picker__option">
							<input type="radio" name="layout[text_size]" value="<?php echo esc_attr( $text_size ); ?>" <?php checked( $layout['text_size'] ?? 'medium', $text_size ); ?> />
							<span class="flipfield_filters-style-picker__preview flipfield_filters-tile flipfield_filters-tile--text-<?php echo esc_attr( $text_size ); ?>" aria-hidden="true"><span>Aa</span></span>
							<span class="flipfield_filters-style-picker__name"><?php echo esc_html( $text_size_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<?php
	}

	private function render_filters_fields( array $config ): void {
		$post_type = $config['source']['post_type'];
		if ( '' === $post_type ) {
			echo '<p>' . esc_html__( 'Choose a content type in the Content tab and save, then come back here to add filters.', 'flipfield-filters' ) . '</p>';
			return;
		}
		$sources = Filter_Types::sources_for( $post_type );
		if ( ! $sources ) {
			echo '<p>' . esc_html__( 'This content type has no taxonomy or supported custom field to filter by yet.', 'flipfield-filters' ) . '</p>';
			return;
		}
		?>
		<?php // The settings of the whole bar first (the hook keeps its name for extensions), the preview beside them, then the filters. ?>
		<div class="flipfield_filters-filters-head">
			<div class="flipfield_filters-fields-stack">
				<?php
				$this->render_position_field( $config );
				$this->render_active_chips_field( $config );
				do_action( 'flipfield_filters_after_filters_fields', $config );
				?>
			</div>
			<?php // Drawn by filters-preview.js: the grid as these settings make it, unsaved, at half its size. ?>
			<div class="flipfield_filters-filters-preview" data-flipfield-filters-filters-preview="<?php echo esc_url( Preview::draft_url() ); ?>">
				<div class="flipfield_filters-filters-preview__head">
					<?php // Extensions add controls here (e.g. a light / dark site switch). ?>
					<?php do_action( 'flipfield_filters_filters_preview_head', $config ); ?>
					<?php // Says at what size it is drawn (filters-preview.js keeps it current): smaller than on the site. ?>
					<?php /* translators: %d: zoom level in percent */ ?>
					<p class="flipfield_filters-layout-preview__caption" data-caption="<?php esc_attr_e( 'Preview at %d%%', 'flipfield-filters' ); ?>"><?php echo esc_html( sprintf( __( 'Preview at %d%%', 'flipfield-filters' ), 50 ) ); ?></p>
					<div class="flipfield_filters-filters-preview__zoom">
						<button type="button" class="flipfield_filters-zoom-btn" data-zoom="-1" aria-label="<?php esc_attr_e( 'Zoom out', 'flipfield-filters' ); ?>" title="<?php esc_attr_e( 'Zoom out', 'flipfield-filters' ); ?>" disabled><?php echo wp_kses( Admin_UI::read_svg( FLIPFIELD_FILTERS_PATH . 'includes/images/zoom-out.svg' ), Admin_UI::svg_tags_allowed() ); ?></button>
						<button type="button" class="flipfield_filters-zoom-btn" data-zoom="1" aria-label="<?php esc_attr_e( 'Zoom in', 'flipfield-filters' ); ?>" title="<?php esc_attr_e( 'Zoom in', 'flipfield-filters' ); ?>"><?php echo wp_kses( Admin_UI::read_svg( FLIPFIELD_FILTERS_PATH . 'includes/images/zoom-in.svg' ), Admin_UI::svg_tags_allowed() ); ?></button>
					</div>
				</div>
				<div class="flipfield_filters-filters-preview__box" data-box></div>
			</div>
		</div>
		<div class="flipfield_filters-field flipfield_filters-filters-list">
			<span class="flipfield_filters-field__label"><?php esc_html_e( 'Your filters', 'flipfield-filters' ); ?></span>
			<p class="description">
				<?php esc_html_e( 'Visitors combine these filters; items must match all of them. Within one filter, "any" or "all" decides how several picked values combine.', 'flipfield-filters' ); ?>
				<?php if ( ! Acf_Fields::is_active() ) : ?>
					<?php esc_html_e( 'Activate Advanced Custom Fields, Secure Custom Fields, Meta Box or Pods to filter by custom fields too.', 'flipfield-filters' ); ?>
				<?php endif; ?>
			</p>
			<div class="flipfield_filters-checklist-actions" data-flipfield-filters-fold-all <?php echo $config['filters'] ? '' : 'hidden'; ?>>
				<button type="button" class="button-link flipfield_filters-btn-outline-sm" data-flipfield-filters-fold-all="1"><?php esc_html_e( 'Fold all', 'flipfield-filters' ); ?></button>
				<button type="button" class="button-link flipfield_filters-btn-outline-sm" data-flipfield-filters-fold-all="0"><?php esc_html_e( 'Unfold all', 'flipfield-filters' ); ?></button>
			</div>
			<div class="flipfield_filters-filter-rows" data-flipfield-filters-rows data-ui-labels="<?php echo esc_attr( (string) wp_json_encode( Filter_Types::ui_labels() ) ); ?>">
				<?php
				foreach ( $config['filters'] as $index => $filter ) {
					$this->render_filter_row( (string) $index, $filter, $sources, $post_type );
				}
				?>
			</div>
			<template data-flipfield-filters-row-template>
				<?php $this->render_filter_row( '__INDEX__', array(), $sources, $post_type ); ?>
			</template>
			<button type="button" class="button button-secondary" data-flipfield-filters-add-row><?php esc_html_e( 'Add a filter', 'flipfield-filters' ); ?></button>
		</div>
		<?php
	}

	/**
	 * @param array $filter  Stored definition, empty for the blank row template.
	 * @param array $sources See Filter_Types::sources_for().
	 */
	private function render_filter_row( string $index, array $filter, array $sources, string $post_type ): void {
		if ( $filter && ! Filter_Types::is_available( $filter, $post_type ) ) {
			$this->render_away_row( $index, $filter );
			return;
		}
		$name    = 'filters[' . $index . ']';
		$current = $filter ? $filter['type'] . ':' . $filter['field'] : '';
		$type    = $filter ? Filter_Types::get( $filter['type'] ) : null;
		$uis     = $type ? $type->available_uis() : Filters\Filter_Type::default_ui_choices();
		$ui      = $filter['ui'] ?? ( $type ? $type->default_ui_for( $filter['field'], $post_type ) : (string) array_key_first( $uis ) );
		// A display its plugin gave (a slider) stays offered while that plugin is off, so saving doesn't swap it.
		$off_ui = isset( $uis[ $ui ] ) ? '' : $ui;
		if ( '' !== $off_ui ) {
			/* translators: %s: a filter display, e.g. Slider */
			$uis[ $off_ui ] = sprintf( __( '%s (its plugin is off)', 'flipfield-filters' ), ucfirst( $off_ui ) );
		}
		// Same rules as Filter_Types::sanitize_filters(), applied live by filters-admin.js when the source or display changes.
		$can_and    = $type && $type->supports_and( $filter, $post_type ) && ! Filters\Filter_Type::is_single_value_ui( $ui );
		$can_count  = Filters\Filter_Type::is_choice_ui( $ui );
		?>
		<?php // Saved filters start folded: the grip, the arrows and the name (filters-admin.js keeps the name current). ?>
		<div class="flipfield_filters-filter-row flipfield_filters-filter-row--filter<?php echo $filter ? ' is-folded' : ''; ?>" data-flipfield-filters-row>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo esc_attr( $filter['id'] ?? '' ); ?>" />
			<?php // Pointer-only: keyboard users reorder with the arrow buttons. ?>
			<span class="flipfield_filters-icon-btn flipfield_filters-filter-row__handle" data-flipfield-filters-handle aria-hidden="true" title="<?php esc_attr_e( 'Drag to reorder', 'flipfield-filters' ); ?>">
				<?php echo wp_kses( Admin_UI::read_svg( FLIPFIELD_FILTERS_PATH . 'includes/images/grip.svg' ), Admin_UI::svg_tags_allowed() ); ?>
			</span>
			<div class="flipfield_filters-filter-row__move">
				<button type="button" class="flipfield_filters-icon-btn" data-flipfield-filters-move="up" aria-label="<?php esc_attr_e( 'Move up', 'flipfield-filters' ); ?>" title="<?php esc_attr_e( 'Move up', 'flipfield-filters' ); ?>">&#8593;</button>
				<button type="button" class="flipfield_filters-icon-btn" data-flipfield-filters-move="down" aria-label="<?php esc_attr_e( 'Move down', 'flipfield-filters' ); ?>" title="<?php esc_attr_e( 'Move down', 'flipfield-filters' ); ?>">&#8595;</button>
			</div>
			<button type="button" class="flipfield_filters-filter-row__name" data-flipfield-filters-fold aria-expanded="<?php echo $filter ? 'false' : 'true'; ?>">
				<span data-flipfield-filters-name><?php echo esc_html( $filter['label'] ?? '' ); ?></span>
				<small data-flipfield-filters-display><?php echo esc_html( $filter ? ( $uis[ $ui ] ?? '' ) : '' ); ?></small>
			</button>
			<label class="flipfield_filters-filter-row__field flipfield_filters-filter-row__field--source">
				<span><?php esc_html_e( 'Filter by', 'flipfield-filters' ); ?></span>
				<select name="<?php echo esc_attr( $name ); ?>[source]" required data-flipfield-filters-source>
					<option value=""><?php esc_html_e( '— Choose —', 'flipfield-filters' ); ?></option>
					<?php
					// Types sharing a group name (several filters of one plugin) under one heading.
					$groups = array();
					foreach ( $sources as $type_id => $group ) {
						foreach ( $group['sources'] as $field => $label ) {
							$groups[ $group['label'] ][] = array( $type_id, $field, $label );
						}
					}
					?>
					<?php foreach ( $groups as $group_label => $options ) : ?>
						<optgroup label="<?php echo esc_attr( $group_label ); ?>">
							<?php foreach ( $options as list( $type_id, $field, $label ) ) : ?>
								<?php $source_type = Filter_Types::get( $type_id ); ?>
								<option value="<?php echo esc_attr( $type_id . ':' . $field ); ?>"
									data-ui="<?php echo esc_attr( implode( ' ', array_merge( array_keys( $source_type->available_uis() ), $current === $type_id . ':' . $field && '' !== $off_ui ? array( $off_ui ) : array() ) ) ); ?>"
									data-default-ui="<?php echo esc_attr( $source_type->default_ui_for( $field, $post_type ) ); ?>"
									data-and="<?php echo $source_type->supports_and( array( 'type' => $type_id, 'field' => $field ), $post_type ) ? '1' : '0'; ?>"
									<?php selected( $current, $type_id . ':' . $field ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</optgroup>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="flipfield_filters-filter-row__field flipfield_filters-filter-row__field--ui">
				<span><?php esc_html_e( 'Display', 'flipfield-filters' ); ?></span>
				<select name="<?php echo esc_attr( $name ); ?>[ui]" data-flipfield-filters-ui>
					<?php foreach ( $uis as $ui_id => $ui_label ) : ?>
						<option value="<?php echo esc_attr( $ui_id ); ?>" <?php selected( $ui, $ui_id ); ?>><?php echo esc_html( $ui_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<?php
			// Why "Match all" is greyed out, on the label: a disabled field shows no tooltip. filters-admin.js keeps it current.
			$one_value  = __( 'One value per item here: matching all of several would never give a result', 'flipfield-filters' );
			$one_picked = __( 'Only one value can be picked with this display', 'flipfield-filters' );
			$why        = ! $filter || $can_and ? '' : ( $type && ! $type->supports_and( $filter, $post_type ) ? $one_value : $one_picked );
			?>
			<label class="flipfield_filters-filter-row__field flipfield_filters-filter-row__field--logic" data-one-value="<?php echo esc_attr( $one_value ); ?>" data-one-picked="<?php echo esc_attr( $one_picked ); ?>"<?php echo '' !== $why ? ' title="' . esc_attr( $why ) . '"' : ''; ?>>
				<span><?php esc_html_e( 'Several values', 'flipfield-filters' ); ?></span>
				<select name="<?php echo esc_attr( $name ); ?>[logic]" data-flipfield-filters-logic <?php disabled( $filter && ! $can_and ); ?>>
					<option value="or" <?php selected( $filter['logic'] ?? 'or', 'or' ); ?>><?php esc_html_e( 'Match any', 'flipfield-filters' ); ?></option>
					<option value="and" <?php selected( $filter['logic'] ?? 'or', 'and' ); ?>><?php esc_html_e( 'Match all', 'flipfield-filters' ); ?></option>
				</select>
			</label>
			<label class="flipfield_filters-filter-row__field flipfield_filters-filter-row__field--label">
				<span><?php esc_html_e( 'Label', 'flipfield-filters' ); ?></span>
				<input type="text" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $filter['label'] ?? '' ); ?>" data-flipfield-filters-label />
			</label>
			<label class="flipfield_filters-filter-row__field flipfield_filters-filter-row__field--toggle flipfield_filters-filter-row__field--counts">
				<span><?php esc_html_e( 'Counts', 'flipfield-filters' ); ?></span>
				<?php // New rows default to showing counts. ?>
				<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[counts]" value="1" data-flipfield-filters-counts <?php checked( $filter ? ! empty( $filter['counts'] ) : true ); ?> <?php disabled( ! $can_count ); ?> title="<?php esc_attr_e( 'Show the number of results next to each value', 'flipfield-filters' ); ?>" />
			</label>
			<label class="flipfield_filters-filter-row__field flipfield_filters-filter-row__field--toggle flipfield_filters-filter-row__field--hide">
				<span><?php esc_html_e( 'Hide empty', 'flipfield-filters' ); ?></span>
				<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[hide_empty]" value="1" data-flipfield-filters-hide-empty <?php checked( ! empty( $filter['hide_empty'] ) ); ?> <?php disabled( ! $can_count ); ?> title="<?php esc_attr_e( 'Leave out values that would give no result', 'flipfield-filters' ); ?>" />
			</label>
			<label class="flipfield_filters-filter-row__field flipfield_filters-filter-row__field--toggle flipfield_filters-filter-row__field--translate">
				<span><?php esc_html_e( "Don't translate", 'flipfield-filters' ); ?></span>
				<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[no_translate]" value="1" data-flipfield-filters-no-translate <?php checked( ! empty( $filter['no_translate'] ) ); ?> <?php disabled( ! $can_count ); ?> title="<?php esc_attr_e( 'Translation plugins leave its values as they are (brand names…)', 'flipfield-filters' ); ?>" />
			</label>
			<label class="flipfield_filters-filter-row__field flipfield_filters-filter-row__field--key">
				<span><?php esc_html_e( 'URL key', 'flipfield-filters' ); ?></span>
				<input type="text" name="<?php echo esc_attr( $name ); ?>[url_key]" value="<?php echo esc_attr( $filter['url_key'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'auto', 'flipfield-filters' ); ?>" />
			</label>
			<div class="flipfield_filters-filter-row__actions">
				<button type="button" class="flipfield_filters-icon-btn flipfield_filters-filter-row__fold" data-flipfield-filters-fold aria-expanded="<?php echo $filter ? 'false' : 'true'; ?>" aria-label="<?php esc_attr_e( 'Fold or unfold this filter', 'flipfield-filters' ); ?>" title="<?php esc_attr_e( 'Fold or unfold', 'flipfield-filters' ); ?>">
					<?php echo wp_kses( Admin_UI::read_svg( FLIPFIELD_FILTERS_PATH . 'includes/images/chevron.svg' ), Admin_UI::svg_tags_allowed() ); ?>
				</button>
				<button type="button" class="flipfield_filters-delete-btn" data-flipfield-filters-remove aria-label="<?php esc_attr_e( 'Delete', 'flipfield-filters' ); ?>" title="<?php esc_attr_e( 'Delete', 'flipfield-filters' ); ?>">
					<?php echo wp_kses( Admin_UI::read_svg( FLIPFIELD_FILTERS_PATH . 'includes/images/trash.svg' ), Admin_UI::svg_tags_allowed() ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	/** A filter whose type or source is away (a plugin or extension off): kept as stored, movable, removable, not editable. */
	private function render_away_row( string $index, array $filter ): void {
		?>
		<div class="flipfield_filters-filter-row flipfield_filters-filter-row--filter flipfield_filters-filter-row--away is-folded" data-flipfield-filters-row data-flipfield-filters-away>
			<input type="hidden" name="filters[<?php echo esc_attr( $index ); ?>][keep]" value="<?php echo esc_attr( $filter['id'] ); ?>" />
			<span class="flipfield_filters-icon-btn flipfield_filters-filter-row__handle" data-flipfield-filters-handle aria-hidden="true" title="<?php esc_attr_e( 'Drag to reorder', 'flipfield-filters' ); ?>">
				<?php echo wp_kses( Admin_UI::read_svg( FLIPFIELD_FILTERS_PATH . 'includes/images/grip.svg' ), Admin_UI::svg_tags_allowed() ); ?>
			</span>
			<div class="flipfield_filters-filter-row__move">
				<button type="button" class="flipfield_filters-icon-btn" data-flipfield-filters-move="up" aria-label="<?php esc_attr_e( 'Move up', 'flipfield-filters' ); ?>" title="<?php esc_attr_e( 'Move up', 'flipfield-filters' ); ?>">&#8593;</button>
				<button type="button" class="flipfield_filters-icon-btn" data-flipfield-filters-move="down" aria-label="<?php esc_attr_e( 'Move down', 'flipfield-filters' ); ?>" title="<?php esc_attr_e( 'Move down', 'flipfield-filters' ); ?>">&#8595;</button>
			</div>
			<p class="flipfield_filters-filter-row__name">
				<span><?php echo esc_html( $filter['label'] ); ?></span>
				<small><?php esc_html_e( 'Unavailable: the plugin or extension it comes from is off. Kept as it is, it comes back with it.', 'flipfield-filters' ); ?></small>
			</p>
			<div class="flipfield_filters-filter-row__actions">
				<button type="button" class="flipfield_filters-delete-btn" data-flipfield-filters-remove aria-label="<?php esc_attr_e( 'Delete', 'flipfield-filters' ); ?>" title="<?php esc_attr_e( 'Delete', 'flipfield-filters' ); ?>">
					<?php echo wp_kses( Admin_UI::read_svg( FLIPFIELD_FILTERS_PATH . 'includes/images/trash.svg' ), Admin_UI::svg_tags_allowed() ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	public function handle_save(): void {
		if ( ! current_user_can( Settings::CAP_GRIDS ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'flipfield-filters' ), 403 );
		}
		check_admin_referer( self::NONCE_ACTION, 'flipfield_filters_nonce' );

		$original = isset( $_POST['original_slug'] ) ? sanitize_key( wp_unslash( $_POST['original_slug'] ) ) : '';
		$tab      = isset( $_POST['active_tab'] ) ? sanitize_key( wp_unslash( $_POST['active_tab'] ) ) : '';
		$config   = self::config_from_post( $original );
		if ( '' === $original && isset( $_POST['starter'] ) ) {
			$config = Starters::apply( $config, sanitize_key( wp_unslash( $_POST['starter'] ) ) );
		}
		$slug     = Grids::save( $original, $config );

		$args = array( 'edit' => $slug, ( '' === $original ? 'created' : 'updated' ) => 1 );
		$url  = $this->list_url( $args ) . ( '' !== $tab ? '#' . $tab : '' );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * The grid form's settings as submitted, over the stored ones for what the form doesn't show; Grids::sanitize()
	 * validates them on save, or for the Filters tab's preview (Preview). The caller has checked the nonce.
	 */
	public static function config_from_post( string $original ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by each caller (handle_save(), Preview).
		$source   = isset( $_POST['source'] ) && is_array( $_POST['source'] )
			? map_deep( wp_unslash( $_POST['source'] ), 'sanitize_text_field' )
			: array();

		$filters = isset( $_POST['filters'] ) && is_array( $_POST['filters'] )
			? array_values( map_deep( wp_unslash( $_POST['filters'] ), 'sanitize_text_field' ) )
			: array();

		$existing = '' !== $original ? Grids::get( $original ) : null;
		// A filter whose type or source is away comes back as stored (render_filter_row() sends its id only).
		$stored  = $existing ? array_column( $existing['filters'], null, 'id' ) : array();
		$filters = array_values( array_filter( array_map( function ( $row ) use ( $stored ) {
			return isset( $row['keep'] ) ? ( $stored[ $row['keep'] ] ?? null ) : $row;
		}, $filters ) ) );

		// Grids::sanitize() then validates every value against its allowed set.
		$config = array(
			'label'   => isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '',
			'source'  => $source,
			'filters' => $filters,
		);
		if ( isset( $_POST['item'] ) && is_array( $_POST['item'] ) ) {
			$item = map_deep( wp_unslash( $_POST['item'] ), 'sanitize_key' );
			if ( ! empty( $item['facts_listed'] ) && $existing ) {
				// Stored as the hidden ones, so filters added later show by default; those not listed keep their state.
				$listed               = wp_list_pluck( self::listed_facts( $existing ), 'id' );
				$item['hidden_facts'] = array_values( array_merge(
					array_diff( $existing['item']['hidden_facts'], $listed ),
					array_diff( $listed, (array) ( $item['shown_facts'] ?? array() ) )
				) );
			} elseif ( $existing ) {
				$item['hidden_facts'] = $existing['item']['hidden_facts'];
			}
			unset( $item['facts_listed'], $item['shown_facts'] );
			$config['item'] = $item;
		}
		if ( isset( $_POST['layout'] ) && is_array( $_POST['layout'] ) ) {
			$config['layout'] = map_deep( wp_unslash( $_POST['layout'] ), 'sanitize_key' );
		}
		if ( isset( $_POST['paging'] ) && is_array( $_POST['paging'] ) ) {
			$config['paging'] = map_deep( wp_unslash( $_POST['paging'] ), 'sanitize_key' );
		}
		// Only on forms that show the field: a new grid has no content type, hence no sort list, yet.
		if ( isset( $_POST['sorts'] ) && is_array( $_POST['sorts'] ) ) {
			$config['sorts'] = array_filter( map_deep( wp_unslash( $_POST['sorts'] ), 'sanitize_key' ) );
		}
		// Settings with no field in this form yet (motion) keep their stored value instead of resetting.
		if ( $existing ) {
			$config = array_merge( $existing, $config );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return apply_filters( 'flipfield_filters_grid_form_data', $config, $original );
	}

	public function handle_delete(): void {
		if ( ! current_user_can( Settings::CAP_GRIDS ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'flipfield-filters' ), 403 );
		}
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		check_admin_referer( self::DELETE_NONCE_ACTION . $slug );

		Grids::delete( $slug );
		wp_safe_redirect( $this->list_url( array( 'deleted' => 1 ) ) );
		exit;
	}
}
