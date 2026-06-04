/**
 * sermon-bg-fix.js
 *
 * Overrides any JavaScript-applied background colour (e.g. WPBakery /
 * Salient Global Sections footer colour injection) on single sermon pages.
 *
 * The target colour is passed via wp_localize_script as servantlySermonBgFix.bg.
 */
( function () {
	var cfg = window.servantlySermonBgFix || {};
	var bg  = cfg.bg || '#e9e8e7';

	// Target .container-wrap ONLY.
	// The nectar-global-section footer uses .container.normal-container.row
	// as its wrapper — it does NOT use .container-wrap — so this selector
	// is safe and will never bleed into the footer.
	// Generic class names like .inner-wrap / .wpb_wrapper appear inside the
	// footer's WPBakery rows too, so we avoid all of those.
	var targets = [
		document.querySelector( '.container-wrap' )
	];

	function applyBg() {
		targets.forEach( function ( el ) {
			if ( el ) {
				el.style.setProperty( 'background-color', bg, 'important' );
			}
		} );
	}

	// Run immediately (covers synchronously-set inline styles).
	applyBg();

	// Run again after DOM is ready (covers JS-deferred inline styles like
	// WPBakery / Salient Global Sections colour injection).
	document.addEventListener( 'DOMContentLoaded', applyBg );
}() );
