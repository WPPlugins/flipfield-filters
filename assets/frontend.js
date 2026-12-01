/**
 * Flipfield Filters — front-end controller.
 *
 * Progressive enhancement of the server-rendered grid: filter changes, pagination and "reset" fetch the
 * results from the REST endpoint and hand them to the animator, and the URL follows along (history API).
 * Without this script, the same form and links still work through full page loads.
 */
( function ( window, document ) {
	'use strict';

	var PREFIX       = 'flipfield_filters-';
	var DEBOUNCE_MS  = 80;
	// Typed values (search, numbers, dates) wait for a pause instead of fetching on every keystroke.
	var TYPING_MS    = 400;
	// Separates the two ends of a range value, e.g. budget=1000..5000 (a dash would clash with dates and negatives).
	var RANGE_SEP    = '..';
	var TYPED_TYPES  = [ 'search', 'text', 'number', 'date' ];
	// The animator's longest stagger: past the motion's duration plus this, every item has settled.
	var SETTLE_MS    = 300;
	// The grid fades out, jumps up while hidden, then fades back in with the new page.
	var VEIL_MS      = 200;

	function encode( value ) {
		// Commas stay literal: they separate values, same as the URLs the server builds.
		return encodeURIComponent( value ).replace( /%2C/gi, ',' );
	}

	function toQuery( pairs ) {
		return pairs.map( function ( pair ) {
			return encode( pair[ 0 ] ) + '=' + encode( pair[ 1 ] );
		} ).join( '&' );
	}

	/**
	 * @param {HTMLElement} root A grid, results rendered on their own, or a connected theme loop (data-flipfield-filters-loop),
	 *                           which has no endpoint: its updates come from the page itself, fetched as HTML.
	 */
	function Grid( root ) {
		this.slug = root.dataset.grid || root.dataset.flipfieldFiltersLoop;
		this.loop = ! root.dataset.grid;
		// Filters rendered apart from the results (flipfield_filters_render_filters()) are found by the grid slug.
		var panel = root.querySelector( '.' + PREFIX + 'filters' ) ? root : document.querySelector( '[data-flipfield-filters-for="' + this.slug + '"]' );

		this.root       = root;
		// Inside a page builder's preview, say: the address stays the editor's own.
		this.keepUrl    = !! root.closest( '[data-flipfield-filters-keep-url]' );
		this.panel      = panel;
		this.pageParam  = root.dataset.pageParam || 'pg';
		this.form       = panel ? panel.querySelector( '.' + PREFIX + 'filters' ) : null;
		this.items      = this.loop ? root : root.querySelector( '.' + PREFIX + 'items' );
		this.count      = root.querySelector( '.' + PREFIX + 'count' );
		this.active     = root.querySelector( '[data-flipfield-filters-active]' );
		this.empty      = root.querySelector( '.' + PREFIX + 'empty' );
		this.pagination = root.querySelector( '.' + PREFIX + 'pagination' );
		this.reset      = panel ? panel.querySelector( '.' + PREFIX + 'reset' ) : null;
		this.endpoint   = root.dataset.endpoint;
		this.motion     = {};
		this.controller = null;
		this.timer      = null;
		this.lastUrl    = null;
		// What's on screen, to tell a page change (items fade in place) from a filter change (items rearrange).
		this.page       = parseInt( new URLSearchParams( window.location.search ).get( this.pageParam ), 10 ) || 1;
		this.filtersKey = toQuery( this.statePairs().filters );

		try {
			this.motion = JSON.parse( root.dataset.motion || '{}' );
		} catch ( e ) {
			this.motion = {};
		}

		if ( ! this.items || ! ( this.endpoint || this.loop ) || ! window.fetch ) {
			return;
		}
		root.classList.add( 'is-enhanced' );
		this.bind();
		this.trackSidebar();
	}

	// A sticky sidebar's height, for the stylesheet: taller than the screen, it then sticks by its bottom.
	Grid.prototype.trackSidebar = function () {
		var form = this.form;
		if ( ! form || ! this.root.classList.contains( PREFIX + 'grid--sticky' ) || ! window.ResizeObserver ) {
			return;
		}
		new window.ResizeObserver( function () {
			form.style.setProperty( '--' + PREFIX + 'sidebar-h', form.offsetHeight + 'px' );
		} ).observe( form );
	};

	Grid.prototype.bind = function () {
		var self = this;

		if ( this.form ) {
			// Finding a value in a dropdown's list (bindMultiselects()) changes no filter.
			var finding = function ( e ) {
				return e.target.hasAttribute( 'data-flipfield-filters-multiselect-find' );
			};
			this.form.addEventListener( 'change', function ( e ) {
				if ( ! finding( e ) ) {
					self.schedule( DEBOUNCE_MS );
				}
			} );
			this.form.addEventListener( 'input', function ( e ) {
				if ( ! finding( e ) && TYPED_TYPES.indexOf( e.target.type ) !== -1 ) {
					self.schedule( TYPING_MS );
				}
			} );
			this.form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				self.load( 1, 'push' );
			} );
			// Fields of the form placed elsewhere (the sort menu beside the count): their events don't reach it.
			Array.prototype.forEach.call( this.form.elements, function ( el ) {
				if ( ! self.form.contains( el ) ) {
					el.addEventListener( 'change', function () {
						self.schedule( DEBOUNCE_MS );
					} );
				}
			} );
			this.bindMultiselects();
		}

		if ( this.reset ) {
			this.reset.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				self.clearForm();
				self.load( 1, 'push' );
			} );
		}

		// A chip leads to the results without its value: the form takes that state, then loads it.
		if ( this.active ) {
			this.active.addEventListener( 'click', function ( e ) {
				var link = e.target.closest( 'a[href]' );
				if ( ! link || e.metaKey || e.ctrlKey || e.shiftKey ) {
					return;
				}
				e.preventDefault();
				self.syncFormFromUrl( link.href );
				self.load( 1, 'push' );
			} );
		}

		if ( this.pagination ) {
			this.pagination.addEventListener( 'click', function ( e ) {
				var link = e.target.closest( 'a[data-page]' );
				if ( ! link ) {
					return;
				}
				e.preventDefault();
				// "Load more" adds below and stays put; one history entry per click would make "back" tedious.
				if ( link.hasAttribute( 'data-append' ) ) {
					self.load( parseInt( link.dataset.page, 10 ) || 1, 'replace', true );
					return;
				}
				self.load( parseInt( link.dataset.page, 10 ) || 1, 'push' );
				self.scrollToTop();
			} );
			this.pagination.addEventListener( 'submit', function ( e ) {
				var form = e.target.closest( '[data-flipfield-filters-page-jump]' );
				var input = form && form.querySelector( 'input[type="number"]' );
				if ( ! input ) {
					return;
				}
				e.preventDefault();
				var page = Math.min( Math.max( parseInt( input.value, 10 ) || 1, 1 ), parseInt( input.max, 10 ) || 1 );
				self.load( page, 'push' );
				self.scrollToTop();
			} );
		}

		// A loop's own pagination (or anything else the theme marks data-flipfield-filters-sync) loads in place too.
		if ( this.loop ) {
			document.addEventListener( 'click', function ( e ) {
				var link = e.target.closest( '[data-flipfield-filters-sync="' + self.slug + '"] a[href]' );
				if ( ! link || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || link.origin !== window.location.origin ) {
					return;
				}
				e.preventDefault();
				self.fetchPage( link.href, 'push' );
				self.scrollToTop();
			} );
		}

		window.addEventListener( 'popstate', function () {
			self.syncFormFromUrl();
			if ( self.loop ) {
				self.fetchPage( window.location.href, 'none' );
				return;
			}
			var page = parseInt( new URLSearchParams( window.location.search ).get( self.pageParam ), 10 ) || 1;
			self.load( page, 'none' );
		} );
	};

	// Text without accents or case, so "ines" finds "Inès".
	function plain( text ) {
		return String( text ).normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ).toLowerCase();
	}

	/**
	 * Dropdowns of checkboxes (templates/filters/multiselect.php): one open at a time, closed by a click outside or
	 * Escape, the button saying what is picked, and a field that narrows a long list.
	 */
	Grid.prototype.bindMultiselects = function () {
		var form  = this.form;
		var boxes = form.querySelectorAll( '[data-flipfield-filters-multiselect]' );
		if ( ! boxes.length ) {
			return;
		}
		var close = function ( box ) {
			if ( box.open ) {
				box.open = false;
			}
		};
		var summarize = function ( box ) {
			var value  = box.querySelector( '.' + PREFIX + 'multiselect__value' );
			var inputs = box.querySelectorAll( 'input[type="checkbox"], input[type="radio"]' );
			// Other fields behind such a button (a range…) are for whoever put them there to sum up.
			if ( ! value || ! inputs.length ) {
				return;
			}
			var picked = Array.prototype.filter.call( inputs, function ( input ) {
				return input.checked && '' !== input.value;
			} ).map( function ( input ) {
				return input.parentNode.dataset.label;
			} );
			value.textContent = picked.length ? picked[ 0 ] + ( picked.length > 1 ? ' +' + ( picked.length - 1 ) : '' ) : value.dataset.none;
		};
		boxes.forEach( function ( box ) {
			var find = box.querySelector( '[data-flipfield-filters-multiselect-find]' );
			if ( find ) {
				find.hidden = false;
				find.addEventListener( 'input', function () {
					var query = plain( find.value.trim() );
					box.querySelectorAll( '.' + PREFIX + 'choice' ).forEach( function ( choice ) {
						choice.classList.toggle( 'is-filtered-out', '' !== query && plain( choice.dataset.label || choice.textContent ).indexOf( query ) === -1 );
					} );
				} );
				// Enter would send the whole form.
				find.addEventListener( 'keydown', function ( e ) {
					if ( 'Enter' === e.key ) {
						e.preventDefault();
					}
				} );
			}
			box.addEventListener( 'toggle', function () {
				if ( ! box.open ) {
					if ( find && find.value ) {
						find.value = '';
						find.dispatchEvent( new Event( 'input' ) );
					}
					return;
				}
				boxes.forEach( function ( other ) {
					if ( other !== box ) {
						close( other );
					}
				} );
				// Opened near the screen's right edge: the list opens leftwards, under the button's end.
				var panel = box.querySelector( '.' + PREFIX + 'multiselect__panel' );
				box.classList.remove( 'is-end' );
				box.classList.toggle( 'is-end', panel.getBoundingClientRect().right > document.documentElement.clientWidth );
				// A mouse or keyboard goes straight to the field; on a touch screen, it would bring up the keyboard.
				if ( find && window.matchMedia( '(pointer: fine)' ).matches ) {
					find.focus();
				}
			} );
			box.addEventListener( 'keydown', function ( e ) {
				if ( 'Escape' === e.key && box.open ) {
					close( box );
					box.querySelector( 'summary' ).focus();
				}
			} );
			box.addEventListener( 'change', function () {
				summarize( box );
			} );
		} );
		document.addEventListener( 'click', function ( e ) {
			boxes.forEach( function ( box ) {
				if ( ! box.contains( e.target ) ) {
					close( box );
				}
			} );
		} );
		// Reset, back and forward change the boxes without a change event.
		form.addEventListener( 'flipfield-filters:form-sync', function () {
			boxes.forEach( summarize );
		} );
	};

	Grid.prototype.schedule = function ( delay ) {
		var self = this;
		clearTimeout( this.timer );
		this.timer = setTimeout( function () {
			self.load( 1, 'push' );
		}, delay );
	};

	/**
	 * Filter values as [name, "v1,v2"] pairs, plus the page's own unrelated query args, in form order.
	 */
	Grid.prototype.statePairs = function () {
		var preserved = [];
		var values    = {};
		var ranges    = {};
		var order     = [];
		if ( ! this.form ) {
			return { preserved: preserved, filters: [] };
		}
		Array.prototype.forEach.call( this.form.elements, function ( el ) {
			if ( ! el.name || el.disabled ) {
				return;
			}
			if ( el.hasAttribute( 'data-flipfield-filters-preserved' ) ) {
				preserved.push( [ el.name, el.value ] );
				return;
			}
			if ( ( 'checkbox' === el.type || 'radio' === el.type ) && ! el.checked ) {
				return;
			}
			if ( 'submit' === el.type ) {
				return;
			}
			var name = el.name.replace( /\[\]$/, '' );
			// The two inputs of a range (key[min], key[max]) make one "min..max" value.
			if ( el.dataset.rangeEnd ) {
				name = name.replace( /\[(min|max)\]$/, '' );
				if ( ! ranges[ name ] ) {
					ranges[ name ] = { min: '', max: '' };
					order.push( name );
				}
				ranges[ name ][ el.dataset.rangeEnd ] = el.value.trim();
				return;
			}
			if ( '' === el.value.trim() ) {
				return;
			}
			if ( ! values[ name ] ) {
				values[ name ] = [];
				order.push( name );
			}
			values[ name ].push( el.value.trim() );
		} );
		return {
			preserved: preserved,
			filters: order.map( function ( name ) {
				if ( ranges[ name ] ) {
					var range = ranges[ name ];
					return [ name, range.min || range.max ? range.min + RANGE_SEP + range.max : '' ];
				}
				return [ name, values[ name ].join( ',' ) ];
			} ).filter( function ( pair ) {
				return '' !== pair[ 1 ];
			} ),
		};
	};

	Grid.prototype.load = function ( page, historyMode, append ) {
		var self       = this;
		var pairs      = this.statePairs();
		var filtersKey = toQuery( pairs.filters );
		// Same filters, another page: the items fade in place instead of rearranging.
		var direction  = ! append && filtersKey === this.filtersKey && page !== this.page ? ( page > this.page ? 1 : -1 ) : 0;
		var params     = pairs.filters.slice();
		if ( page > 1 ) {
			params.push( [ this.pageParam, String( page ) ] );
		}
		// Without a paginated permalink (/page/2/): a filter change starts over, same as Url_State::base_url().
		var path     = window.location.pathname.replace( /\/page\/\d+\/?$/, '/' );
		var base     = path + ( pairs.preserved.length ? '?' + toQuery( pairs.preserved ) : '' );
		// Another page of the same filters: the counts shown still hold, and working them out is most of the request.
		var extra    = ( append ? [ [ '_append', '1' ] ] : [] ).concat( filtersKey === this.filtersKey ? [ [ '_counts', '0' ] ] : [] );
		var query    = toQuery( params.concat( [ [ '_base', base ] ], extra ) );
		var fallback = base + ( params.length ? ( base.indexOf( '?' ) === -1 ? '?' : '&' ) + toQuery( params ) : '' );
		if ( this.loop ) {
			this.fetchPage( fallback, historyMode );
			return;
		}
		var url      = this.endpoint + ( this.endpoint.indexOf( '?' ) === -1 ? '?' : '&' ) + query;

		// A blur after typing fires "change" for a state already requested. Compared without _counts, which the first
		// request changes: re-rendering the same items under a click on one of them swallowed that click.
		var stateUrl = fallback + ( append ? '#append' : '' );
		if ( 'push' === historyMode && stateUrl === this.lastUrl ) {
			return;
		}
		this.lastUrl = stateUrl;

		// A newer interaction always wins: the pending request is dropped instead of racing it.
		if ( this.controller ) {
			this.controller.abort();
		}
		this.controller = window.AbortController ? new window.AbortController() : null;
		this.setBusy( true );

		window.fetch( url, {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' },
			signal: this.controller ? this.controller.signal : undefined,
		} ).then( function ( response ) {
			if ( ! response.ok ) {
				throw new Error( 'HTTP ' + response.status );
			}
			return response.json();
		} ).then( function ( data ) {
			self.page       = data.page;
			self.filtersKey = filtersKey;
			self.render( data, append, direction );
			if ( ! self.keepUrl && ( 'push' === historyMode || 'replace' === historyMode ) ) {
				// Keep the existing state: WordPress' Interactivity API reloads the page on back/forward when
				// its own wpInteractivityId is missing from the entry.
				window.history[ 'push' === historyMode ? 'pushState' : 'replaceState' ]( Object.assign( {}, window.history.state, { flipfieldFilters: true } ), '', data.url );
			}
			self.setBusy( false );
		} ).catch( function ( error ) {
			if ( error && 'AbortError' === error.name ) {
				return;
			}
			// Anything unexpected: fall back to the plain page load the server always supports.
			window.console.error( 'Flipfield Filters:', error );
			window.location.href = fallback;
		} );
	};

	/**
	 * Connected loop: loads the page for this state, then takes the loop's items, the theme's synced parts and the
	 * filters' counts from it.
	 */
	Grid.prototype.fetchPage = function ( url, historyMode ) {
		var self = this;
		if ( 'push' === historyMode && url === this.lastUrl ) {
			return;
		}
		this.lastUrl = url;
		if ( this.controller ) {
			this.controller.abort();
		}
		this.controller = window.AbortController ? new window.AbortController() : null;
		this.setBusy( true );

		window.fetch( url, {
			credentials: 'same-origin',
			headers: { Accept: 'text/html' },
			signal: this.controller ? this.controller.signal : undefined,
		} ).then( function ( response ) {
			if ( ! response.ok ) {
				throw new Error( 'HTTP ' + response.status );
			}
			// WordPress may redirect (e.g. ?paged=2 to /page/2/): the address bar shows where it landed.
			url = response.url || url;
			return response.text();
		} ).then( function ( html ) {
			var doc  = new window.DOMParser().parseFromString( html, 'text/html' );
			var next = doc.querySelector( '[data-flipfield-filters-loop="' + self.slug + '"]' );
			if ( ! next ) {
				throw new Error( 'Loop not found in ' + url );
			}
			self.renderPage( doc, next );
			if ( ! self.keepUrl && ( 'push' === historyMode || 'replace' === historyMode ) ) {
				window.history[ 'push' === historyMode ? 'pushState' : 'replaceState' ]( Object.assign( {}, window.history.state, { flipfieldFilters: true } ), '', url );
			}
			self.setBusy( false );
		} ).catch( function ( error ) {
			if ( error && 'AbortError' === error.name ) {
				return;
			}
			window.console.error( 'Flipfield Filters:', error );
			window.location.href = url;
		} );
	};

	Grid.prototype.renderPage = function ( doc, next ) {
		var items = Array.prototype.filter.call( next.children, function ( el ) {
			return el.hasAttribute( 'data-id' );
		} ).map( function ( el ) {
			return { id: el.dataset.id, html: el.outerHTML };
		} );
		this.holdHeight();
		window.FlipfieldFilters.animate( this.items, items, this.motion );
		this.unveil();

		// The theme's own count, pagination…: matched by order on the page.
		var selector = '[data-flipfield-filters-sync="' + this.slug + '"]';
		var fresh    = doc.querySelectorAll( selector );
		document.querySelectorAll( selector ).forEach( function ( el, index ) {
			if ( fresh[ index ] ) {
				el.innerHTML = fresh[ index ].innerHTML;
			}
		} );

		var nextPanel = doc.querySelector( '[data-flipfield-filters-for="' + this.slug + '"]' );
		if ( nextPanel && this.form ) {
			this.syncCounts( nextPanel );
		}
		this.root.dispatchEvent( new CustomEvent( 'flipfield_filters:updated', { bubbles: true, detail: { items: items } } ) );
	};

	// Counts and hidden values as the fetched page shows them; values typed or picked meanwhile are left alone.
	Grid.prototype.syncCounts = function ( nextPanel ) {
		var nextReset = nextPanel.querySelector( '.' + PREFIX + 'reset' );
		if ( this.reset && nextReset ) {
			this.reset.hidden = nextReset.hidden;
			this.reset.href   = nextReset.href;
		}
		this.form.querySelectorAll( '[data-filter-id]' ).forEach( function ( box ) {
			var nextBox = nextPanel.querySelector( '[data-filter-id="' + box.dataset.filterId + '"]' );
			if ( ! nextBox ) {
				return;
			}
			box.querySelectorAll( 'input' ).forEach( function ( input ) {
				var nextInput = nextBox.querySelector( 'input[value="' + window.CSS.escape( input.value ) + '"]' );
				if ( ! nextInput ) {
					return;
				}
				var label     = input.parentNode;
				var nextLabel = nextInput.parentNode;
				var count     = label.querySelector( '.' + PREFIX + 'choice__count' );
				var nextCount = nextLabel.querySelector( '.' + PREFIX + 'choice__count' );
				if ( count && nextCount ) {
					count.textContent = nextCount.textContent;
				}
				label.classList.toggle( 'is-empty', nextLabel.classList.contains( 'is-empty' ) );
				label.hidden = nextLabel.hidden && ! input.checked;
			} );
			box.querySelectorAll( 'option' ).forEach( function ( option ) {
				var nextOption = nextBox.querySelector( 'option[value="' + window.CSS.escape( option.value ) + '"]' );
				if ( nextOption ) {
					option.textContent = nextOption.textContent;
					option.hidden      = nextOption.hidden && ! option.selected;
					option.disabled    = option.hidden;
				}
			} );
		} );
	};

	Grid.prototype.render = function ( data, append, direction ) {
		var items = data.items;
		if ( append ) {
			// Items already shown stay in place (the animator keeps them by id); the new page joins after them.
			var shown = Array.prototype.filter.call( this.items.children, function ( el ) {
				return el.matches( '.' + PREFIX + 'item:not([data-flipfield-filters-leaving])' );
			} ).map( function ( el ) {
				return { id: el.dataset.id, html: '' };
			} );
			items = shown.concat( items.filter( function ( item ) {
				return ! shown.some( function ( s ) {
					return String( s.id ) === String( item.id );
				} );
			} ) );
		}
		this.holdHeight();
		window.FlipfieldFilters.animate( this.items, items, this.motion, direction );
		this.unveil();

		if ( this.count ) {
			this.count.innerHTML = data.count_html;
		}
		if ( this.active ) {
			this.active.innerHTML = data.active_html || '';
			this.active.hidden    = ! data.active_html;
		}
		if ( this.empty ) {
			this.empty.hidden = items.length > 0;
		}
		if ( this.pagination ) {
			this.pagination.innerHTML = data.pagination_html;
			this.pagination.hidden    = ! data.pagination_html;
		}
		if ( this.reset ) {
			this.reset.hidden = ! data.has_active;
			this.reset.href   = data.reset_url;
		}
		this.renderCounts( data.counts || {} );
		this.root.dispatchEvent( new CustomEvent( 'flipfield_filters:updated', { bubbles: true, detail: data } ) );
	};

	// Same text as Renderer::format_count() in PHP.
	function formatCount( count ) {
		return '(' + count.toLocaleString( document.documentElement.lang || undefined ) + ')';
	}

	Grid.prototype.renderCounts = function ( counts ) {
		if ( ! this.form ) {
			return;
		}
		Object.keys( counts ).forEach( function ( filterId ) {
			var box = this.form.querySelector( '[data-filter-id="' + filterId + '"]' );
			if ( ! box ) {
				return;
			}
			var showCounts = box.hasAttribute( 'data-counts' );
			var hideEmpty  = box.hasAttribute( 'data-hide-empty' );
			box.querySelectorAll( 'input' ).forEach( function ( input ) {
				if ( ! ( input.value in counts[ filterId ] ) ) {
					return;
				}
				var count   = counts[ filterId ][ input.value ];
				var label   = input.parentNode;
				var countEl = label.querySelector( '.' + PREFIX + 'choice__count' );
				if ( showCounts && countEl ) {
					countEl.textContent = formatCount( count );
					label.classList.toggle( 'is-empty', 0 === count );
				}
				// Same rule as Renderer::empty_values(): a selected value stays, so it can still be unselected.
				if ( hideEmpty ) {
					label.hidden = 0 === count && ! input.checked;
				}
			} );
			box.querySelectorAll( 'option[data-label]' ).forEach( function ( option ) {
				if ( ! ( option.value in counts[ filterId ] ) ) {
					return;
				}
				var count = counts[ filterId ][ option.value ];
				if ( showCounts ) {
					option.textContent = option.dataset.label + ' ' + formatCount( count );
				}
				if ( hideEmpty ) {
					// Hidden alone isn't enough: some browsers still list hidden options.
					option.hidden   = 0 === count && ! option.selected;
					option.disabled = option.hidden;
				}
			} );
		}, this );
	};

	Grid.prototype.setBusy = function ( busy ) {
		this.root.classList.toggle( 'is-loading', busy );
		this.items.setAttribute( 'aria-busy', busy ? 'true' : 'false' );
	};

	Grid.prototype.clearForm = function () {
		if ( ! this.form ) {
			return;
		}
		Array.prototype.forEach.call( this.form.elements, function ( el ) {
			// The visitor's chosen order isn't a filter: it survives a reset.
			if ( el.hasAttribute( 'data-flipfield-filters-preserved' ) || el.hasAttribute( 'data-flipfield-filters-sort' ) ) {
				return;
			}
			if ( 'checkbox' === el.type || 'radio' === el.type ) {
				el.checked = 'radio' === el.type && '' === el.value;
			} else if ( 'SELECT' === el.tagName || TYPED_TYPES.indexOf( el.type ) !== -1 ) {
				el.value = '';
			}
		} );
		this.formSynced();
	};

	// Tells other scripts (e.g. a widget mirroring a field) that the script has just changed field values.
	Grid.prototype.formSynced = function () {
		this.form.dispatchEvent( new window.CustomEvent( 'flipfield-filters:form-sync', { bubbles: true } ) );
	};

	// Back/forward: the form has to show the state of the URL being restored (or of a chip's link).
	Grid.prototype.syncFormFromUrl = function ( url ) {
		if ( ! this.form ) {
			return;
		}
		var params = new URL( url || window.location.href ).searchParams;
		Array.prototype.forEach.call( this.form.elements, function ( el ) {
			if ( ! el.name || el.hasAttribute( 'data-flipfield-filters-preserved' ) ) {
				return;
			}
			if ( el.dataset.rangeEnd ) {
				var ends = ( params.get( el.name.replace( /\[(min|max)\]$/, '' ) ) || '' ).split( RANGE_SEP );
				el.value = ( 'min' === el.dataset.rangeEnd ? ends[ 0 ] : ends[ 1 ] ) || '';
				return;
			}
			if ( TYPED_TYPES.indexOf( el.type ) !== -1 ) {
				el.value = params.get( el.name ) || '';
				return;
			}
			var raw    = params.getAll( el.name ).concat( params.getAll( el.name.replace( /\[\]$/, '' ) ) );
			var values = raw.join( ',' ).split( ',' ).filter( Boolean );
			// A box whose value is a whole list (an extension's, e.g. favourites): on while its key has any value.
			if ( 'checkbox' === el.type && el.hasAttribute( 'data-flipfield-filters-list' ) ) {
				el.checked = values.length > 0;
			} else if ( 'checkbox' === el.type ) {
				el.checked = values.indexOf( el.value ) !== -1;
			} else if ( 'radio' === el.type ) {
				el.checked = values.length ? values[ 0 ] === el.value : '' === el.value;
			} else if ( 'SELECT' === el.tagName ) {
				el.value = values[ 0 ] || '';
			}
		} );
		this.formSynced();
	};

	/**
	 * Fewer results must not pull the page up under the visitor: the browser would clamp the scroll (a jump) and a
	 * sticky sidebar would slide away with its grid's end. The grid keeps the height the visitor's view needs; the
	 * space left below goes as they scroll back up.
	 */
	Grid.prototype.holdHeight = function () {
		var box  = this.root.querySelector( '.' + PREFIX + 'layout' ) || this.root;
		var doc  = document.documentElement;
		var rect = box.getBoundingClientRect();
		var held = this.held || ( this.held = { release: null } );
		var self = this;
		// Where the grid starts on the page, what sits after it, and the most it may stay at.
		held.top    = rect.top + window.scrollY;
		held.after  = doc.scrollHeight - ( rect.bottom + window.scrollY );
		held.height = Math.ceil( rect.height );
		box.style.minHeight = held.height + 'px';
		clearTimeout( held.timer );
		// Not while the new list is still moving in.
		if ( held.release ) {
			window.removeEventListener( 'scroll', held.release );
		} else {
			held.release = function () {
				var needed = window.scrollY + window.innerHeight - held.after - held.top;
				// A sticky sidebar stays put only while its grid reaches past its end.
				var form = self.form && box.contains( self.form ) ? self.form : null;
				if ( form && 'sticky' === window.getComputedStyle( form ).position ) {
					needed = Math.max( needed, window.scrollY + ( parseFloat( window.getComputedStyle( form ).top ) || 0 ) + form.offsetHeight - held.top );
				}
				needed = Math.ceil( Math.min( held.height, needed ) );
				// Lowered to what the view needs, never below it: dropping it to measure would clamp the scroll.
				box.style.minHeight = needed + 'px';
				if ( box.getBoundingClientRect().height <= needed + 1 && needed > 0 ) {
					return;
				}
				box.style.minHeight = '';
				window.removeEventListener( 'scroll', held.release );
				held.release = null;
			};
		}
		// Released once the items have settled, then step by step as the visitor scrolls up.
		held.timer = setTimeout( function () {
			if ( held.release ) {
				held.release();
				if ( held.release ) {
					window.addEventListener( 'scroll', held.release, { passive: true } );
				}
			}
		}, ( this.motion.duration || 0 ) + SETTLE_MS );
	};

	// No smooth scroll: scrolling while the items animate can bring on motion sickness. The jump happens out of sight.
	Grid.prototype.scrollToTop = function () {
		var root = this.root;
		var jump = function () {
			if ( root.getBoundingClientRect().top < 0 ) {
				root.scrollIntoView( { behavior: 'instant', block: 'start' } );
			}
			// The clicked page link is replaced: keyboard and screen reader users carry on from the grid's start.
			if ( ! root.hasAttribute( 'tabindex' ) ) {
				root.setAttribute( 'tabindex', '-1' );
			}
			root.focus( { preventScroll: true } );
		};
		if ( this.veil ) {
			return;
		}
		if ( root.getBoundingClientRect().top >= 0 || ! root.animate || window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
			jump();
			return;
		}
		this.veil = root.animate( [ { opacity: 1 }, { opacity: 0 } ], { duration: VEIL_MS, easing: 'ease-out', fill: 'forwards' } );
		this.veil.finished.then( jump, function () {} );
	};

	// Once the new page is in: the grid comes back, after its fade-out if that is still running.
	Grid.prototype.unveil = function () {
		var root = this.root;
		var veil = this.veil;
		if ( ! veil ) {
			return;
		}
		this.veil = null;
		veil.finished.then( function () {
			root.animate( [ { opacity: 0 }, { opacity: 1 } ], { duration: VEIL_MS, easing: 'ease-in' } );
			veil.cancel();
		}, function () {} );
	};

	/**
	 * The grids within a part of the page, once each: at load, and for any added later (a page builder's preview, a
	 * popup) by calling FlipfieldFilters.setup( element ). Extensions set up their parts on "flipfield_filters:setup".
	 */
	function setup( scope ) {
		scope = scope || document;
		scope.querySelectorAll( '.' + PREFIX + 'grid[data-endpoint], [data-flipfield-filters-loop]' ).forEach( function ( root ) {
			if ( ! root.flipfieldFilters ) {
				root.flipfieldFilters = new Grid( root );
			}
		} );
		document.dispatchEvent( new CustomEvent( 'flipfield_filters:setup', { detail: { scope: scope } } ) );
	}

	window.FlipfieldFilters       = window.FlipfieldFilters || {};
	window.FlipfieldFilters.setup = setup;

	document.addEventListener( 'DOMContentLoaded', function () {
		setup( document );
	} );

	// Full preview: nothing leaves the grid being tried for the rest of the site. On window, so links and forms a script
	// already handles (filters, pages, a gallery, an AJAX cart button) have had their turn.
	function inPreview() {
		return document.body.classList.contains( PREFIX + 'preview-page' );
	}
	window.addEventListener( 'click', function ( e ) {
		var link = e.target.closest ? e.target.closest( 'a[href]' ) : null;
		if ( link && ! e.defaultPrevented && inPreview() && '#' !== link.getAttribute( 'href' ).charAt( 0 ) ) {
			e.preventDefault();
		}
	} );
	window.addEventListener( 'submit', function ( e ) {
		if ( ! e.defaultPrevented && inPreview() ) {
			e.preventDefault();
		}
	} );
} )( window, document );
