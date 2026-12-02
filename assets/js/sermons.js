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
	let shownSermons = [];
	let filterData   = null;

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

	const archivePage = grid.closest( '.servantly-sermons-page' );
	const listLayout  = !! ( archivePage && archivePage.classList.contains( 'servantly-sermons-page--list' ) );
	const magazine    = !! ( archivePage && archivePage.classList.contains( 'servantly-sermons-page--magazine' ) );

	/* ── Return visits ───────────────────────────────────────────────────────
	 * The list is built with JavaScript, so when a visitor goes back to this
	 * page and the browser reloads it, the filters, "load more" pages and
	 * scroll position would reset. The filters and the sermons already shown
	 * are kept in sessionStorage (this tab only) and redrawn straight away on
	 * a back/forward visit, or when a sermon page's back link asks for it, so
	 * the page opens at the same spot instead of loading at the top and then
	 * jumping. Fresh visits always start at the top. */
	const PATH_KEY    = window.location.pathname.replace( /\/+$/, '' ) + window.location.search;
	const STATE_KEY   = 'servantlySiArchive:' + PATH_KEY;
	const RESTORE_KEY = 'servantlySiArchiveRestore';
	const STATE_TTL   = 30 * 60 * 1000;
	const RESTORE_TTL = 60 * 1000;
	let lastCard      = null;

	function filterValues() {
		return {
			speaker : selSpeaker ? selSpeaker.value : '',
			book    : selBook    ? selBook.value    : '',
			series  : selSeries  ? selSeries.value  : '',
			year    : selYear    ? selYear.value    : '',
			sort    : selSort    ? selSort.value    : '',
		};
	}

	function saveState() {
		const state = {
			filters     : filterValues(),
			filterData  : filterData,
			sermons     : shownSermons,
			currentPage : currentPage,
			totalPages  : totalPages,
			pages       : Math.max( 1, currentPage - 1 ),
			scrollY     : window.scrollY,
			href        : lastCard ? lastCard.href : '',
			cardTop     : lastCard ? lastCard.top : null,
			time        : Date.now(),
		};
		try {
			window.sessionStorage.setItem( STATE_KEY, JSON.stringify( state ) );
		} catch ( e ) {
			// Storage full: keep the small version, which reloads the pages instead.
			try {
				state.sermons = null;
				window.sessionStorage.setItem( STATE_KEY, JSON.stringify( state ) );
			} catch ( e2 ) { /* storage unavailable */ }
		}
	}

	function isReturnVisit() {
		let back = false;
		try {
			const nav = window.performance && performance.getEntriesByType ? performance.getEntriesByType( 'navigation' )[0] : null;
			back = nav ? 'back_forward' === nav.type : !! ( performance.navigation && 2 === performance.navigation.type );
		} catch ( e ) { /* ignore */ }
		try {
			// Safari on the Mac can report a back visit as a reload here.
			back = back || !! ( window.navigation && navigation.activation && 'traverse' === navigation.activation.navigationType );
		} catch ( e ) { /* ignore */ }
		try {
			const requested = window.sessionStorage.getItem( RESTORE_KEY );
			if ( null !== requested ) {
				window.sessionStorage.removeItem( RESTORE_KEY );
				const parts = requested.split( '|' );
				back = back || ( parts[0] === window.location.pathname.replace( /\/+$/, '' ) && Date.now() - Number( parts[1] || 0 ) < RESTORE_TTL );
			}
		} catch ( e ) { /* ignore */ }
		return back;
	}

	function readState() {
		try {
			const state = JSON.parse( window.sessionStorage.getItem( STATE_KEY ) || 'null' );
			if ( state && state.filters && Date.now() - ( state.time || 0 ) < STATE_TTL ) {
				return state;
			}
		} catch ( e ) { /* ignore */ }
		return null;
	}

	function applyFilters( filters ) {
		[ [ selSpeaker, 'speaker' ], [ selBook, 'book' ], [ selSeries, 'series' ], [ selYear, 'year' ], [ selSort, 'sort' ] ].forEach( function ( pair ) {
			const select = pair[0];
			const value  = filters[ pair[1] ];
			if ( select && value && Array.prototype.some.call( select.options, function ( o ) { return o.value === value; } ) ) {
				select.value = value;
			}
		} );
	}

	function restoreScroll( state ) {
		const card = state.href
			? Array.prototype.find.call( grid.querySelectorAll( 'a.servantly-card' ), function ( a ) { return a.href === state.href; } )
			: null;
		const targetY = function () {
			if ( card && 'number' === typeof state.cardTop ) {
				return card.getBoundingClientRect().top + window.scrollY - state.cardTop;
			}
			return state.scrollY || 0;
		};
		window.scrollTo( 0, Math.max( 0, targetY() ) );
		const settled = window.scrollY;
		if ( card ) {
			card.focus( { preventScroll: true } );
		}
		// Fonts or images above may still change height; correct once unless the visitor has scrolled.
		window.setTimeout( function () {
			if ( window.scrollY === settled ) {
				window.scrollTo( 0, Math.max( 0, targetY() ) );
			}
		}, 350 );
	}

	function redrawFromState( state ) {
		renderFilters( state.filterData );
		filterData = state.filterData;
		applyFilters( state.filters );
		shownSermons = state.sermons;
		currentPage  = state.currentPage;
		totalPages   = state.totalPages;
		activeParams = buildParams();

		const cards = document.createDocumentFragment();
		shownSermons.forEach( function ( sermon, i ) {
			cards.appendChild( buildCard( sermon, 0 === i ) );
		} );
		grid.innerHTML = '';
		grid.appendChild( cards );
		noResults.hidden = true;
		loadMore.hidden  = currentPage > totalPages;
	}

	grid.addEventListener( 'click', function ( e ) {
		const card = e.target.closest ? e.target.closest( 'a.servantly-card' ) : null;
		if ( card && 0 === e.button && ! e.metaKey && ! e.ctrlKey && ! e.shiftKey && ! e.altKey ) {
			lastCard = { href: card.href, top: card.getBoundingClientRect().top };
			saveState();
		}
	} );
	window.addEventListener( 'pagehide', saveState );
	window.addEventListener( 'pageshow', function ( e ) {
		if ( e.persisted ) {
			// Restored as it was; a back link's restore request is not needed.
			try { window.sessionStorage.removeItem( RESTORE_KEY ); } catch ( err ) { /* ignore */ }
		}
	} );

	/* ── Bootstrap ───────────────────────────────────────────────────────── */
	init();

	async function init() {
		const state = isReturnVisit() ? readState() : null;
		if ( state && 'scrollRestoration' in window.history ) {
			window.history.scrollRestoration = 'manual';
		}

		if ( state && Array.isArray( state.sermons ) && state.sermons.length && state.filterData ) {
			redrawFromState( state );
			restoreScroll( state );
			return;
		}

		await populateFilters();

		if ( ! state ) {
			await fetchSermons( true );
			return;
		}

		applyFilters( state.filters );
		await fetchSermons( true );
		while ( currentPage <= state.pages && currentPage <= totalPages ) {
			const before = currentPage;
			await fetchSermons( false );
			if ( currentPage === before ) {
				break;
			}
		}
		restoreScroll( state );
	}

	/* ── Populate filter dropdowns via /filters endpoint ─────────────────── */
	async function populateFilters() {
		try {
			const res  = await apiFetch( API + '/filters' );
			const data = await res.json();

			renderFilters( data );
			filterData = data;
		} catch ( e ) {
			// Non-fatal — dropdowns stay at "All X" defaults.
		}
	}

	function renderFilters( data ) {
		appendGroupedOrFlatFilterOptions( selSpeaker, data.speakers || [] );
		appendGroupedOrFlatFilterOptions( selBook, data.books || [] );
		appendOptions( selSeries, data.series || [] );
		appendYears( selYear, data.years || [] );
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
				shownSermons   = [];
			} else {
				grid.querySelector( '.servantly-loading' ) && grid.querySelector( '.servantly-loading' ).remove();
			}

			if ( ! data.sermons || data.sermons.length === 0 ) {
				if ( currentPage === 1 ) {
					noResults.hidden = false;
				}
				loadMore.hidden = true;
			} else {
				data.sermons.forEach( function ( sermon, i ) {
					grid.appendChild( buildCard( sermon, reset && 0 === i ) );
				} );
				shownSermons = shownSermons.concat( data.sermons );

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
	function buildCard( sermon, isFirst ) {
		const a = document.createElement( 'a' );
		a.className   = 'servantly-card';
		a.href        = sermon.permalink;

		// The 640px image is letterboxed to 4:3, so it is only used where the thumbnail box is 16:9.
		// The large first card of the magazine layout keeps the full-size image.
		const useCardSize = sermon.thumbnail_card && ! listLayout && ! ( magazine && isFirst );
		const thumbSrc    = useCardSize ? sermon.thumbnail_card : sermon.thumbnail;

		const thumbImg = thumbSrc
			? '<img src="' + escAttr( thumbSrc ) + '" data-full="' + escAttr( sermon.thumbnail ) + '" alt="" loading="lazy" decoding="async" class="servantly-card__thumb-img is-loading">'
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
			sermon.duration
				? '<span class="servantly-card__duration">' + escHtml( sermon.duration ) + '</span>'
				: '',
			'</p>',
			'</div>',
		].join( '' );

		const img = a.querySelector( '.servantly-card__thumb-img' );
		if ( img ) {
			watchThumb( img );
		}

		return a;
	}

	/* ── Thumbnails ─────────────────────────────────────────────────────────
	 * Each image stays hidden over the card's plain background until it has
	 * fully loaded, so a slow connection never shows a half-drawn picture.
	 * There is no fade: browsers pause transitions in hidden tabs.
	 * If YouTube has no image at that size (it answers with a 120×90 grey
	 * placeholder), the full-size image is tried once, then the card keeps
	 * its plain background. */
	function watchThumb( img ) {
		function fallBack() {
			const full = img.getAttribute( 'data-full' );
			if ( ! img.hasAttribute( 'data-retried' ) && full && full !== img.getAttribute( 'src' ) ) {
				img.setAttribute( 'data-retried', '1' );
				img.src = full;
				return;
			}
			img.remove();
		}
		img.addEventListener( 'load', function () {
			if ( img.naturalWidth <= 120 && /(maxres|sd|hq|mq)default/.test( img.currentSrc || img.src ) ) {
				fallBack();
				return;
			}
			img.classList.remove( 'is-loading' );
		} );
		img.addEventListener( 'error', fallBack );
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
