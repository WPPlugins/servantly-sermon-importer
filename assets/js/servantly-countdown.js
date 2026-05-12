/* global servantlyCountdown */
/**
 * Countdown timer + live-status poller for [servantly_latest_sermon].
 *
 * - Ticks the countdown every second.
 * - Polls /servantly-si/v1/live-status at an adaptive rate:
 *     >30 min away  → every 5 minutes
 *     5-30 min away → every 2 minutes
 *     <5 min away   → every 30 seconds
 *     inside post-start grace (see GRACE_MS) → every 30 seconds
 * - When live is detected it dynamically swaps the countdown for the
 *   live banner without requiring a page refresh.
 * - Polling continues while live (every 60s; server caches ~1 min). After the
 *   API has seen live at least once, the next offline response reloads the page so
 *   the hero matches WordPress (avoids reload loops when cached HTML still shows
 *   a live banner but live-status is already false).
 * - During the post-start grace window the banner shows a buffer message
 *   instead of jumping the countdown to the next week's service time.
 * - First live-status request runs immediately on load (then adaptive intervals).
 * - When the tab becomes visible again, polls with ?refresh=1 (rate-limited on
 *   the server) so a stale "offline" cache is not the only thing the user sees.
 */
( function () {
	'use strict';

	const banner  = document.getElementById( 'servantly-countdown-banner' );
	const hero    = document.getElementById( 'servantly-hero-shortcode' );
	const apiUrl   = ( window.servantlyCountdown && window.servantlyCountdown.liveApiUrl ) || '';
	const dsWatch  = hero && hero.dataset && hero.dataset.cclaWatchUrl ? hero.dataset.cclaWatchUrl.trim() : '';
	const watchUrl = dsWatch || ( window.servantlyCountdown && window.servantlyCountdown.watchUrl ) || '/watch/';
	const times   = ( window.servantlyCountdown && window.servantlyCountdown.times ) || [];
	const strings = ( window.servantlyCountdown && window.servantlyCountdown.strings ) || {};

	function escapeHtml( s ) {
		return String( s )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' );
	}

	/** How often to re-check live status while streaming (stream-end detection). */
	const WHILE_LIVE_POLL_MS = 60 * 1000;

	let pollTimer              = null;
	/** True only after this tab has injected the live banner (safe to reload when API goes offline). */
	let dynamicLiveInjected    = false;
	/** For SSR/cached HTML with a live banner: only reload after API has confirmed live at least once (avoids reload loops when HTML says live but API says offline). */
	let streamEndPollSawLive   = false;

	document.addEventListener( 'visibilitychange', function () {
		if ( document.hidden ) {
			clearTimeout( pollTimer );
			return;
		}
		clearTimeout( pollTimer );
		if ( document.querySelector( '.servantly-live-banner' ) ) {
			pollUntilStreamOfflineThenReload();
			return;
		}
		pollLive( true );
	} );

	window.addEventListener( 'pageshow', function ( ev ) {
		if ( ! ev.persisted ) {
			return;
		}
		clearTimeout( pollTimer );
		if ( document.querySelector( '.servantly-live-banner' ) ) {
			pollUntilStreamOfflineThenReload();
			return;
		}
		pollLive( true );
	} );

	// Page rendered with an active stream — keep checking until it ends, then reload.
	if ( document.querySelector( '.servantly-live-banner' ) ) {
		pollUntilStreamOfflineThenReload();
		return;
	}

	if ( ! banner || ! times.length ) {
		if ( banner ) { banner.style.display = 'none'; }
		return;
	}

	const labelEl = banner.querySelector( '.servantly-cd__label' );
	const daysEl  = banner.querySelector( '.servantly-cd__days' );
	const hrsEl   = banner.querySelector( '.servantly-cd__hrs' );
	const minsEl  = banner.querySelector( '.servantly-cd__mins' );
	const secsEl  = banner.querySelector( '.servantly-cd__secs' );

	// ── Helpers ────────────────────────────────────────────────────────────────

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

	// ── Countdown tick ─────────────────────────────────────────────────────────

	function tick() {
		// Countdown DOM is removed after JS injects the live banner; stop ticking.
		if ( ! banner || ! banner.isConnected ) {
			return;
		}

		// After a scheduled start time, stay on buffer copy until GRACE_MS elapses
		// so the UI does not jump straight to "next Sunday" while the stream is late.
		if ( inGracePeriod() ) {
			banner.classList.add( 'servantly-countdown-banner--buffer' );
			const msg =
				strings.bufferMessage ||
				'The live stream will begin momentarily.';
			if ( labelEl ) {
				labelEl.textContent = msg;
			}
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

		return totalSec; // Return for the poller to calculate interval.
	}

	// ── Live-banner injection ──────────────────────────────────────────────────

	function injectLiveBanner( data ) {
		if ( document.querySelector( '.servantly-live-banner' ) ) {
			return;
		}

		const liveBanner       = document.createElement( 'a' );
		liveBanner.href        = watchUrl;
		liveBanner.className   = 'servantly-live-banner';
		liveBanner.target      = '_blank';
		liveBanner.rel         = 'noopener noreferrer';
		liveBanner.innerHTML   =
			'<span class="servantly-live-banner__dot"></span>' +
			'<span class="servantly-live-banner__label">Streaming Live Now' +
			( data.title ? ' \u2014 ' + escapeHtml( data.title ) : '' ) +
			'</span>' +
			'<span class="servantly-live-banner__cta">Join Us Live \u2192</span>';

		banner.parentNode.insertBefore( liveBanner, banner );
		banner.remove();
		dynamicLiveInjected = true;

		// Swap hero background to stream thumbnail if available.
		if ( hero ) {
			if ( data.thumbnail ) {
				hero.style.backgroundImage = 'url(' + JSON.stringify( String( data.thumbnail ) ) + ')';
			}
			hero.style.borderRadius = '0 0 12px 12px';
			hero.style.border       = '2px solid ' + ( window.servantlyCountdown && window.servantlyCountdown.accentColor ? window.servantlyCountdown.accentColor : '#d6754f' );
			hero.style.borderTop    = 'none';
			hero.classList.add( 'servantly-hero--live' );

			// Hero still showed the latest *sermon* title until now; match the live banner.
			const titleLink = hero.querySelector( '.servantly-hero__title a' );
			if ( titleLink ) {
				const liveTitle =
					( data.title && String( data.title ).trim() ) ||
					strings.liveDefaultTitle ||
					'Live Stream';
				titleLink.textContent = liveTitle;
				titleLink.href        = watchUrl;
			}
			const scr = hero.querySelector( '.servantly-hero__scripture' );
			if ( scr ) {
				scr.style.display = 'none';
			}
			const spk = hero.querySelector( '.servantly-hero__speaker' );
			if ( spk ) {
				spk.style.display = 'none';
			}
			if ( strings.ariaLiveStream ) {
				hero.setAttribute( 'aria-label', strings.ariaLiveStream );
			}
		}
	}

	// ── Adaptive live poller ───────────────────────────────────────────────────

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

	function pollUntilStreamOfflineThenReload() {
		if ( ! apiUrl ) {
			return;
		}

		fetch( liveStatusFetchUrl( false ) )
			.then( function ( r ) { return r.json(); } )
			.then( function ( data ) {
				if ( data && data.live ) {
					streamEndPollSawLive = true;
					pollTimer = setTimeout( pollUntilStreamOfflineThenReload, WHILE_LIVE_POLL_MS );
					return;
				}
				// Never reload on the first offline response: full-page cache can still
				// serve HTML with a live banner while live-status is already false.
				if ( streamEndPollSawLive ) {
					window.location.reload();
					return;
				}
				pollTimer = setTimeout( pollUntilStreamOfflineThenReload, 30 * 1000 );
			} )
			.catch( function () {
				pollTimer = setTimeout( pollUntilStreamOfflineThenReload, WHILE_LIVE_POLL_MS );
			} );
	}

	function pollLive( bustCache ) {
		if ( ! apiUrl ) { return; }

		fetch( liveStatusFetchUrl( !! bustCache ) )
			.then( function ( r ) { return r.json(); } )
			.then( function ( data ) {
				if ( data && data.live ) {
					clearTimeout( pollTimer );
					if ( ! document.querySelector( '.servantly-live-banner' ) ) {
						injectLiveBanner( data );
					}
					if ( document.querySelector( '.servantly-live-banner' ) ) {
						pollTimer = setTimeout( pollLive, WHILE_LIVE_POLL_MS );
					} else {
						schedulePoll();
					}
					return;
				}
				if ( dynamicLiveInjected ) {
					window.location.reload();
					return;
				}
				schedulePoll();
			} )
			.catch( function () {
				schedulePoll(); // On network error just retry later.
			} );
	}

	/**
	 * How long after a scheduled service time we keep polling at the fast rate
	 * before assuming the service simply isn't happening and backing off.
	 * 20 minutes gives enough runway for a late start without hammering.
	 */
	const GRACE_MS = 20 * 60 * 1000;

	/**
	 * Returns true when the current moment falls inside the grace window
	 * (0 – GRACE_MS milliseconds after a scheduled service time on the right
	 * day of the week) so we keep polling fast, show buffer copy instead of
	 * advancing the countdown to the next service, then stop once the window expires.
	 */
	function inGracePeriod() {
		const now = Date.now();
		let inside = false;
		times.forEach( function ( st ) {
			const parts  = st.time.split( ':' );
			const target = new Date();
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

		// Inside the 20-minute grace window after a service start time:
		// keep checking every 30 seconds in case the stream is just late.
		if ( inGracePeriod() ) {
			interval = 30 * 1000;
		} else {
			const next = getNextService();
			if ( ! next ) {
				interval = 5 * 60 * 1000; // No service configured.
			} else {
				const secsAway = Math.floor( ( next.date - Date.now() ) / 1000 );
				if ( secsAway > 6 * 3600 ) {
					interval = 30 * 60 * 1000; // > 6 hrs:  every 30 minutes.
				} else if ( secsAway > 30 * 60 ) {
					interval = 5 * 60 * 1000;  // 30 min–6 hrs: every 5 minutes.
				} else if ( secsAway > 5 * 60 ) {
					interval = 2 * 60 * 1000;  // 5–30 min: every 2 minutes.
				} else {
					interval = 30 * 1000;       // < 5 min: every 30 seconds.
				}
			}
		}

		pollTimer = setTimeout( pollLive, interval );
	}

	// ── Boot ──────────────────────────────────────────────────────────────────

	banner.style.display = '';

	if ( hero ) {
		hero.style.borderRadius = '0 0 12px 12px';
		hero.style.border       = '2px solid ' + ( window.servantlyCountdown && window.servantlyCountdown.accentColor ? window.servantlyCountdown.accentColor : '#d6754f' );
		hero.style.borderTop    = 'none';
	}

	tick();
	setInterval( tick, 1000 );
	pollLive(); // Immediate check; pollLive() schedules the next interval when not live.
}() );
