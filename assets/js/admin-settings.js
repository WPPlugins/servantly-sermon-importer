/* global servantlySettings, ajaxurl */
/**
 * Admin — Settings, color picker, scripture link toggle,
 * palette selector, and Service Times tab interactions.
 *
 * Data is injected via wp_localize_script() as window.servantlySettings.
 *
 * @package Servantly_Sermon_Importer
 */
( function () {

	/* ── Color swatch ↔ text sync (Settings tab) ──────────────────────── */
	var sw  = document.getElementById( 'servantly_si_bg_color_swatch' );
	var txt = document.getElementById( 'servantly_si_bg_color_text' );
	if ( sw && txt ) {
		sw.addEventListener( 'input', function () { txt.value = sw.value; } );

		txt.addEventListener( 'input', function () {
			var v = txt.value.trim();
			if ( /^#[0-9a-fA-F]{6}$/.test( v ) ) { sw.value = v; }
		} );

		txt.addEventListener( 'blur', function () {
			var v = txt.value.trim();
			if ( /^[0-9a-fA-F]{6}$/.test( v ) ) { v = '#' + v; txt.value = v; }
			if ( /^#[0-9a-fA-F]{6}$/.test( v ) ) { sw.value = v; } else { txt.value = sw.value; }
		} );
	}

	/* ── Scripture link translation visibility toggle ─────────────────── */
	var cb   = document.getElementById( 'servantly_si_scripture_link_enabled' );
	var wrap = document.getElementById( 'servantly_si_scripture_translation_wrap' );
	if ( cb && wrap ) {
		cb.addEventListener( 'change', function () {
			wrap.style.display = cb.checked ? '' : 'none';
		} );
	}

	/* ── Vertical video scope visibility toggle ───────────────────────── */
	var vcb   = document.getElementById( 'servantly_si_hide_vertical_videos' );
	var vwrap = document.getElementById( 'servantly_si_hide_vertical_scope_wrap' );
	if ( vcb && vwrap ) {
		vcb.addEventListener( 'change', function () {
			vwrap.style.display = vcb.checked ? '' : 'none';
		} );
	}

	/* ── Palette preset ↔ custom colors toggle ────────────────────────── */
	var palSel  = document.getElementById( 'servantly-si-frontend-palette' );
	var palWrap = document.getElementById( 'servantly-si-palette-custom-wrap' );
	if ( palSel && palWrap ) {
		function syncPalette() {
			var isCustom = palSel.value === 'custom';
			palWrap.style.display = isCustom ? '' : 'none';
			palWrap.querySelectorAll( 'input[type="color"]' ).forEach( function ( el ) {
				el.disabled = ! isCustom;
			} );
		}
		palSel.addEventListener( 'change', syncPalette );
		syncPalette();
	}

	/* ── Clear Live Status Cache (Settings tab) ───────────────────────── */
	var cacheBtn    = document.getElementById( 'servantly-clear-live-cache' );
	var cacheResult = document.getElementById( 'servantly-clear-live-cache-result' );
	var cacheNonce  = ( window.servantlySettings && window.servantlySettings.clearCacheNonce ) || '';
	var cs          = ( window.servantlySettings && window.servantlySettings.strings ) || {};

	if ( cacheBtn && cacheResult ) {
		cacheBtn.addEventListener( 'click', function () {
			cacheBtn.disabled      = true;
			cacheResult.style.color = '';
			cacheResult.textContent = cs.clearing || 'Clearing\u2026';

			fetch( ajaxurl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: 'action=servantly_si_clear_live_cache&nonce=' + encodeURIComponent( cacheNonce )
			} )
			.then( function ( r ) { return r.json(); } )
			.then( function ( data ) {
				cacheBtn.disabled       = false;
				cacheResult.style.color = data.success ? 'green' : 'red';
				cacheResult.textContent = data.data || ( cs.done || 'Done.' );
			} )
			.catch( function () {
				cacheBtn.disabled       = false;
				cacheResult.style.color = 'red';
				cacheResult.textContent = cs.requestFailed || 'Request failed.';
			} );
		} );
	}

	/* ── Service Times — add / remove rows ───────────────────────────────
	 * Requires servantlySettings.days  { "0": "Sunday", "1": "Monday", … }
	 * -------------------------------------------------------------------*/
	var stTbody = document.getElementById( 'servantly-st-rows' );
	var stAddBtn = document.getElementById( 'servantly-st-add' );
	var days    = ( window.servantlySettings && window.servantlySettings.days ) || {};

	if ( stTbody && stAddBtn && Object.keys( days ).length ) {
		function stRowIndex() {
			return stTbody.querySelectorAll( '.servantly-st-row' ).length;
		}

		function stBuildOptions( selected ) {
			return Object.keys( days ).map( function ( val ) {
				var label    = days[ val ];
				var isSelected = parseInt( val, 10 ) === parseInt( selected, 10 ) ? ' selected' : '';
				return '<option value="' + val + '"' + isSelected + '>' + label + '</option>';
			} ).join( '' );
		}

		stAddBtn.addEventListener( 'click', function () {
			var i   = stRowIndex();
			var row = document.createElement( 'tr' );
			row.className = 'servantly-st-row';
			row.innerHTML =
				'<td><input type="text" name="servantly_si_options[service_times][' + i + '][label]" placeholder="e.g. Sunday Morning" style="width:100%;"></td>' +
				'<td><select name="servantly_si_options[service_times][' + i + '][day]" style="width:100%;">' + stBuildOptions( 0 ) + '</select></td>' +
				'<td><input type="time" name="servantly_si_options[service_times][' + i + '][time]" value="09:00" style="width:100%;"></td>' +
				'<td style="text-align:center;"><button type="button" class="button servantly-st-remove" style="color:#b32d2e;">&times;</button></td>';
			stTbody.appendChild( row );
		} );

		stTbody.addEventListener( 'click', function ( e ) {
			if ( e.target.classList.contains( 'servantly-st-remove' ) ) {
				e.target.closest( 'tr' ).remove();
				stTbody.querySelectorAll( '.servantly-st-row' ).forEach( function ( row, idx ) {
					row.querySelectorAll( '[name]' ).forEach( function ( el ) {
						el.name = el.name.replace( /\[\d+\]/, '[' + idx + ']' );
					} );
				} );
			}
		} );
	}

}() );
