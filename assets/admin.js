/**
 * Flipfield Filters — shared admin UI behaviour.
 */
( function () {
	'use strict';

	var PREFIX = 'flipfield_filters-';

	// ── Dirty form: pulse the Save button, float it once the footer scrolls away ──
	function initDirtyTracking() {
		var form    = document.querySelector( '.' + PREFIX + 'tabbed-form' );
		var saveBtn = document.getElementById( PREFIX + 'save-btn' );
		if ( ! form || ! saveBtn ) {
			return;
		}

		// tabs.js rewrites these on every tab switch; they must never count as an edit.
		var IGNORED_FIELDS = [ '_wp_http_referer', 'active_tab' ];
		var HIDE_TRANSITION_MS = 350;

		var dirty         = false;
		var footerVisible = true;
		var floating      = false;
		var hideTimer     = null;
		var footer        = document.querySelector( '.' + PREFIX + 'shell__footer' );

		function serialize() {
			var pairs = [];
			new FormData( form ).forEach( function ( value, key ) {
				if ( IGNORED_FIELDS.indexOf( key ) === -1 ) {
					pairs.push( key + '=' + value );
				}
			} );
			// DOM order kept on purpose: reordering filter rows is a real change.
			return pairs.join( '&' );
		}
		var initialState = serialize();

		function updateFloating() {
			var shouldFloat = dirty && ! footerVisible;
			if ( shouldFloat === floating ) {
				return;
			}
			floating = shouldFloat;
			clearTimeout( hideTimer );

			if ( floating ) {
				// position:fixed toggles in the same style pass, so force the "from" state before animating in.
				saveBtn.classList.add( PREFIX + 'save-btn--floating', PREFIX + 'save-btn--floating-hidden' );
				void saveBtn.offsetWidth;
				requestAnimationFrame( function () {
					saveBtn.classList.remove( PREFIX + 'save-btn--floating-hidden' );
				} );
			} else {
				// A timer rather than transitionend, which can be skipped when the state flickers.
				saveBtn.classList.add( PREFIX + 'save-btn--floating-hidden' );
				hideTimer = setTimeout( function () {
					saveBtn.classList.remove( PREFIX + 'save-btn--floating', PREFIX + 'save-btn--floating-hidden' );
				}, HIDE_TRANSITION_MS );
			}
		}

		if ( footer && 'IntersectionObserver' in window ) {
			new IntersectionObserver( function ( entries ) {
				footerVisible = entries[ 0 ].isIntersecting;
				updateFloating();
			}, { rootMargin: '0px 0px -50px 0px' } ).observe( footer );
		}

		function checkDirty() {
			dirty = serialize() !== initialState;
			saveBtn.classList.toggle( PREFIX + 'save-btn--pulse', dirty );
			updateFloating();
		}
		form.addEventListener( 'input', checkDirty );
		form.addEventListener( 'change', checkDirty );

		form.addEventListener( 'submit', function () {
			dirty = false;
			saveBtn.classList.remove( PREFIX + 'save-btn--pulse', PREFIX + 'save-btn--floating', PREFIX + 'save-btn--floating-hidden' );
		} );

		window.addEventListener( 'beforeunload', function ( e ) {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );
	}

	// ── Toasts: close button + auto-dismiss ──────────────────────────────
	function initToasts() {
		var LEAVE_MS = 350;
		function dismiss( toast ) {
			toast.classList.add( 'is-leaving' );
			setTimeout( function () {
				toast.remove();
			}, LEAVE_MS );
		}
		document.querySelectorAll( '.' + PREFIX + 'toast' ).forEach( function ( toast ) {
			var close = toast.querySelector( '.' + PREFIX + 'toast__close' );
			if ( close ) {
				close.addEventListener( 'click', function () {
					dismiss( toast );
				} );
			}
			setTimeout( function () {
				dismiss( toast );
			}, 4000 );
		} );
	}

	// ── Destructive forms ask first; message comes from the data attribute ──
	document.addEventListener( 'submit', function ( e ) {
		var message = e.target.getAttribute && e.target.getAttribute( 'data-flipfield-filters-confirm' );
		if ( message && ! window.confirm( message ) ) {
			e.preventDefault();
		}
	} );

	// "Check all" / "Uncheck all" buttons: aria-controls names the list they act on.
	function initCheckAll() {
		document.querySelectorAll( '[data-flipfield-filters-check]' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				var list = document.getElementById( button.getAttribute( 'aria-controls' ) );
				if ( ! list ) {
					return;
				}
				var checked = 'all' === button.dataset.flipfieldFiltersCheck;
				list.querySelectorAll( 'input[type="checkbox"]:not(:disabled)' ).forEach( function ( box ) {
					box.checked = checked;
				} );
				// Lets the dirty tracking see the change, as a click on each box would.
				list.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} );
		} );
	}

	// ── "Your grids": copy a grid's shortcode ──────────────────────────────
	var COPY_ICON  = '<svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="7" y="7" width="10" height="10" rx="1.5"/><path d="M4 13V4.5A1.5 1.5 0 0 1 5.5 3H13"/></svg>';
	var CHECK_ICON = '<svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10l4 4 8-8"/></svg>';

	// navigator.clipboard needs a secure context, which plain-http dev sites lack: hence the textarea fallback.
	function copyText( text ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( text );
		}
		return new Promise( function ( resolve, reject ) {
			var textarea = document.createElement( 'textarea' );
			textarea.value = text;
			textarea.style.position = 'fixed';
			textarea.style.opacity = '0';
			document.body.appendChild( textarea );
			textarea.focus();
			textarea.select();
			try {
				if ( document.execCommand( 'copy' ) ) {
					resolve();
				} else {
					reject();
				}
			} catch ( err ) {
				reject( err );
			} finally {
				document.body.removeChild( textarea );
			}
		} );
	}

	// Delegated: one listener for every card's button.
	document.addEventListener( 'click', function ( e ) {
		var button = e.target.closest( '.' + PREFIX + 'copy-shortcode' );
		var code   = button ? button.parentElement.querySelector( 'code' ) : null;
		if ( ! code ) {
			return;
		}
		copyText( code.textContent ).then( function () {
			button.innerHTML = CHECK_ICON;
			button.classList.add( 'is-copied' );
			clearTimeout( button.flipfieldFiltersCopyTimeout );
			button.flipfieldFiltersCopyTimeout = setTimeout( function () {
				button.innerHTML = COPY_ICON;
				button.classList.remove( 'is-copied' );
			}, 1500 );
		} );
	} );

	// A button leading to a section of the same page ("PRO version" on "Your grids"): a smooth scroll, the only motion
	// on screen then; a jump for visitors who ask for less motion.
	document.addEventListener( 'click', function ( e ) {
		var link   = e.target.closest( 'a.' + PREFIX + 'buy[href^="#"]' );
		var target = link ? document.getElementById( link.getAttribute( 'href' ).slice( 1 ) ) : null;
		if ( ! target ) {
			return;
		}
		e.preventDefault();
		var reduced = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		target.scrollIntoView( { behavior: reduced ? 'auto' : 'smooth' } );
		history.replaceState( null, '', link.getAttribute( 'href' ) );
		// Focus follows to the section, as a jump to an anchor does: the button keeps no focus ring.
		if ( ! target.hasAttribute( 'tabindex' ) ) {
			target.setAttribute( 'tabindex', '-1' );
		}
		target.focus( { preventScroll: true } );
	} );

	document.addEventListener( 'DOMContentLoaded', function () {
		initDirtyTracking();
		initCheckAll();
		initToasts();
	} );
	// "Your grids": search by name and pages of cards, both toggling each card's [hidden]. Every card is on the page,
	// so a search finds grids on any page; while searching, the search alone decides and the page buttons hide.
	document.addEventListener( 'DOMContentLoaded', function () {
		var cards      = document.querySelectorAll( '.flipfield_filters-card' );
		var input      = document.querySelector( '.flipfield_filters-grids-search__input' );
		var clear      = document.querySelector( '.flipfield_filters-grids-search__clear' );
		var empty      = document.querySelector( '.flipfield_filters-grids-search__empty' );
		var pagination = document.querySelector( '.flipfield_filters-grids-pagination' );
		if ( ! cards.length ) {
			return;
		}
		var currentPage = 1;

		function matches( card, query ) {
			var name = card.querySelector( '.flipfield_filters-card__name' );
			return ! query || !! ( name && name.textContent.toLowerCase().indexOf( query ) !== -1 );
		}

		function controls() {
			if ( ! pagination ) {
				return;
			}
			var pages = pagination.querySelectorAll( '.flipfield_filters-grids-pagination__page' );
			pages.forEach( function ( button ) {
				var current = parseInt( button.dataset.page, 10 ) === currentPage;
				button.classList.toggle( 'is-current', current );
				button.setAttribute( 'aria-current', current ? 'page' : 'false' );
			} );
			pagination.querySelector( '.flipfield_filters-grids-pagination__prev' ).disabled = currentPage <= 1;
			pagination.querySelector( '.flipfield_filters-grids-pagination__next' ).disabled = currentPage >= pages.length;
		}

		function render() {
			var query     = input ? input.value.trim().toLowerCase() : '';
			var searching = '' !== query;
			var any       = false;
			cards.forEach( function ( card ) {
				var visible = matches( card, query ) && ( searching || String( currentPage ) === card.dataset.page );
				card.hidden = ! visible;
				any         = any || visible;
			} );
			if ( empty ) {
				empty.hidden = ! searching || any;
			}
			if ( clear ) {
				clear.hidden = ! searching;
			}
			if ( pagination ) {
				pagination.hidden = searching;
			}
			if ( ! searching ) {
				controls();
			}
		}

		function goTo( page ) {
			currentPage = page;
			render();
			// The cards back in view, should the switch have moved them off screen.
			document.querySelector( '.flipfield_filters-cards' ).scrollIntoView( { block: 'nearest' } );
		}

		if ( input ) {
			input.addEventListener( 'input', render );
		}
		if ( clear ) {
			clear.addEventListener( 'click', function () {
				input.value = '';
				render();
				input.focus();
			} );
		}
		if ( pagination ) {
			pagination.addEventListener( 'click', function ( e ) {
				var page = e.target.closest( '.flipfield_filters-grids-pagination__page' );
				if ( page ) {
					goTo( parseInt( page.dataset.page, 10 ) );
				} else if ( e.target.closest( '.flipfield_filters-grids-pagination__prev' ) ) {
					goTo( currentPage - 1 );
				} else if ( e.target.closest( '.flipfield_filters-grids-pagination__next' ) ) {
					goTo( currentPage + 1 );
				}
			} );
		}
		render();
	} );
} )();
