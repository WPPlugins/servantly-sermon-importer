/* global servantlyBulk, ajaxurl */
/**
 * Admin — Bulk & Titles tab: title-map preview.
 *
 * Data is injected via wp_localize_script() as window.servantlyBulk.
 *
 * @package Servantly_Sermon_Importer
 */
( function () {
	var tab = new URLSearchParams( window.location.search ).get( 'tab' );
	if ( tab !== 'bulk_merge' ) { return; }

	var sel = document.getElementById( 'servantly_si_bulk_taxonomy' );
	if ( sel && ! sel.dataset.cclaInit ) {
		sel.value = 'servantly_si_sermon_speaker';
		sel.dataset.cclaInit = '1';
	}

	var btn    = document.getElementById( 'ccla_tm_preview_btn' );
	var sample = document.getElementById( 'ccla_tm_sample' );
	var out    = document.getElementById( 'ccla_tm_preview_out' );
	if ( ! btn || ! sample || ! out ) { return; }

	var s     = ( window.servantlyBulk && window.servantlyBulk.strings ) || {};
	var nonce = ( window.servantlyBulk && window.servantlyBulk.nonce )   || '';

	btn.addEventListener( 'click', function () {
		var t = ( sample.value || '' ).trim();
		if ( ! t ) {
			window.alert( s.enterSampleTitle || 'Enter a sample title first.' );
			return;
		}
		out.style.display = 'block';
		out.textContent   = s.loading || 'Loading\u2026';

		var body = new URLSearchParams();
		body.set( 'action', 'servantly_si_preview_title_map' );
		body.set( 'nonce', nonce );
		body.set( 'title', t );

		fetch( ajaxurl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		} )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( ! res.success || ! res.data || ! res.data.effective ) {
					out.textContent = res.data && res.data.message
						? res.data.message
						: ( s.previewFailed || 'Preview failed.' );
					return;
				}
				var e     = res.data.effective;
				var lines = [
					res.data.used_custom
						? ( s.sourceCustom  || 'Source: Custom delimiter map' )
						: ( s.sourceBuiltin || 'Source: Built-in parser (map not used or did not match)' ),
					'Sermon title: ' + ( e.sermon_title || '' ),
					'Scripture: '    + ( e.scripture    || '' ),
					'Book: '         + ( e.book         || '' ),
					'Speaker: '      + ( e.speaker      || '' ),
					'Series: '       + ( e.series       || '' ),
					'Event: '        + ( e.is_event ? ( e.event_type || 'yes' ) : 'no' )
				];
				out.textContent = lines.join( '\n' );
			} )
			.catch( function () {
				out.textContent = s.requestFailed || 'Request failed.';
			} );
	} );
}() );
