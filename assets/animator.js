/**
 * Flipfield Filters — animation engine.
 *
 * Moves a container from its current items to a new list (FLIP + Web Animations API): items present in both
 * glide to their new place, new ones fade and scale in, removed ones fade out where they stood. Works with any
 * layout, since it measures positions rather than computing them, and resumes cleanly when interrupted.
 */
( function ( window, document ) {
	'use strict';

	// Any child with an id: the plugin's items, or a connected theme loop's own markup.
	var ITEM_SELECTOR = '[data-id]';
	var LEAVING_ATTR  = 'data-flipfield-filters-leaving';
	var EASING        = 'cubic-bezier(.2, .8, .2, 1)';
	// Past this, a long list would start its last items too late to feel connected to the click.
	var MAX_TOTAL_STAGGER = 300;
	// Removed items fade out fast and early, so they are mostly gone before moving items cross their spot.
	var LEAVE_RATIO = 0.35;

	function prefersReducedMotion() {
		return window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	}

	function toElement( html ) {
		var template = document.createElement( 'template' );
		template.innerHTML = html.trim();
		return template.content.firstElementChild;
	}

	/**
	 * How items enter and leave. motion.effect names one; other scripts can add theirs to
	 * window.FlipfieldFilters.effects. enter() and leave() get { page, direction, index, motion } and return keyframes;
	 * page is true for a page change. Optional: pageStagger( motion ) to keep the stagger on page changes, leaveRatio
	 * for how much of the duration leaving takes.
	 */
	var effects = {
		default: {
			enter: function ( ctx ) {
				return [
					{ opacity: 0, transform: ctx.page ? 'none' : 'translateY(12px) scale(.94)' },
					{ opacity: 1, transform: 'none' },
				];
			},
			leave: function ( ctx ) {
				return [
					{ opacity: 1, transform: 'none' },
					{ opacity: 0, transform: ctx.page ? 'none' : 'scale(.9)' },
				];
			},
		},
	};

	function cancelAnimations( el ) {
		if ( el.getAnimations ) {
			el.getAnimations().forEach( function ( animation ) {
				animation.cancel();
			} );
		}
	}

	/**
	 * @param {HTMLElement} container Element whose direct children are the items.
	 * @param {Array<{id:number,html:string}>} next New items, in display order.
	 * @param {{duration:number, stagger:number, easing?:string, effect?:string}} motion
	 * @param {number} [direction] 1 or -1 for a move to the next or previous page: items fade in place, without
	 *                             moving, since a page sliding sideways can bring on motion sickness.
	 */
	function animate( container, next, motion, direction ) {
		var reduced  = prefersReducedMotion() || ! container.animate;
		var duration = reduced ? 0 : Math.max( 0, motion.duration || 0 );
		var stagger  = reduced ? 0 : Math.max( 0, motion.stagger || 0 );
		var easing   = motion.easing || EASING;
		var effect   = window.FlipfieldFilters.effects[ motion.effect ] || effects.default;

		// Leftovers of an interrupted run are already fading out; drop them rather than stack another run on top.
		container.querySelectorAll( '[' + LEAVING_ATTR + ']' ).forEach( function ( el ) {
			el.remove();
		} );

		var current = Array.prototype.filter.call( container.children, function ( el ) {
			return el.matches( ITEM_SELECTOR );
		} );
		var byId = {};
		current.forEach( function ( el ) {
			byId[ el.dataset.id ] = el;
		} );

		// FIRST: where everything is on screen right now, mid-animation included (rects include transforms).
		var containerRect = container.getBoundingClientRect();
		var first         = new Map();
		current.forEach( function ( el ) {
			first.set( el, el.getBoundingClientRect() );
		} );
		current.forEach( cancelAnimations );
		cancelAnimations( container );

		var nextIds = {};
		next.forEach( function ( item ) {
			nextIds[ String( item.id ) ] = true;
		} );
		var leaving = current.filter( function ( el ) {
			return ! nextIds[ el.dataset.id ];
		} );
		var entering = [];
		var nextEls  = next.map( function ( item ) {
			var el = byId[ String( item.id ) ];
			if ( ! el ) {
				el = toElement( item.html );
				entering.push( el );
			}
			return el;
		} );

		// Removed items leave the layout flow but stay painted exactly where they were while they fade.
		leaving.forEach( function ( el ) {
			var rect = first.get( el );
			el.setAttribute( LEAVING_ATTR, '' );
			el.setAttribute( 'aria-hidden', 'true' );
			el.style.position = 'absolute';
			el.style.margin   = '0';
			el.style.left     = ( rect.left - containerRect.left ) + 'px';
			el.style.top      = ( rect.top - containerRect.top ) + 'px';
			el.style.width    = rect.width + 'px';
			el.style.height   = rect.height + 'px';
		} );

		// Reorder in place: appendChild moves kept elements, so they never lose state (loaded images, focus).
		nextEls.forEach( function ( el ) {
			container.appendChild( el );
		} );
		leaving.forEach( function ( el ) {
			container.appendChild( el );
		} );
		// Lets a layout script place the new list (e.g. masonry) before it is measured.
		container.dispatchEvent( new window.CustomEvent( 'flipfield-filters:layout', { bubbles: true } ) );

		if ( ! duration ) {
			leaving.forEach( function ( el ) {
				el.remove();
			} );
			return;
		}

		// LAST + INVERT + PLAY.
		var page      = !! direction;
		// A page fades as one: no stagger, unless the effect wants it.
		var staggered = ! page || ( effect.pageStagger && effect.pageStagger( motion ) );
		var stepDelay = staggered && nextEls.length > 1 ? Math.min( stagger, MAX_TOTAL_STAGGER / ( nextEls.length - 1 ) ) : 0;
		var options   = function ( index ) {
			return { duration: duration, easing: easing, delay: index * stepDelay, fill: 'backwards' };
		};
		var context   = function ( index ) {
			return { page: page, direction: direction || 0, index: index, motion: motion };
		};

		nextEls.forEach( function ( el, index ) {
			if ( entering.indexOf( el ) !== -1 ) {
				el.animate( effect.enter( context( index ) ), options( index ) );
				return;
			}
			var from = first.get( el );
			var to   = el.getBoundingClientRect();
			var dx   = from.left - to.left;
			var dy   = from.top - to.top;
			// Translation only: scaling to absorb a row-height change would visibly stretch the item's text.
			if ( dx || dy ) {
				el.animate(
					[
						{ transform: 'translate(' + dx + 'px, ' + dy + 'px)' },
						{ transform: 'none' },
					],
					options( index )
				);
			}
		} );

		leaving.forEach( function ( el, index ) {
			var animation = el.animate(
				effect.leave( context( index ) ),
				{ duration: duration * ( effect.leaveRatio || LEAVE_RATIO ), easing: 'ease-out', fill: 'forwards' }
			);
			animation.onfinish = function () {
				el.remove();
			};
		} );

		// The container eases to its new height instead of making the page below it jump. Rows stay packed at the
		// top meanwhile: a grid or flex container would otherwise stretch them to the height in between.
		var toHeight = container.getBoundingClientRect().height;
		if ( Math.abs( toHeight - containerRect.height ) > 1 ) {
			container.animate(
				[ { height: containerRect.height + 'px', alignContent: 'start' }, { height: toHeight + 'px', alignContent: 'start' } ],
				{ duration: duration, easing: easing }
			);
		}
	}

	window.FlipfieldFilters         = window.FlipfieldFilters || {};
	window.FlipfieldFilters.animate = animate;
	window.FlipfieldFilters.effects = Object.assign( effects, window.FlipfieldFilters.effects || {} );
} )( window, document );
