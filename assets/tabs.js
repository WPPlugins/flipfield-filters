/**
 * Tabbed admin forms: shows one section at a time. No-op where the markup isn't present.
 */
( function () {
	'use strict';

	var PREFIX = 'flipfield_filters-';

	function activate( tabs, sections, id ) {
		tabs.forEach( function ( tab ) {
			var isActive = tab.dataset.tab === id;
			tab.classList.toggle( 'is-active', isActive );
			tab.setAttribute( 'aria-selected', isActive ? 'true' : 'false' );
		} );
		sections.forEach( function ( section ) {
			section.hidden = section.dataset.tab !== id;
		} );
	}

	// Keeps the URL reloadable at the active tab and lets a save reopen it: Settings reads core's
	// _wp_http_referer back, the grid form its own active_tab field.
	function persist( form, id ) {
		history.replaceState( null, '', location.pathname + location.search + '#' + id );
		var referer = form.querySelector( 'input[name="_wp_http_referer"]' );
		if ( referer ) {
			referer.value = referer.value.split( '#' )[ 0 ] + '#' + id;
		}
		var activeTab = form.querySelector( 'input[name="active_tab"]' );
		if ( activeTab ) {
			activeTab.value = id;
		}
	}

	// CSS can't tell when flex-wrap starts a new line; .is-row-start lets the divider rule skip it.
	function markRowStarts( tabs ) {
		var lastTop = null;
		tabs.forEach( function ( tab ) {
			tab.classList.toggle( 'is-row-start', tab.offsetTop !== lastTop );
			lastTop = tab.offsetTop;
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var bar  = document.querySelector( '.' + PREFIX + 'tabs' );
		var form = bar ? bar.closest( 'form' ) : null;
		if ( ! form ) {
			return;
		}

		var tabs     = Array.prototype.slice.call( bar.querySelectorAll( '.' + PREFIX + 'tabs__item' ) );
		var sections = Array.prototype.slice.call( form.querySelectorAll( ':scope > .' + PREFIX + 'section[data-tab]' ) );

		tabs.forEach( function ( tab ) {
			tab.addEventListener( 'click', function () {
				activate( tabs, sections, tab.dataset.tab );
				persist( form, tab.dataset.tab );
			} );
		} );

		// ResizeObserver, not window resize: collapsing the admin menu resizes the bar without resizing the window.
		if ( window.ResizeObserver ) {
			new ResizeObserver( function () {
				markRowStarts( tabs );
			} ).observe( bar );
		} else {
			markRowStarts( tabs );
		}

		var hashId  = location.hash.slice( 1 );
		var initial = tabs.some( function ( t ) { return t.dataset.tab === hashId; } ) ? hashId : tabs[ 0 ].dataset.tab;
		activate( tabs, sections, initial );
		form.classList.add( 'is-ready' );
		if ( hashId === initial ) {
			persist( form, initial );
		}

		// A required field inside a hidden tab blocks submit silently; reveal its tab so the browser can show why.
		form.addEventListener( 'invalid', function ( e ) {
			var section = e.target.closest( '.' + PREFIX + 'section[data-tab]' );
			if ( section && section.hidden ) {
				activate( tabs, sections, section.dataset.tab );
			}
		}, true );
	} );
} )();
