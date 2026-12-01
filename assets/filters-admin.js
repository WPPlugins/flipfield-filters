/**
 * Grid form, Filters tab: add, remove and reorder filter rows (drag handle or arrow buttons), animated with the
 * same FLIP technique and curve as the front-end grid.
 */
( function ( window, document ) {
	'use strict';

	var EASING = 'cubic-bezier(.2, .8, .2, 1)';
	// Shorter than the front-end default: here the motion answers a hand that is still moving.
	var DURATION    = 300;
	var LEAVE_RATIO = 0.35;
	var SCROLL_EDGE = 80;

	var nextIndex = Date.now();

	function prefersReducedMotion() {
		return window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	}

	function cancelAnimations( el ) {
		if ( el.getAnimations ) {
			el.getAnimations().forEach( function ( animation ) {
				animation.cancel();
			} );
		}
	}

	// Row edits don't fire input/change on the form by themselves; admin.js listens to these to flag unsaved changes.
	function notifyChange( el ) {
		el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}

	function syncLabelPlaceholder( row ) {
		var source = row.querySelector( '[data-flipfield-filters-source]' );
		var label  = row.querySelector( '[data-flipfield-filters-label]' );
		if ( source && label ) {
			var option = source.options[ source.selectedIndex ];
			label.placeholder = option && option.value ? option.text : '';
		}
	}

	// Mirrors Filter_Type::is_choice_ui() in PHP.
	var CHOICE_UIS = [ 'checkboxes', 'multiselect', 'radios', 'select', 'toggle' ];
	// Mirrors Filter_Type::is_single_value_ui() in PHP: the UIs that submit several values.
	var MULTI_UIS  = [ 'checkboxes', 'multiselect' ];

	/**
	 * Display options follow the picked source, and settings that can't apply to it are disabled (so not submitted):
	 * "match all" needs a multi-value source shown with checkboxes; counts, hiding empty values and keeping values
	 * untranslated need a UI that lists values.
	 */
	function syncRow( row, uiLabels, sourceChanged ) {
		var source = row.querySelector( '[data-flipfield-filters-source]' );
		var ui     = row.querySelector( '[data-flipfield-filters-ui]' );
		var logic  = row.querySelector( '[data-flipfield-filters-logic]' );
		var counts = row.querySelector( '[data-flipfield-filters-counts]' );
		var empty  = row.querySelector( '[data-flipfield-filters-hide-empty]' );
		var keep   = row.querySelector( '[data-flipfield-filters-no-translate]' );
		var option = source.options[ source.selectedIndex ];
		if ( ! option || ! option.value ) {
			return;
		}
		var allowed = ( option.dataset.ui || '' ).split( ' ' ).filter( Boolean );
		var fallback = allowed.indexOf( option.dataset.defaultUi ) !== -1 ? option.dataset.defaultUi : allowed[ 0 ];
		// A newly picked source starts with its own type's display (e.g. a dropdown for a long list).
		var current  = ! sourceChanged && allowed.indexOf( ui.value ) !== -1 ? ui.value : fallback;
		if ( ui.options.length !== allowed.length || Array.prototype.some.call( ui.options, function ( o, i ) {
			return o.value !== allowed[ i ];
		} ) ) {
			ui.innerHTML = '';
			allowed.forEach( function ( id ) {
				ui.add( new Option( uiLabels[ id ] || id, id ) );
			} );
		}
		ui.value = current;

		logic.disabled = ! ( '1' === option.dataset.and && MULTI_UIS.indexOf( current ) !== -1 );
		if ( logic.disabled ) {
			logic.value = 'or';
		}
		// Why it is greyed out, on its label (a disabled field shows no tooltip).
		var why = logic.closest( 'label' );
		if ( logic.disabled ) {
			why.title = '1' !== option.dataset.and ? why.dataset.oneValue : why.dataset.onePicked;
		} else {
			why.removeAttribute( 'title' );
		}
		counts.disabled = CHOICE_UIS.indexOf( current ) === -1;
		empty.disabled  = counts.disabled;
		keep.disabled   = counts.disabled;
	}

	// One filter per source (the server drops duplicates too): a source picked in one row is greyed out in the others.
	function syncSources( container, addBtn ) {
		var selects = Array.prototype.slice.call( container.querySelectorAll( '[data-flipfield-filters-source]:not(:disabled)' ) );
		var used    = selects.map( function ( select ) {
			return select.value;
		} );
		var free = 0;
		selects.forEach( function ( select ) {
			Array.prototype.forEach.call( select.options, function ( option ) {
				option.disabled = '' !== option.value && option.value !== select.value && used.indexOf( option.value ) !== -1;
			} );
		} );
		if ( selects.length ) {
			Array.prototype.forEach.call( selects[ 0 ].options, function ( option ) {
				free += '' !== option.value && used.indexOf( option.value ) === -1 ? 1 : 0;
			} );
		}
		// Blank rows will each take one of the free sources: no room left means another row would offer nothing.
		var blanks = used.filter( function ( value ) {
			return '' === value;
		} ).length;
		addBtn.disabled = selects.length > 0 && free - blanks <= 0;
	}

	/**
	 * Runs a DOM change, then glides every row from where it was to where it lands; new rows fade in.
	 * `skip` is the row being dragged, which follows the pointer instead.
	 */
	function flip( container, mutate, skip ) {
		var animated = ! prefersReducedMotion() && !! container.animate;
		var fromHeight = container.getBoundingClientRect().height;
		var first      = new Map();
		Array.prototype.forEach.call( container.children, function ( el ) {
			if ( el !== skip ) {
				first.set( el, el.getBoundingClientRect().top );
			}
		} );
		first.forEach( function ( top, el ) {
			cancelAnimations( el );
		} );
		cancelAnimations( container );
		container.style.overflow = '';

		mutate();
		if ( ! animated ) {
			return;
		}

		Array.prototype.forEach.call( container.children, function ( el ) {
			if ( el === skip ) {
				return;
			}
			if ( ! first.has( el ) ) {
				el.animate(
					[
						{ opacity: 0, transform: 'translateY(12px) scale(.94)' },
						{ opacity: 1, transform: 'none' },
					],
					{ duration: DURATION, easing: EASING }
				);
				return;
			}
			var dy = first.get( el ) - el.getBoundingClientRect().top;
			if ( dy ) {
				el.animate(
					[ { transform: 'translateY(' + dy + 'px)' }, { transform: 'none' } ],
					{ duration: DURATION, easing: EASING }
				);
			}
		} );

		// The list eases to its new height instead of making the button below it jump.
		var toHeight = container.getBoundingClientRect().height;
		if ( Math.abs( toHeight - fromHeight ) > 1 && fromHeight && toHeight ) {
			// Clipped meanwhile: a row arriving below would otherwise spill over the "Add a filter" button.
			container.style.overflow = 'clip';
			container.animate(
				[ { height: fromHeight + 'px' }, { height: toHeight + 'px' } ],
				{ duration: DURATION, easing: EASING }
			).onfinish = function () {
				container.style.overflow = '';
			};
		}
	}

	function removeRow( container, row ) {
		if ( prefersReducedMotion() || ! row.animate ) {
			flip( container, function () {
				row.remove();
			} );
			return;
		}
		// Out of the submitted data and the dirty check right away, while it is still fading.
		row.inert = true;
		row.querySelectorAll( 'input, select' ).forEach( function ( el ) {
			el.disabled = true;
		} );
		row.animate(
			[ { opacity: 1, transform: 'none' }, { opacity: 0, transform: 'scale(.97)' } ],
			{ duration: DURATION * LEAVE_RATIO, easing: 'ease-out', fill: 'forwards' }
		).onfinish = function () {
			flip( container, function () {
				row.remove();
			} );
		};
	}

	/**
	 * Pointer drag: the row follows the pointer, and crossing a neighbour's middle swaps them in the DOM (so the
	 * submitted order is always the visible one) while the neighbours glide to their new place.
	 */
	function bindDrag( container ) {
		var drag = null;

		function translate() {
			return ( drag.clientY + window.scrollY ) - drag.startPageY + drag.startTop - drag.row.offsetTop;
		}

		function update() {
			var row = drag.row;
			// Bounded: one pass per swap, and a fast flick can cross several rows at once.
			for ( var i = 0; i < container.children.length; i++ ) {
				var top  = row.offsetTop + translate();
				var prev = row.previousElementSibling;
				var next = row.nextElementSibling;
				// Always the neighbour that moves: detaching the dragged row would drop its pointer capture.
				if ( prev && top < prev.offsetTop + prev.offsetHeight / 2 ) {
					flip( container, function () {
						container.insertBefore( prev, row.nextElementSibling );
					}, row );
				} else if ( next && top + row.offsetHeight > next.offsetTop + next.offsetHeight / 2 ) {
					flip( container, function () {
						container.insertBefore( next, row );
					}, row );
				} else {
					break;
				}
			}
			row.style.transform = 'translateY(' + translate() + 'px)';
		}

		function autoScroll() {
			if ( ! drag ) {
				return;
			}
			var speed = 0;
			if ( drag.clientY < SCROLL_EDGE ) {
				speed = -( SCROLL_EDGE - drag.clientY ) / 4;
			} else if ( drag.clientY > window.innerHeight - SCROLL_EDGE ) {
				speed = ( drag.clientY - ( window.innerHeight - SCROLL_EDGE ) ) / 4;
			}
			if ( speed ) {
				window.scrollBy( 0, speed );
				update();
			}
			drag.frame = window.requestAnimationFrame( autoScroll );
		}

		function end() {
			if ( ! drag ) {
				return;
			}
			var row    = drag.row;
			var offset = translate();
			var moved  = row.previousElementSibling !== drag.startPrev;
			window.cancelAnimationFrame( drag.frame );
			drag = null;

			container.classList.remove( 'is-sorting' );
			row.style.transform = '';
			if ( offset && ! prefersReducedMotion() && row.animate ) {
				row.animate(
					[ { transform: 'translateY(' + offset + 'px)' }, { transform: 'none' } ],
					{ duration: DURATION, easing: EASING }
				).onfinish = function () {
					row.classList.remove( 'is-dragging' );
				};
			} else {
				row.classList.remove( 'is-dragging' );
			}
			if ( moved ) {
				notifyChange( container );
			}
		}

		container.addEventListener( 'pointerdown', function ( e ) {
			var handle = e.target.closest( '[data-flipfield-filters-handle]' );
			if ( ! handle || 0 !== e.button || drag ) {
				return;
			}
			var row = handle.closest( '[data-flipfield-filters-row]' );
			e.preventDefault();
			handle.setPointerCapture( e.pointerId );
			cancelAnimations( row );

			drag = {
				row: row,
				clientY: e.clientY,
				startPageY: e.clientY + window.scrollY,
				startTop: row.offsetTop,
				startPrev: row.previousElementSibling,
				frame: 0,
			};
			row.classList.add( 'is-dragging' );
			container.classList.add( 'is-sorting' );
			drag.frame = window.requestAnimationFrame( autoScroll );
		} );

		container.addEventListener( 'pointermove', function ( e ) {
			if ( drag ) {
				drag.clientY = e.clientY;
				update();
			}
		} );
		container.addEventListener( 'pointerup', end );
		container.addEventListener( 'pointercancel', end );
		container.addEventListener( 'lostpointercapture', end );
	}

	/**
	 * Rows with a drag handle, arrow buttons and a remove button, marked like the filter rows (data-flipfield-filters-row,
	 * -handle, -move, -remove). onUpdate runs after a removal. add( html ) appends a row; "__INDEX__" in it gets an index
	 * unique within this submit (the server reindexes rows on save).
	 */
	function sortable( container, onUpdate ) {
		bindDrag( container );

		container.addEventListener( 'click', function ( e ) {
			var row = e.target.closest( '[data-flipfield-filters-row]' );
			if ( ! row || row.parentNode !== container ) {
				return;
			}
			if ( e.target.closest( '[data-flipfield-filters-remove]' ) ) {
				removeRow( container, row );
				if ( onUpdate ) {
					onUpdate();
				}
				notifyChange( container );
				return;
			}
			var move = e.target.closest( '[data-flipfield-filters-move]' );
			if ( move ) {
				var up = 'up' === move.dataset.flipfieldFiltersMove;
				if ( up && row.previousElementSibling ) {
					flip( container, function () {
						container.insertBefore( row, row.previousElementSibling );
					} );
				} else if ( ! up && row.nextElementSibling ) {
					flip( container, function () {
						container.insertBefore( row.nextElementSibling, row );
					} );
				}
				move.focus();
				notifyChange( container );
			}
		} );

		return {
			add: function ( html ) {
				html = html.replace( /__INDEX__/g, String( nextIndex++ ) );
				flip( container, function () {
					container.insertAdjacentHTML( 'beforeend', html );
				} );
				notifyChange( container );
				return container.lastElementChild;
			},
		};
	}

	// For other sortable lists of the grid form, e.g. an extension's.
	window.FlipfieldFiltersAdmin = { sortable: sortable };

	// Default order: a custom field sort is offered only while ticked under "Sorting offered to visitors".
	function syncDefaultSort() {
		var select = document.querySelector( '[data-flipfield-filters-default-sort]' );
		if ( ! select ) {
			return;
		}
		var ticked = {};
		document.querySelectorAll( 'input[name="sorts[]"]:checked' ).forEach( function ( box ) {
			ticked[ box.value ] = true;
		} );
		select.querySelectorAll( 'option[data-field-sort]' ).forEach( function ( option ) {
			option.hidden   = ! ticked[ option.value ];
			option.disabled = option.hidden;
		} );
		if ( select.selectedOptions[ 0 ] && select.selectedOptions[ 0 ].disabled ) {
			select.selectedIndex = select.querySelector( 'option:not([disabled])' ).index;
		}
		markDefaultSort( select.value );
	}

	// The default order is always in the visitors' menu: its box shows ticked and fixed, the others as they were.
	function markDefaultSort( value ) {
		var hidden = document.querySelector( '[data-flipfield-filters-default-sort-value]' );
		if ( hidden ) {
			hidden.value = value;
		}
		document.querySelectorAll( 'input[type="checkbox"][name="sorts[]"]' ).forEach( function ( box ) {
			var isDefault = box.value === value;
			if ( isDefault && undefined === box.dataset.wasChecked ) {
				box.dataset.wasChecked = box.checked ? '1' : '';
				box.checked            = true;
				box.disabled           = true;
			} else if ( ! isDefault && undefined !== box.dataset.wasChecked ) {
				box.checked  = '1' === box.dataset.wasChecked;
				box.disabled = false;
				delete box.dataset.wasChecked;
			}
			var mark = box.parentNode.querySelector( '[data-flipfield-filters-default-mark]' );
			if ( mark ) {
				mark.hidden = ! isDefault;
			}
		} );
	}

	// Sidebar width and sticky only mean something with the filters in a sidebar.
	document.addEventListener( 'change', function ( e ) {
		if ( 'sorts[]' === e.target.name || 'flipfield_filters-sorts' === e.target.id || e.target.matches( '[data-flipfield-filters-default-sort]' ) ) {
			syncDefaultSort();
		}
		if ( 'layout[filters_position]' === e.target.name ) {
			document.querySelector( '[data-flipfield-filters-sidebar-options]' ).hidden = 'top' === e.target.value;
		}
		if ( 'layout[sidebar_width]' === e.target.name ) {
			var picker = document.querySelector( '[data-flipfield-filters-position-picker]' );
			picker.className = picker.className.replace( /flipfield_filters-position-picker--\w+/, 'flipfield_filters-position-picker--' + e.target.value );
		}
	} );

	document.addEventListener( 'DOMContentLoaded', function () {
		var rows     = document.querySelector( '[data-flipfield-filters-rows]' );
		var template = document.querySelector( '[data-flipfield-filters-row-template]' );
		var addBtn   = document.querySelector( '[data-flipfield-filters-add-row]' );
		if ( ! rows || ! template || ! addBtn ) {
			return;
		}

		var uiLabels = {};
		try {
			uiLabels = JSON.parse( rows.dataset.uiLabels || '{}' );
		} catch ( e ) {
			uiLabels = {};
		}

		rows.querySelectorAll( '[data-flipfield-filters-row]' ).forEach( syncLabelPlaceholder );
		syncSources( rows, addBtn );
		var list = sortable( rows, function () {
			syncSources( rows, addBtn );
		} );

		addBtn.addEventListener( 'click', function () {
			list.add( template.innerHTML );
			syncSources( rows, addBtn );
			rows.lastElementChild.querySelector( '[data-flipfield-filters-source]' ).focus();
		} );

		rows.addEventListener( 'change', function ( e ) {
			var row = e.target.closest( '[data-flipfield-filters-row]' );
			if ( e.target.matches( '[data-flipfield-filters-source]' ) ) {
				syncLabelPlaceholder( row );
				syncSources( rows, addBtn );
			}
			if ( e.target.matches( '[data-flipfield-filters-source], [data-flipfield-filters-ui]' ) ) {
				syncRow( row, uiLabels, e.target.matches( '[data-flipfield-filters-source]' ) );
			}
			syncName( row );
		} );
		rows.addEventListener( 'input', function ( e ) {
			if ( e.target.matches( '[data-flipfield-filters-label]' ) ) {
				syncName( e.target.closest( '[data-flipfield-filters-row]' ) );
			}
		} );
		bindFolding( rows, addBtn );
	} );

	// A folded row's name: the label typed, else the source's; and its display, smaller.
	function syncName( row ) {
		var name    = row && row.querySelector( '[data-flipfield-filters-name]' );
		var display = row && row.querySelector( '[data-flipfield-filters-display]' );
		if ( ! name ) {
			return;
		}
		var label  = row.querySelector( '[data-flipfield-filters-label]' );
		var source = row.querySelector( '[data-flipfield-filters-source]' );
		var ui     = row.querySelector( '[data-flipfield-filters-ui]' );
		if ( ! source ) {
			return;
		}
		var option = source.options[ source.selectedIndex ];
		name.textContent    =( label && label.value.trim() ) || ( option && option.value ? option.text : '' );
		display.textContent = ui && ui.selectedOptions[ 0 ] ? ui.selectedOptions[ 0 ].text : '';
	}

	/**
	 * Folding: a folded row shows its grip, arrows and name only. Rows the admin unfolds stay so across saves in this
	 * tab (sessionStorage, by filter id); saved rows start folded, new ones open.
	 */
	function bindFolding( rows, addBtn ) {
		var key    = 'flipfield_filters_unfolded_' + ( new URLSearchParams( window.location.search ).get( 'edit' ) || '' );
		var allBar = document.querySelector( 'div[data-flipfield-filters-fold-all]' );
		var stored = [];
		try {
			stored = JSON.parse( window.sessionStorage.getItem( key ) || '[]' );
		} catch ( e ) {
			stored = [];
		}
		var idOf = function ( row ) {
			var input = row.querySelector( 'input[name$="[id]"]' );
			return input ? input.value : '';
		};
		var remember = function () {
			var open = [];
			rows.querySelectorAll( '[data-flipfield-filters-row]:not(.is-folded)' ).forEach( function ( row ) {
				if ( idOf( row ) ) {
					open.push( idOf( row ) );
				}
			} );
			try {
				window.sessionStorage.setItem( key, JSON.stringify( open ) );
			} catch ( e ) {}
		};
		var fold = function ( row, folded ) {
			// A filter whose source is away has nothing to unfold.
			if ( row.hasAttribute( 'data-flipfield-filters-away' ) ) {
				return;
			}
			row.classList.toggle( 'is-folded', folded );
			row.querySelectorAll( 'button[data-flipfield-filters-fold]' ).forEach( function ( button ) {
				button.setAttribute( 'aria-expanded', folded ? 'false' : 'true' );
			} );
		};
		var syncBar = function () {
			if ( allBar ) {
				allBar.hidden = ! rows.children.length;
			}
		};

		rows.querySelectorAll( '[data-flipfield-filters-row]' ).forEach( function ( row ) {
			syncName( row );
			if ( stored.indexOf( idOf( row ) ) !== -1 ) {
				fold( row, false );
			}
		} );
		rows.addEventListener( 'click', function ( e ) {
			var button = e.target.closest( 'button[data-flipfield-filters-fold]' );
			if ( button ) {
				var row = button.closest( '[data-flipfield-filters-row]' );
				fold( row, ! row.classList.contains( 'is-folded' ) );
				remember();
			}
			// After a removal has faded out.
			window.setTimeout( syncBar, DURATION );
		} );
		if ( allBar ) {
			allBar.addEventListener( 'click', function ( e ) {
				var button = e.target.closest( 'button[data-flipfield-filters-fold-all]' );
				if ( button ) {
					rows.querySelectorAll( '[data-flipfield-filters-row]' ).forEach( function ( row ) {
						fold( row, '1' === button.dataset.flipfieldFiltersFoldAll );
					} );
					remember();
				}
			} );
		}
		// A field the browser rejects on save can't stay hidden in a folded row: its row opens to show it.
		var form = rows.closest( 'form' );
		if ( form ) {
			form.addEventListener( 'invalid', function ( e ) {
				var row = e.target.closest( '[data-flipfield-filters-row]' );
				if ( row && row.classList.contains( 'is-folded' ) ) {
					fold( row, false );
				}
			}, true );
		}
		addBtn.addEventListener( 'click', syncBar );
	}
} )( window, document );
