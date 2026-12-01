/**
 * Grid form, Items tab: preview items follow the style, size, image format and shown values as they change, wherever
 * they are in the form (data-flipfield-filters-preview, e.g. another tab's preview). Their values, and the Items tab
 * tab's list of them, also follow the Filters tab: order, labels and removed filters, before saving.
 */
( function () {
	'use strict';

	var PREFIX = 'flipfield_filters-items--';

	document.addEventListener( 'DOMContentLoaded', function () {
		var section = document.querySelector( '.flipfield_filters-section[data-tab="layout"]' );
		if ( ! section ) {
			return;
		}

		var previews = document.querySelectorAll( '[data-flipfield-filters-preview]' );
		var rows     = document.querySelector( '[data-flipfield-filters-rows]' );
		var factList = document.getElementById( 'flipfield_filters-facts' );
		var picker   = section.querySelector( '[data-flipfield-filters-style-picker]' );

		function value( name ) {
			var field = section.querySelector( '[name="' + name + '"]:checked, select[name="' + name + '"]' );
			return field ? field.value : '';
		}

		// The Filters tab as it stands: saved filters (with an id) in order, with their current label.
		function filters() {
			if ( ! rows ) {
				return null;
			}
			var out = [];
			rows.querySelectorAll( '[data-flipfield-filters-row]' ).forEach( function ( row ) {
				var id    = row.querySelector( 'input[name$="[id]"]' );
				var label = row.querySelector( '[data-flipfield-filters-label]' );
				// A removed row is disabled first, then leaves the page once it has faded.
				if ( id && id.value && ! id.disabled ) {
					out.push( { id: id.value, label: label ? label.value || label.placeholder : '' } );
				}
			} );
			return out;
		}

		// Where the label sits in its text ("City:" in the item's language), found from the saved label.
		function relabel( el, label ) {
			if ( undefined === el.dataset.format ) {
				var saved = el.dataset.savedLabel;
				el.dataset.format = saved && el.textContent.indexOf( saved ) !== -1 ? el.textContent.replace( saved, '%s' ) : '';
			}
			if ( el.dataset.format ) {
				el.textContent = el.dataset.format.replace( '%s', label );
			}
		}

		// A theme's style: the item comes from the site, in a frame, so it is drawn by the theme's stylesheet too (in any
		// tab's preview, e.g. an extension's colours).
		var frames     = document.querySelectorAll( '[data-flipfield-filters-preview-frame]' );
		// Any tab's notes about a theme's style (e.g. an extension's colours).
		var themeNotes = document.querySelectorAll( '[data-flipfield-filters-theme-note]' );
		var themed     = picker && picker.dataset.themed ? picker.dataset.themed.split( ',' ) : [];
		var frameTimer;

		// The item's height, not the page's: a theme may add space after its content.
		function fitFrame( frame ) {
			var doc   = frame.contentDocument;
			var items = doc && doc.querySelector( '.flipfield_filters-items' );
			if ( items ) {
				frame.style.height = Math.ceil( items.getBoundingClientRect().bottom ) + 'px';
			}
		}

		// As wide as this screen, so the theme's media queries pick its desktop layout.
		function widenFrames() {
			frames.forEach( function ( frame ) {
				frame.style.width = window.innerWidth + 'px';
			} );
		}

		widenFrames();
		window.addEventListener( 'resize', widenFrames );
		frames.forEach( function ( frame ) {
			frame.addEventListener( 'load', function () {
				fitFrame( frame );
				// Images and web fonts arrive after the load event of a lazy page; a hidden tab lays it out once shown.
				var doc = frame.contentDocument;
				if ( doc && window.ResizeObserver ) {
					new window.ResizeObserver( function () {
						fitFrame( frame );
					} ).observe( doc.body );
				}
			} );
		} );

		var gaps = picker && picker.dataset.gaps ? JSON.parse( picker.dataset.gaps ) : {};

		// Settings relying on a part the picked style leaves out: greyed out, saying why when hovered.
		function markGaps( template ) {
			var missing = gaps[ template ] || [];
			document.querySelectorAll( '[data-flipfield-filters-needs]' ).forEach( function ( setting ) {
				var off = missing.indexOf( setting.dataset.flipfieldFiltersNeeds ) !== -1;
				setting.classList.toggle( 'is-unused', off );
				if ( off ) {
					setting.title = picker.dataset.gapTip || '';
				} else {
					setting.removeAttribute( 'title' );
				}
			} );
		}

		function updateFrame( template, dark, labels ) {
			var isThemed = themed.indexOf( template ) !== -1;
			themeNotes.forEach( function ( note ) {
				note.hidden = ! isThemed;
			} );
			markGaps( template );
			var query = '&style=' + encodeURIComponent( template )
				+ '&size=' + encodeURIComponent( value( 'item[size]' ) )
				+ '&text=' + encodeURIComponent( value( 'item[text_size]' ) )
				+ '&ratio=' + encodeURIComponent( value( 'item[ratio]' ) )
				+ ( dark ? '&dark=1' : '' )
				+ ( labels ? '&labels=1' : '' );
			// An extension's yes/no item settings (a button on items), unsaved, as the frame can't read the form.
			document.querySelectorAll( 'input[data-flipfield-filters-preview-switch]' ).forEach( function ( box ) {
				query += '&switch[' + encodeURIComponent( box.dataset.flipfieldFiltersPreviewSwitch ) + ']=' + ( box.checked ? '1' : '0' );
			} );
			clearTimeout( frameTimer );
			frames.forEach( function ( frame ) {
				var crop  = frame.parentNode;
				var sizer = crop.parentNode.querySelector( '[data-flipfield-filters-preview]' );
				if ( sizer ) {
					sizer.hidden = isThemed;
				}
				crop.hidden = ! isThemed;
				if ( ! isThemed ) {
					return;
				}
				// Shows the item's minimum width for the picked size, as the plugin's own preview does.
				if ( sizer ) {
					crop.style.width = window.getComputedStyle( sizer ).getPropertyValue( '--flipfield_filters-item-min' ).trim();
				}
				var url = frame.dataset.flipfieldFiltersPreviewFrame + query;
				if ( url !== frame.dataset.current ) {
					frame.dataset.current = url;
					frameTimer = setTimeout( function () {
						frames.forEach( function ( other ) {
							if ( other.dataset.current && other.src !== other.dataset.current ) {
								other.src = other.dataset.current;
							}
						} );
					}, 200 );
				}
			} );
		}

		// An extension's card boxes (item[product_*]): --no-price for item[product_price] unticked, and so on.
		function productClasses() {
			var out = '';
			section.querySelectorAll( 'input[type="checkbox"][name^="item[product_"]' ).forEach( function ( box ) {
				if ( ! box.checked ) {
					out += ' ' + PREFIX + 'no-' + box.name.slice( 'item[product_'.length, -1 );
				}
			} );
			return out;
		}

		// The picture of the picked image source (rendered by the server for each one), else the featured image.
		var images = {};
		try {
			images = JSON.parse( ( document.querySelector( '[data-flipfield-filters-preview][data-images]' ) || {} ).dataset.images || '{}' );
		} catch ( e ) {
			images = {};
		}
		function updateImage( redraw ) {
			var source   = section.querySelector( '[name="item[image_source]"]' );
			var fallback = section.querySelector( 'input[type="checkbox"][name="item[image_fallback]"]' );
			if ( ! source ) {
				return;
			}
			var html = images[ source.value ] || '';
			if ( ! html && 'none' !== source.value && fallback && fallback.checked ) {
				html = images.featured || '';
			}
			fallback.closest( '[data-flipfield-filters-image-fallback]' ).hidden = 'featured' === source.value || 'none' === source.value;
			if ( ! redraw ) {
				return;
			}
			document.querySelectorAll( '[data-flipfield-filters-preview] .flipfield_filters-item__media' ).forEach( function ( media ) {
				media.innerHTML = html;
				media.classList.toggle( 'flipfield_filters-item__media--empty', ! html );
			} );
		}

		function update() {
			var template = value( 'item[template]' );
			// Same classes as Renderer::items_classes(), so the front-end stylesheet does all the drawing.
			var labels  = section.querySelector( '[name="item[show_labels]"]' );
			var dark    = section.querySelector( '[name="item[dark]"]' ).checked;
			var classes = [ 'flipfield_filters-items', PREFIX + template, PREFIX + value( 'item[size]' ), PREFIX + value( 'item[ratio]' ) ].join( ' ' )
				+ ( 'medium' !== value( 'item[text_size]' ) ? ' ' + PREFIX + 'text-' + value( 'item[text_size]' ) : '' )
				+ ( dark ? ' ' + PREFIX + 'dark' : '' )
				+ ( labels && ! labels.checked ? ' ' + PREFIX + 'no-labels' : '' )
				+ ( 'none' === value( 'item[image_source]' ) ? ' ' + PREFIX + 'no-image' : '' )
				+ productClasses();
			picker.classList.toggle( 'flipfield_filters-style-picker--dark', dark );

			var shown = {};
			section.querySelectorAll( '[name="item[shown_facts][]"]' ).forEach( function ( box ) {
				shown[ box.value ] = box.checked;
			} );
			var current = filters();
			var byId    = {};
			( current || [] ).forEach( function ( filter ) {
				byId[ filter.id ] = filter;
			} );

			// One list of values, put in the Filters tab's order and relabelled; those of a removed filter are marked.
			function follow( container, selector, labelOf ) {
				if ( ! current ) {
					return;
				}
				// Only values tied to a filter: an extension's own ones have no data-filter-id.
				container.querySelectorAll( selector + '[data-filter-id]' ).forEach( function ( el ) {
					var filter = byId[ el.dataset.filterId ];
					el.classList.toggle( 'is-removed', ! filter );
					if ( filter && labelOf( el ) ) {
						relabel( labelOf( el ), filter.label );
					}
				} );
				current.forEach( function ( filter ) {
					var el = container.querySelector( selector + '[data-filter-id="' + filter.id + '"]' );
					if ( el ) {
						el.parentNode.appendChild( el );
					}
				} );
			}

			previews.forEach( function ( preview ) {
				preview.className = classes;
				preview.querySelectorAll( '[data-flipfield-filters-preview-template]' ).forEach( function ( el ) {
					el.hidden = el.dataset.flipfieldFiltersPreviewTemplate !== template;
				} );
				preview.querySelectorAll( '.flipfield_filters-item__facts' ).forEach( function ( list ) {
					follow( list, '.flipfield_filters-item__fact', function ( fact ) {
						return fact.querySelector( 'dt' );
					} );
				} );
				preview.querySelectorAll( '.flipfield_filters-item__fact[data-filter-id]' ).forEach( function ( fact ) {
					// Values of a filter with no box here (e.g. none listed yet) stay as the front end would show them.
					fact.hidden = false === shown[ fact.dataset.filterId ] || fact.classList.contains( 'is-removed' );
				} );
			} );

			updateFrame( template, dark, labels && labels.checked );

			if ( factList ) {
				follow( factList, '.flipfield_filters-checkbox', function ( box ) {
					return box.querySelector( '[data-flipfield-filters-fact-label]' );
				} );
				factList.querySelectorAll( '.flipfield_filters-checkbox' ).forEach( function ( box ) {
					box.hidden = box.classList.contains( 'is-removed' );
				} );
			}
		}

		// The saved labels, before any edit.
		( filters() || [] ).forEach( function ( filter ) {
			var selector = '.flipfield_filters-item__fact[data-filter-id="' + filter.id + '"] dt, #flipfield_filters-facts [data-filter-id="' + filter.id + '"] [data-flipfield-filters-fact-label]';
			document.querySelectorAll( selector ).forEach( function ( el ) {
				el.dataset.savedLabel = filter.label;
			} );
		} );

		document.addEventListener( 'change', update );
		// Only when the image settings change: redrawing the picture on every edit would make it flicker.
		document.addEventListener( 'change', function ( e ) {
			if ( 'item[image_source]' === e.target.name || 'item[image_fallback]' === e.target.name ) {
				updateImage( true );
			}
		} );
		updateImage( false );
		// A label follows the typing, without waiting for its field to lose focus.
		document.addEventListener( 'input', function ( e ) {
			if ( e.target.matches( '[data-flipfield-filters-label]' ) ) {
				update();
			}
		} );
		// Rows reordered or removed by filters-admin.js.
		if ( rows && window.MutationObserver ) {
			new window.MutationObserver( update ).observe( rows, { childList: true } );
		}
		update();
	} );
} )();
