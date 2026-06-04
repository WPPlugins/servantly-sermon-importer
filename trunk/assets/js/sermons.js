/**
 * CCLA Sermon Archive — AJAX filtering, sorting, and load-more.
 *
 * Reads filter state from the dropdowns, fetches from the REST API,
 * and renders sermon cards without a page reload.
 */
( function () {
	'use strict';

	/* ── Config ──────────────────────────────────────────────────────────── */
	const API     = window.servantlySermons.restUrl;
	const NONCE   = window.servantlySermons.nonce;

	/* ── State ───────────────────────────────────────────────────────────── */
	let currentPage  = 1;
	let totalPages   = 1;
	let isLoading    = false;
	let activeParams = {};

	/* ── DOM refs ────────────────────────────────────────────────────────── */
	const selSpeaker = document.getElementById( 'servantly-filter-speaker' );
	const selBook    = document.getElementById( 'servantly-filter-book' );
	const selSeries  = document.getElementById( 'servantly-filter-series' );
	const selYear    = document.getElementById( 'servantly-filter-year' );
	const selSort    = document.getElementById( 'servantly-filter-sort' );
	const grid       = document.getElementById( 'servantly-results' );
	const loadMore   = document.getElementById( 'servantly-load-more' );
	const noResults  = document.getElementById( 'servantly-no-results' );

	if ( ! grid ) return;

	/* ── Bootstrap ───────────────────────────────────────────────────────── */
	init();

	async function init() {
		await populateFilters();
		await fetchSermons( true );
	}

	/* ── Populate filter dropdowns via /filters endpoint ─────────────────── */
	async function populateFilters() {
		try {
			const res  = await apiFetch( API + '/filters' );
			const data = await res.json();

			appendGroupedOrFlatFilterOptions( selSpeaker, data.speakers || [] );
			appendGroupedOrFlatFilterOptions( selBook, data.books || [] );
			appendOptions( selSeries, data.series || [] );
			appendYears( selYear, data.years || [] );
		} catch ( e ) {
			// Non-fatal — dropdowns stay at "All X" defaults.
		}
	}

	function appendOptions( select, items ) {
		items.forEach( function ( item ) {
			const opt   = document.createElement( 'option' );
			opt.value   = item.slug;
			opt.textContent = item.label;
			select.appendChild( opt );
		} );
	}

	/**
	 * Speaker / book filters: flat { label, slug }[] or grouped { group, options[] }[] from REST.
	 */
	function appendGroupedOrFlatFilterOptions( select, payload ) {
		if ( ! select || ! payload || ! payload.length ) {
			return;
		}
		const first = payload[0];
		const isGrouped = first && Object.prototype.hasOwnProperty.call( first, 'options' ) && Array.isArray( first.options );
		if ( ! isGrouped ) {
			appendOptions( select, payload );
			return;
		}
		payload.forEach( function ( block ) {
			if ( ! block.options || ! block.options.length ) {
				return;
			}
			if ( block.group ) {
				const og = document.createElement( 'optgroup' );
				og.label = block.group;
				block.options.forEach( function ( item ) {
					const opt = document.createElement( 'option' );
					opt.value = item.slug;
					opt.textContent = item.label;
					og.appendChild( opt );
				} );
				select.appendChild( og );
			} else {
				appendOptions( select, block.options );
			}
		} );
	}

	function appendYears( select, years ) {
		years.forEach( function ( year ) {
			const opt   = document.createElement( 'option' );
			opt.value   = year;
			opt.textContent = year;
			select.appendChild( opt );
		} );
	}

	/* ── Filter change handlers ─────────────────────────────────────────── */
	[ selSpeaker, selBook, selSeries, selYear, selSort ].forEach( function ( el ) {
		if ( el ) {
			el.addEventListener( 'change', function () {
				fetchSermons( true );
			} );
		}
	} );

	loadMore && loadMore.addEventListener( 'click', function () {
		fetchSermons( false );
	} );

	/* ── Core fetch ─────────────────────────────────────────────────────── */
	async function fetchSermons( reset ) {
		if ( isLoading ) return;
		isLoading = true;

		if ( loadMore ) {
			loadMore.disabled = true;
		}

		if ( reset ) {
			currentPage = 1;
			grid.setAttribute( 'aria-busy', 'true' );
			grid.innerHTML = '<div class="servantly-loading"><span class="servantly-spinner"></span></div>';
			loadMore.hidden  = true;
			noResults.hidden = true;
		}

		const params = buildParams();
		activeParams = params;

		try {
			const res  = await apiFetch( API + '/sermons?' + new URLSearchParams( params ).toString() );
			const data = await res.json();

			totalPages = data.total_pages || 1;

			if ( reset ) {
				grid.innerHTML = '';
			} else {
				grid.querySelector( '.servantly-loading' ) && grid.querySelector( '.servantly-loading' ).remove();
			}

			if ( ! data.sermons || data.sermons.length === 0 ) {
				if ( currentPage === 1 ) {
					noResults.hidden = false;
				}
				loadMore.hidden = true;
			} else {
				data.sermons.forEach( function ( sermon ) {
					grid.appendChild( buildCard( sermon ) );
				} );

				noResults.hidden = true;
				currentPage++;
				loadMore.hidden = currentPage > totalPages;
			}
		} catch ( e ) {
			grid.innerHTML = '<p class="servantly-sermons__grid-error">' + ( window.servantlySermons && window.servantlySermons.loadErrorLabel ? window.servantlySermons.loadErrorLabel : 'Could not load sermons. Please try again.' ) + '</p>';
		} finally {
			isLoading = false;
			if ( loadMore ) {
				loadMore.disabled = false;
			}
			grid.setAttribute( 'aria-busy', 'false' );
		}
	}

	function buildParams() {
		return {
			speaker  : selSpeaker ? selSpeaker.value : '',
			book     : selBook    ? selBook.value    : '',
			series   : selSeries  ? selSeries.value  : '',
			year     : selYear    ? selYear.value     : '',
			sort     : selSort    ? selSort.value     : 'date_desc',
			page     : currentPage,
		};
	}

	/* ── Build a sermon card DOM node ───────────────────────────────────── */
	function buildCard( sermon ) {
		const a = document.createElement( 'a' );
		a.className   = 'servantly-card';
		a.href        = sermon.permalink;

		const thumbImg = sermon.thumbnail
			? '<img src="' + escAttr( sermon.thumbnail ) + '" alt="" loading="lazy" decoding="async" class="servantly-card__thumb-img">'
			: '';

		a.innerHTML = [
			'<div class="servantly-card__thumb">',
			thumbImg,
			'  <span class="servantly-card__play" aria-hidden="true"><svg viewBox="0 0 60 60" width="48" height="48" xmlns="http://www.w3.org/2000/svg"><circle cx="30" cy="30" r="29" fill="rgba(0,0,0,0.55)" stroke="rgba(255,255,255,0.85)" stroke-width="2"/><polygon points="24,18 24,42 45,30" fill="white"/></svg></span>',
			'</div>',
			'<div class="servantly-card__body">',
			sermon.scripture
				? '<p class="servantly-card__scripture">' + escHtml( sermon.scripture ) + '</p>'
				: '',
			'<h3 class="servantly-card__title">' + escHtml( sermon.title ) + '</h3>',
			'<p class="servantly-card__meta">',
			sermon.series
				? '<span class="servantly-card__series">' + escHtml( sermon.series ) + '</span>'
				: '',
			sermon.speaker
				? '<span class="servantly-card__speaker">' + escHtml( sermon.speaker ) + '</span>'
				: '',
			'<span class="servantly-card__date">' + escHtml( sermon.date ) + '</span>',
			'</p>',
			'</div>',
		].join( '' );

		return a;
	}

	/* ── Helpers ────────────────────────────────────────────────────────── */
	function apiFetch( url ) {
		return fetch( url, {
			headers: {
				'X-WP-Nonce': NONCE,
				'Accept'    : 'application/json',
			},
		} );
	}

	function escHtml( str ) {
		return String( str )
			.replace( /&/g,  '&amp;'  )
			.replace( /</g,  '&lt;'   )
			.replace( />/g,  '&gt;'   )
			.replace( /"/g,  '&quot;' )
			.replace( /'/g,  '&#039;' );
	}

	function escAttr( str ) {
		return String( str ).replace( /"/g, '&quot;' );
	}
}() );
