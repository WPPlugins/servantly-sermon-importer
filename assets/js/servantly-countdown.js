/* global servantlyCountdown */
/**
 * Countdown timer + live-status poller for [servantly_latest_sermon].
 *
 * - Ticks the countdown every second (noop while live state is active).
 * - Polls /servantly-si/v1/live-status at an adaptive rate:
 *     >6 hrs away   → every 30 minutes
 *     30 min–6 hrs  → every 5 minutes
 *     5–30 min away → every 2 minutes
 *     <5 min away   → every 30 seconds
 *     inside post-start grace (GRACE_MS) → every 30 seconds
 * - When live is detected: activates the pre-rendered live banner and swaps
 *   the hero — no page reload.
 * - When the stream ends: restores the hero to the sermon/countdown state
 *   using sermon data stored as data-* attributes — no page reload.
 * - Tab visibility and bfcache (pageshow) trigger a refresh=1 poll so a
 *   returning visitor gets the current state immediately.
 */
( function () {
	'use strict';

	const banner     = document.getElementById( 'servantly-countdown-banner' );
	const hero       = document.getElementById( 'servantly-hero-shortcode' );
	const liveBanner = document.getElementById( 'servantly-live-banner' );
	const apiUrl     = ( window.servantlyCountdown && window.servantlyCountdown.liveApiUrl ) || '';
	const watchUrl   = ( window.servantlyCountdown && window.servantlyCountdown.watchUrl ) || '/watch/';
	const times      = ( window.servantlyCountdown && window.servantlyCountdown.times ) || [];
	const strings    = ( window.servantlyCountdown && window.servantlyCountdown.strings ) || {};
	const accentColor = ( window.servantlyCountdown && window.servantlyCountdown.accentColor ) || '#d6754f';

	function escapeHtml( s ) {
		return String( s )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' );
	}

	/** How often to re-check live status while a stream is active. */
	const WHILE_LIVE_POLL_MS = 60 * 1000;

	/**
	 * How long after a scheduled service time we keep polling at the fast rate
	 * before assuming the service simply isn't happening and backing off.
	 */
	const GRACE_MS = 20 * 60 * 1000;

	let pollTimer = null;

	/**
	 * Whether live state is currently shown on screen — true either because
	 * PHP rendered the page live (SSR) or because JS activated it dynamically.
	 */
	let liveActive = !! ( hero && hero.classList.contains( 'servantly-hero--live' ) );

	// ── Countdown helpers ──────────────────────────────────────────────────────

	const labelEl = banner && banner.querySelector( '.servantly-cd__label' );
	const daysEl  = banner && banner.querySelector( '.servantly-cd__days' );
	const hrsEl   = banner && banner.querySelector( '.servantly-cd__hrs' );
	const minsEl  = banner && banner.querySelector( '.servantly-cd__mins' );
	const secsEl  = banner && banner.querySelector( '.servantly-cd__secs' );

	function pad( n ) {
		return String( n ).padStart( 2, '0' );
	}

	function nextOccurrence( day, time ) {
		const now     = new Date();
		const parts   = time.split( ':' );
		const target  = new Date( now );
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

	// ── Countdown tick ─────────────────────────────────────────────────────────

	function tick() {
		// No-op while the live banner is showing or while the banner is hidden.
		if ( liveActive || ! banner || ! banner.isConnected ) {
			return;
		}

		// After a scheduled start time, show buffer copy until GRACE_MS elapses
		// so the UI does not jump straight to "next Sunday" while the stream is late.
		if ( inGracePeriod() ) {
			banner.classList.add( 'servantly-countdown-banner--buffer' );
			const msg = strings.bufferMessage || 'The live stream will begin momentarily.';
			if ( labelEl ) { labelEl.textContent = msg; }
			return;
		}

		banner.classList.remove( 'servantly-countdown-banner--buffer' );

		const next = getNextService();
		if ( ! next ) { return; }

		const diff = next.date - Date.now();

		if ( diff <= 0 ) {
			if ( labelEl ) { labelEl.textContent = ( next.label ? next.label + ' — ' : '' ) + 'Starting Now'; }
			if ( daysEl )  { daysEl.textContent  = '00'; }
			if ( hrsEl )   { hrsEl.textContent   = '00'; }
			if ( minsEl )  { minsEl.textContent  = '00'; }
			if ( secsEl )  { secsEl.textContent  = '00'; }
			return;
		}

		const totalSec = Math.floor( diff / 1000 );
		const days     = Math.floor( totalSec / 86400 );
		const hrs      = Math.floor( ( totalSec % 86400 ) / 3600 );
		const mins     = Math.floor( ( totalSec % 3600 ) / 60 );
		const secs     = totalSec % 60;

		const nextLbl = strings.nextService || 'Next Service';
		if ( labelEl ) { labelEl.textContent = ( next.label ? next.label : nextLbl ) + ' in'; }
		if ( daysEl )  { daysEl.textContent  = pad( days ); }
		if ( hrsEl )   { hrsEl.textContent   = pad( hrs );  }
		if ( minsEl )  { minsEl.textContent  = pad( mins ); }
		if ( secsEl )  { secsEl.textContent  = pad( secs ); }

		return totalSec;
	}

	// ── Live state activation ──────────────────────────────────────────────────

	function activateLiveState( data ) {
		liveActive = true;

		// Show the pre-rendered live banner and update its title text from API data.
		if ( liveBanner ) {
			const labelSpan = liveBanner.querySelector( '.servantly-live-banner__label' );
			if ( labelSpan ) {
				labelSpan.textContent =
					'Streaming Live Now' +
					( data.title ? ' \u2014 ' + escapeHtml( data.title ) : '' );
			}
			liveBanner.style.display = '';
		}

		// Hide the countdown banner.
		if ( banner ) { banner.style.display = 'none'; }

		if ( ! hero ) { return; }

		if ( data.thumbnail ) {
			hero.style.backgroundImage = 'url(' + JSON.stringify( String( data.thumbnail ) ) + ')';
		}
		hero.classList.add( 'servantly-hero--live' );

		const titleLink = hero.querySelector( '.servantly-hero__title a' );
		if ( titleLink ) {
			titleLink.textContent = ( data.title && String( data.title ).trim() ) || strings.liveDefaultTitle || 'Live Stream';
			titleLink.href        = watchUrl;
		}

		const scr = hero.querySelector( '.servantly-hero__scripture' );
		if ( scr ) { scr.style.display = 'none'; }
		const spk = hero.querySelector( '.servantly-hero__speaker' );
		if ( spk ) { spk.style.display = 'none'; }

		if ( strings.ariaLiveStream ) {
			hero.setAttribute( 'aria-label', strings.ariaLiveStream );
		}
	}

	// ── Offline state restoration ──────────────────────────────────────────────

	function restoreOfflineHero() {
		liveActive = false;

		// Hide the live banner.
		if ( liveBanner ) { liveBanner.style.display = 'none'; }

		if ( hero ) {
			hero.classList.remove( 'servantly-hero--live' );

			// Restore sermon thumbnail.
			const sermonThumb = hero.dataset.sermonThumbnail;
			if ( sermonThumb ) {
				hero.style.backgroundImage = 'url(' + JSON.stringify( sermonThumb ) + ')';
			} else {
				hero.style.backgroundImage = '';
			}

			// Restore sermon title link.
			const titleLink = hero.querySelector( '.servantly-hero__title a' );
			if ( titleLink ) {
				titleLink.textContent = hero.dataset.sermonTitle || '';
				titleLink.href        = hero.dataset.sermonPermalink || '#';
			}

			// Restore scripture and speaker visibility.
			const scr = hero.querySelector( '.servantly-hero__scripture' );
			if ( scr ) { scr.style.display = hero.dataset.sermonScripture ? '' : 'none'; }
			const spk = hero.querySelector( '.servantly-hero__speaker' );
			if ( spk ) { spk.style.display = hero.dataset.sermonSpeaker ? '' : 'none'; }

			hero.setAttribute( 'aria-label', strings.ariaLatestSermon || 'Latest sermon' );
		}

		// Show the countdown banner and immediately tick so it updates.
		if ( banner && times.length ) {
			banner.style.display = '';
			tick();
		}

		schedulePoll();
	}

	// ── Adaptive live poller ───────────────────────────────────────────────────

	function liveStatusFetchUrl( bustCache ) {
		if ( ! apiUrl ) { return ''; }
		if ( ! bustCache ) { return apiUrl; }
		const sep = apiUrl.indexOf( '?' ) !== -1 ? '&' : '?';
		return apiUrl + sep + 'refresh=1';
	}

	function pollLive( bustCache ) {
		if ( ! apiUrl ) { return; }

		fetch( liveStatusFetchUrl( !! bustCache ) )
			.then( function ( r ) { return r.json(); } )
			.then( function ( data ) {
				if ( data && data.live ) {
					clearTimeout( pollTimer );
					if ( ! liveActive ) {
						activateLiveState( data );
					}
					pollTimer = setTimeout( pollLive, WHILE_LIVE_POLL_MS );
					return;
				}
				// Stream is offline.
				if ( liveActive ) {
					restoreOfflineHero();
					return;
				}
				schedulePoll();
			} )
			.catch( function () {
				schedulePoll();
			} );
	}

	function schedulePoll() {
		let interval;

		if ( inGracePeriod() ) {
			interval = 30 * 1000;
		} else {
			const next = getNextService();
			if ( ! next ) {
				interval = 5 * 60 * 1000;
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

	// ── Visibility / bfcache events ────────────────────────────────────────────

	document.addEventListener( 'visibilitychange', function () {
		if ( document.hidden ) {
			clearTimeout( pollTimer );
			return;
		}
		clearTimeout( pollTimer );
		pollLive( true );
	} );

	window.addEventListener( 'pageshow', function ( ev ) {
		if ( ! ev.persisted ) { return; }
		clearTimeout( pollTimer );
		pollLive( true );
	} );

	// ── Boot ───────────────────────────────────────────────────────────────────

	// Apply the hero border treatment — same in both live and sermon states.
	if ( hero ) {
		hero.style.borderRadius = '0 0 12px 12px';
		hero.style.border       = '2px solid ' + accentColor;
		hero.style.borderTop    = 'none';
	}

	// Show the countdown banner only when not live; tick always runs (noop when live).
	if ( banner && ! liveActive && times.length ) {
		banner.style.display = '';
	}

	tick();
	setInterval( tick, 1000 );

	// Immediate live-status check; pollLive schedules the next interval automatically.
	pollLive();
}() );
