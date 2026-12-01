/**
 * Flipfield Filters — "Full preview" popup on the grids screens: the saved grid on its bare page (Preview), in an
 * iframe, so filters, animations and pages can be tried for real. The page loads only when a button is clicked.
 */
( function ( window, document ) {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var modal = document.querySelector( '[data-flipfield-filters-preview-modal]' );
		if ( ! modal || ! modal.showModal ) {
			return;
		}
		var frame  = modal.querySelector( 'iframe' );
		var title  = modal.querySelector( '[data-title]' );
		var opener = null;

		document.addEventListener( 'click', function ( e ) {
			var button = e.target.closest( '[data-flipfield-filters-full-preview]' );
			if ( ! button ) {
				return;
			}
			opener            = button;
			title.textContent = button.dataset.name || '';
			frame.src         = button.dataset.flipfieldFiltersFullPreview;
			modal.showModal();
		} );

		modal.querySelector( '[data-close]' ).addEventListener( 'click', function () {
			modal.close();
		} );
		// A click on the backdrop (the dialog itself, outside its content) closes it too.
		modal.addEventListener( 'click', function ( e ) {
			if ( e.target === modal ) {
				modal.close();
			}
		} );
		// Once the visitor has clicked in the grid, keys go to the preview page: Escape has to close from there too.
		frame.addEventListener( 'load', function () {
			try {
				// Should anything still lead elsewhere (a link added by another plugin's script), back to the grid.
				var url = frame.contentWindow.location.href;
				if ( 'about:blank' !== url && opener && -1 === url.indexOf( 'flipfield_filters_preview=' ) ) {
					frame.src = opener.dataset.flipfieldFiltersFullPreview;
					return;
				}
				frame.contentDocument.addEventListener( 'keydown', function ( e ) {
					if ( 'Escape' === e.key ) {
						modal.close();
					}
				} );
			} catch ( err ) {
				// Another origin (e.g. a separate front-end domain): the close button still works.
			}
		} );
		modal.addEventListener( 'close', function () {
			// Unloaded, so a grid's scripts don't keep running behind a closed popup.
			frame.src = 'about:blank';
			if ( opener ) {
				opener.focus();
			}
		} );
	} );
} )( window, document );
