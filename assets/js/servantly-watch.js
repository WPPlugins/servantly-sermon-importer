/* global servantlyWatch */
/**
 * Live-stream swap for the [servantly_watch] page.
 *
 * When the page loads in an "offline" state and the channel goes live,
 * this script detects it via the REST endpoint and swaps the main player
 * to the live stream without requiring a page refresh.
 *
 * Live pages also get an optional YouTube live-chat drawer (toggle on the
 * player edge); the chat iframe loads on first open with embed_domain set
 * to the visitor hostname.
 *
 * Uses the same adaptive polling rates and Page Visibility API pause/resume
 * as servantly-countdown.js. The server only queries YouTube during service-time
 * windows; when no times are saved, the REST response stays offline (no YT).
 * First live-status request runs immediately on load; returning to the tab uses
 * ?refresh=1 (server rate-limited) to avoid waiting on a stale offline cache.
 */
( function () {
	'use strict';

	const apiUrl  = ( window.servantlyWatch && window.servantlyWatch.liveApiUrl ) || '';
	const times   = ( window.servantlyWatch && window.servantlyWatch.times ) || [];
	const strings = ( window.servantlyWatch && window.servantlyWatch.strings ) || {};
	const iframe  = document.getElementById( 'servantly-watch-iframe' );
	const stage   = document.querySelector( '.servantly-watch__stage' );

	if ( ! stage ) { return; }

	const strShowChat  = strings.liveChatShow || 'Show live chat';
	const strHideChat  = strings.liveChatHide || 'Hide live chat';
	const strChatTitle = strings.liveChatTitle || 'YouTube live chat';

	function buildLiveChatIframeSrc( videoId, host ) {
		if ( ! videoId || ! host ) {
			return '';
		}
		return 'https://www.youtube.com/live_chat?v=' +
			encodeURIComponent( videoId ) +
			'&embed_domain=' +
			encodeURIComponent( host ) +
			'&dark_theme=1';
	}

	// ── Live chat drawer (delegated; works for SSR live markup & JS swap-to-live) ─

	if ( ! stage.dataset.cclaLiveChatBound ) {
		stage.dataset.cclaLiveChatBound = '1';
		stage.addEventListener( 'click', function ( ev ) {
			const btn = ev.target.closest( '.servantly-watch__chat-toggle' );
			if ( ! btn || ! stage.contains( btn ) ) {
				return;
			}
			const row = btn.closest( '.servantly-watch__live-row' );
			if ( ! row ) {
				return;
			}
			const shell    = row.querySelector( '.servantly-watch__live-chat-shell' );
			const chatFrame = row.querySelector( '.servantly-watch__live-chat-iframe' );
			const willOpen = ! row.classList.contains( 'servantly-watch__live-row--chat-open' );

			row.classList.toggle( 'servantly-watch__live-row--chat-open', willOpen );
			btn.setAttribute( 'aria-expanded', willOpen ? 'true' : 'false' );
			btn.setAttribute( 'aria-label', willOpen ? strHideChat : strShowChat );
			if ( shell ) {
				shell.setAttribute( 'aria-hidden', willOpen ? 'false' : 'true' );
			}

			if ( willOpen && chatFrame ) {
				const vid = chatFrame.getAttribute( 'data-video-id' );
				const host = window.location.hostname;
				if ( vid && host && ! chatFrame.getAttribute( 'src' ) ) {
					chatFrame.src = buildLiveChatIframeSrc( vid, host );
				}
			}
		} );
	}

	if ( ! iframe || ! apiUrl ) { return; }

	// If the page already loaded in a live state there is nothing to swap.
	const existingBadge = stage.querySelector( '.servantly-watch__badge' );
	if ( existingBadge && existingBadge.classList.contains( 'servantly-watch__badge--live' ) ) {
		return;
	}

	const GRACE_MS = 20 * 60 * 1000;
	let pollTimer  = null;

	function liveStatusFetchUrl( bustCache ) {
		if ( ! apiUrl ) {
			return '';
		}
		if ( ! bustCache ) {
			return apiUrl;
		}
		const sep = apiUrl.indexOf( '?' ) !== -1 ? '&' : '?';
		return apiUrl + sep + 'refresh=1';
	}

	// ── Scheduling helpers (mirrors servantly-countdown.js logic) ──────────────────

	function nextOccurrence( day, time ) {
		const now    = new Date();
		const parts  = time.split( ':' );
		const target = new Date( now );
		target.setHours( parseInt( parts[0], 10 ), parseInt( parts[1], 10 ), 0, 0 );
		let daysUntil = day - now.getDay();
		if ( daysUntil < 0 || ( daysUntil === 0 && target <= now ) ) {
			daysUntil += 7;
		}
		target.setDate( target.getDate() + daysUntil );
		return target;
	}

	function getNextService() {
		let nearest = null;
		times.forEach( function ( st ) {
			const date = nextOccurrence( parseInt( st.day, 10 ), st.time );
			if ( ! nearest || date < nearest.date ) {
				nearest = { label: st.label || '', date: date };
			}
		} );
		return nearest;
	}

	function inGracePeriod() {
		const now = Date.now();
		let inside = false;
		times.forEach( function ( st ) {
			const parts     = st.time.split( ':' );
			const target    = new Date();
			target.setHours( parseInt( parts[0], 10 ), parseInt( parts[1], 10 ), 0, 0 );
			const msElapsed = now - target.getTime();
			if (
				target.getDay() === parseInt( st.day, 10 ) &&
				msElapsed >= 0 &&
				msElapsed < GRACE_MS
			) {
				inside = true;
			}
		} );
		return inside;
	}

	function schedulePoll() {
		let interval;

		if ( inGracePeriod() ) {
			interval = 30 * 1000;
		} else {
			const next = getNextService();
			if ( ! next ) {
				// No service times configured — still poll live-status on a sane interval.
				interval = 2 * 60 * 1000;
			} else {
				const secsAway = Math.floor( ( next.date - Date.now() ) / 1000 );
				if ( secsAway > 6 * 3600 ) {
					interval = 30 * 60 * 1000;
				} else if ( secsAway > 30 * 60 ) {
					interval = 5 * 60 * 1000;
				} else if ( secsAway > 5 * 60 ) {
					interval = 2 * 60 * 1000;
				} else {
					interval = 30 * 1000;
				}
			}
		}

		pollTimer = setTimeout( pollLive, interval );
	}

	// ── Live swap ──────────────────────────────────────────────────────────────

	function injectLiveChatRow( videoId ) {
		if ( Number( window.servantlyWatch && window.servantlyWatch.liveChatEnabled ) === 0 ) {
			return;
		}
		if ( stage.querySelector( '.servantly-watch__live-row' ) || ! videoId ) {
			return;
		}
		const pw = stage.querySelector( '.servantly-watch__player-wrap' );
		if ( ! pw ) {
			return;
		}

		const liveRow = document.createElement( 'div' );
		liveRow.className = 'servantly-watch__live-row';
		const liveMain = document.createElement( 'div' );
		liveMain.className = 'servantly-watch__live-main';

		const btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'servantly-watch__chat-toggle';
		btn.setAttribute( 'aria-expanded', 'false' );
		btn.setAttribute( 'aria-controls', 'servantly-watch-live-chat-shell' );
		btn.setAttribute( 'aria-label', strShowChat );
		btn.innerHTML =
			'<span class="servantly-watch__chat-toggle-icon" aria-hidden="true">' +
			'<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">' +
			'<path d="M10 6L8.59 7.41 13.17 12l-4.58 4.59L10 18l6-6z"/></svg></span>';

		const shell = document.createElement( 'div' );
		shell.className = 'servantly-watch__live-chat-shell';
		shell.id = 'servantly-watch-live-chat-shell';
		shell.setAttribute( 'aria-hidden', 'true' );
		const inner = document.createElement( 'div' );
		inner.className = 'servantly-watch__live-chat-inner';
		const chatIframe = document.createElement( 'iframe' );
		chatIframe.className = 'servantly-watch__live-chat-iframe';
		chatIframe.id = 'servantly-watch-live-chat-iframe';
		chatIframe.title = strChatTitle;
		chatIframe.setAttribute( 'data-video-id', videoId );
		chatIframe.setAttribute( 'allow', 'autoplay; clipboard-write' );

		inner.appendChild( chatIframe );
		shell.appendChild( inner );
		stage.insertBefore( liveRow, pw );
		liveMain.appendChild( pw );
		liveMain.appendChild( btn );
		liveRow.appendChild( liveMain );
		liveRow.appendChild( shell );
	}

	function swapToLive( data ) {
		const videoId = data.video_id || '';

		// Swap the iframe to the live stream.
		const embedUrl = 'https://www.youtube.com/embed/' +
			encodeURIComponent( videoId ) +
			'?autoplay=1&rel=0&iv_load_policy=3&color=white&playsinline=1';
		injectLiveChatRow( videoId );
		iframe.src   = embedUrl;
		iframe.title = data.title || 'Live Stream';

		// Swap the badge to the live style.
		if ( existingBadge ) {
			existingBadge.className = 'servantly-watch__badge servantly-watch__badge--live';
			existingBadge.innerHTML =
				'<span class="servantly-watch__live-dot" aria-hidden="true"></span>Live Now';
		} else {
			// No badge existed (offline page had no badge) — insert one.
			const newBadge       = document.createElement( 'div' );
			newBadge.className   = 'servantly-watch__badge servantly-watch__badge--live';
			newBadge.innerHTML   =
				'<span class="servantly-watch__live-dot" aria-hidden="true"></span>Live Now';
			stage.insertBefore( newBadge, stage.firstChild );
		}

		// Update the title below the player if present.
		const titleEl = stage.querySelector( '.servantly-watch__player-title' );
		if ( titleEl && data.title ) {
			// Avoid innerHTML with API-provided strings (treat as plain text).
			titleEl.textContent = data.title;
		}

		// Clear the sub-line (speaker/scripture) since this is a live stream.
		const subEl = stage.querySelector( '.servantly-watch__player-sub' );
		if ( subEl ) { subEl.textContent = ''; }
	}

	// ── Poller ─────────────────────────────────────────────────────────────────

	function pollLive( bustCache ) {
		fetch( liveStatusFetchUrl( !! bustCache ) )
			.then( function ( r ) { return r.json(); } )
			.then( function ( data ) {
				if ( data && data.live ) {
					clearTimeout( pollTimer );
					swapToLive( data );
					return; // Stop polling — we're live.
				}
				schedulePoll();
			} )
			.catch( function () {
				schedulePoll(); // Network error — retry later.
			} );
	}

	// Pause polling when the tab is hidden; fire immediately on return.
	document.addEventListener( 'visibilitychange', function () {
		if ( document.hidden ) {
			clearTimeout( pollTimer );
		} else {
			clearTimeout( pollTimer );
			pollLive( true );
		}
	} );

	window.addEventListener( 'pageshow', function ( ev ) {
		if ( ! ev.persisted ) {
			return;
		}
		clearTimeout( pollTimer );
		pollLive( true );
	} );

	// ── Boot ───────────────────────────────────────────────────────────────────
	pollLive();
}() );

// ── Watch-card player swap ──────────────────────────────────────────────────
( function () {
	var watchIframe = document.getElementById( 'servantly-watch-iframe' );
	if ( ! watchIframe ) { return; }
	var watchStage = document.querySelector( '.servantly-watch__stage' );

	document.querySelectorAll( '.servantly-watch-card' ).forEach( function ( card ) {
		card.querySelector( '.servantly-watch-card__thumb-btn' ).addEventListener( 'click', function () {
			var embed = card.getAttribute( 'data-embed' );
			var title = card.getAttribute( 'data-title' );
			if ( ! embed ) { return; }

			watchIframe.src   = embed;
			watchIframe.title = title;

			var badge = watchStage.querySelector( '.servantly-watch__badge--recent' );
			if ( badge ) { badge.textContent = title; }

			watchStage.scrollIntoView( { behavior: 'smooth', block: 'start' } );

			document.querySelectorAll( '.servantly-watch-card' ).forEach( function ( c ) {
				c.classList.remove( 'servantly-watch-card--active' );
			} );
			card.classList.add( 'servantly-watch-card--active' );
		} );
	} );
}() );
