/**
 * Grid form, Filters tab: the grid as the form's settings make it, unsaved, at half its size (Preview::render_draft()).
 * A picture to see what each setting changes, not a grid to use: it can't be clicked or reached with the keyboard.
 * The new page loads in a second frame, which replaces the first once drawn, so the preview never blanks.
 * Zoomed in (the magnifiers, or the wheel over it, up to its real size), the page outgrows the box, which keeps its
 * height: a hand moves it about.
 */
( function ( window, document ) {
	'use strict';

	// The page is laid out at twice the box's width (a desktop's), then drawn at this size, or larger zoomed in.
	var SCALE = 0.5;
	var ZOOM_MAX  = 1;
	var ZOOM_STEP = 0.1;
	var ZOOM_MS   = 200;
	// Wheel travel for one zoom step: a trackpad's many small moves add up to it, a mouse notch reaches it at once.
	var WHEEL_STEP = 60;
	// Typing a label waits for a pause; a pick shows at once.
	var TYPING_MS = 500;

	document.addEventListener( 'DOMContentLoaded', function () {
		var preview = document.querySelector( '[data-flipfield-filters-filters-preview]' );
		var form    = preview && preview.closest( 'form' );
		var section = preview && preview.closest( '.flipfield_filters-section' );
		if ( ! form || ! window.fetch ) {
			return;
		}
		var box     = preview.querySelector( '[data-box]' );
		var caption = preview.querySelector( '[data-caption]' );
		var zoomOut = preview.querySelector( '[data-zoom="-1"]' );
		var zoomIn  = preview.querySelector( '[data-zoom="1"]' );
		var timer   = null;
		var pending = null;
		var stale   = true;
		var shown   = null;
		// Where the page is drawn: its scale, and its top left corner in the box (0 or less).
		var view    = { zoom: SCALE, x: 0, y: 0 };
		var target  = SCALE;
		var anim    = null;

		function reduced() {
			return window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		}

		// The page's own size, before any scale.
		function pageSize() {
			return {
				width: box.clientWidth / SCALE,
				height: shown ? parseFloat( shown.style.height ) || 0 : 0,
			};
		}

		// Kept within the page: no empty band beside it, however far it is moved.
		function clamp() {
			var page = pageSize();
			view.x   = Math.min( 0, Math.max( box.clientWidth - page.width * view.zoom, view.x ) );
			view.y   = Math.min( 0, Math.max( box.clientHeight - page.height * view.zoom, view.y ) );
		}

		function draw() {
			clamp();
			if ( shown ) {
				// On whole screen pixels: a shift by a fraction of one leaves seams across what is drawn (a slider's handles).
				var dpr = window.devicePixelRatio || 1;
				shown.style.transform = 'translate(' + Math.round( view.x * dpr ) / dpr + 'px, ' + Math.round( view.y * dpr ) / dpr + 'px) scale(' + view.zoom + ')';
			}
			box.classList.toggle( 'is-zoomed', target > SCALE + 0.001 );
			if ( caption ) {
				caption.textContent = caption.dataset.caption.replace( '%d', Math.round( target * 100 ) ).replace( '%%', '%' );
			}
			zoomOut.disabled = target <= SCALE + 0.001;
			zoomIn.disabled  = target >= ZOOM_MAX - 0.001;
		}

		// From one size to another about a spot of the box (its middle by default), eased out, at once if motion is reduced.
		function zoomTo( next, cx, cy ) {
			target    = Math.min( ZOOM_MAX, Math.max( SCALE, Math.round( next * 10 ) / 10 ) );
			var from  = view.zoom;
			cx        = undefined === cx ? box.clientWidth / 2 : cx;
			cy        = undefined === cy ? box.clientHeight / 2 : cy;
			var px    = ( cx - view.x ) / from;
			var py    = ( cy - view.y ) / from;
			var start = null;
			if ( anim ) {
				window.cancelAnimationFrame( anim );
			}
			function step( now ) {
				start     = start || now;
				var t     = reduced() ? 1 : Math.min( 1, ( now - start ) / ZOOM_MS );
				view.zoom = from + ( target - from ) * ( 1 - Math.pow( 1 - t, 3 ) );
				view.x    = cx - px * view.zoom;
				view.y    = cy - py * view.zoom;
				draw();
				anim = t < 1 ? window.requestAnimationFrame( step ) : null;
			}
			anim = window.requestAnimationFrame( step );
		}

		zoomOut.addEventListener( 'click', function () {
			zoomTo( target - ZOOM_STEP );
		} );
		zoomIn.addEventListener( 'click', function () {
			zoomTo( target + ZOOM_STEP );
		} );

		// The wheel over the preview zooms about the pointer; at either end it stops there, the page never scrolls under it.
		var wheel = 0;
		box.addEventListener( 'wheel', function ( e ) {
			if ( ! e.deltaY ) {
				return;
			}
			e.preventDefault();
			var inward = e.deltaY < 0;
			if ( inward ? target >= ZOOM_MAX - 0.001 : target <= SCALE + 0.001 ) {
				wheel = 0;
				return;
			}
			// A line or page of scrolling (some mice) counts as a full step.
			wheel += 0 === e.deltaMode ? e.deltaY : e.deltaY * WHEEL_STEP;
			if ( Math.abs( wheel ) < WHEEL_STEP ) {
				return;
			}
			wheel    = 0;
			var rect = box.getBoundingClientRect();
			zoomTo( target + ( inward ? ZOOM_STEP : -ZOOM_STEP ), e.clientX - rect.left, e.clientY - rect.top );
		}, { passive: false } );

		// The hand: a drag anywhere on the box, the pointer kept even outside it.
		box.addEventListener( 'pointerdown', function ( e ) {
			if ( target <= SCALE + 0.001 || ( 'mouse' === e.pointerType && 0 !== e.button ) ) {
				return;
			}
			e.preventDefault();
			box.setPointerCapture( e.pointerId );
			box.classList.add( 'is-panning' );
			var last = { x: e.clientX, y: e.clientY };
			function move( ev ) {
				view.x += ev.clientX - last.x;
				view.y += ev.clientY - last.y;
				last    = { x: ev.clientX, y: ev.clientY };
				draw();
			}
			function end() {
				box.classList.remove( 'is-panning' );
				box.removeEventListener( 'pointermove', move );
				box.removeEventListener( 'pointerup', end );
				box.removeEventListener( 'pointercancel', end );
			}
			box.addEventListener( 'pointermove', move );
			box.addEventListener( 'pointerup', end );
			box.addEventListener( 'pointercancel', end );
		} );

		// The page's content: the document itself is at least as tall as the frame, so it would never shrink back.
		function content( frame ) {
			var doc = frame.contentDocument;
			return doc && doc.querySelector( '.flipfield_filters-preview-page__main' );
		}

		// Twice the box's width, shrunk by half: the page lays itself out as on a screen that wide.
		function size( frame ) {
			frame.style.width = ( box.clientWidth / SCALE ) + 'px';
			var main = content( frame );
			if ( main ) {
				var height = Math.ceil( main.getBoundingClientRect().bottom + ( parseFloat( frame.contentWindow.getComputedStyle( main.ownerDocument.body ).marginBottom ) || 0 ) );
				frame.style.height = height + 'px';
				// The whole page at half size; zoomed in, the box keeps that height and the page moves inside it.
				box.style.height   = Math.ceil( height * SCALE ) + 'px';
			}
			if ( frame === shown ) {
				draw();
			}
		}

		// The form as it stands, and the page to show it on (data-scheme, set by an extension's switch).
		function body() {
			var data = new window.FormData( form );
			if ( preview.dataset.scheme ) {
				data.append( 'flipfield_filters_preview_scheme', preview.dataset.scheme );
			}
			return data;
		}

		function load() {
			stale = false;
			if ( pending ) {
				pending.abort();
			}
			pending = window.AbortController ? new window.AbortController() : null;
			window.fetch( preview.dataset.flipfieldFiltersFiltersPreview, {
				method: 'POST',
				credentials: 'same-origin',
				body: body(),
				signal: pending ? pending.signal : undefined,
			} ).then( function ( response ) {
				return response.ok ? response.text() : Promise.reject( new Error( 'HTTP ' + response.status ) );
			} ).then( function ( html ) {
				var frame = document.createElement( 'iframe' );
				frame.className = 'flipfield_filters-filters-preview__frame';
				frame.setAttribute( 'title', preview.querySelector( 'p' ).textContent );
				frame.setAttribute( 'tabindex', '-1' );
				frame.setAttribute( 'aria-hidden', 'true' );
				// As tall as its page: nothing to scroll.
				frame.setAttribute( 'scrolling', 'no' );
				frame.style.width     = ( box.clientWidth / SCALE ) + 'px';
				// Drawn where the one it replaces is: same size, same spot.
				frame.style.transform = 'translate(' + view.x + 'px, ' + view.y + 'px) scale(' + view.zoom + ')';
				frame.addEventListener( 'load', function () {
					if ( shown && shown !== frame ) {
						shown.remove();
					}
					shown = frame;
					frame.classList.add( 'is-shown' );
					size( frame );
					// Images and fonts arriving later change its height.
					if ( window.ResizeObserver && content( frame ) ) {
						new window.ResizeObserver( function () {
							size( frame );
						} ).observe( content( frame ) );
					}
				} );
				frame.srcdoc = html;
				box.appendChild( frame );
			} ).catch( function ( error ) {
				if ( ! error || 'AbortError' !== error.name ) {
					window.console.error( 'Flipfield Filters preview:', error );
				}
			} );
		}

		// While the tab is hidden, only remembered: it loads once the tab shows again.
		function schedule( delay ) {
			stale = true;
			if ( section && section.hidden ) {
				return;
			}
			clearTimeout( timer );
			timer = setTimeout( load, delay );
		}

		form.addEventListener( 'change', function () {
			schedule( 0 );
		} );
		// A switch of the preview itself: no form change, so the page's "unsaved changes" warning stays out of it.
		preview.addEventListener( 'flipfield-filters:preview-refresh', function () {
			schedule( 0 );
		} );
		// Typed fields wait; others report a value set by a script (the Colours tab's theme colours, its reset).
		form.addEventListener( 'input', function ( e ) {
			schedule( e.target.matches( 'input[type="text"], input[type="number"], input:not([type])' ) ? TYPING_MS : 0 );
		} );
		if ( section && window.MutationObserver ) {
			new window.MutationObserver( function () {
				if ( ! section.hidden && stale ) {
					load();
				}
			} ).observe( section, { attributes: true, attributeFilter: [ 'hidden' ] } );
		}
		window.addEventListener( 'resize', function () {
			if ( shown ) {
				size( shown );
			}
		} );
		if ( ! section || ! section.hidden ) {
			load();
		}
	} );
} )( window, document );
