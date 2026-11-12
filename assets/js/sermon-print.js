/**
 * Servantly Sermon Importer — printable notes / transcript page.
 *
 * Opens the browser's print dialog once the page has loaded, and again
 * whenever the toolbar button is pressed. "Back to sermon" steps back in
 * history when the visitor came from the sermon; in a tab of its own it
 * becomes "Close" and closes the tab.
 */
( function () {
	'use strict';

	function openPrintDialog() {
		window.print();
	}

	document.addEventListener( 'click', function ( event ) {
		var trigger = event.target.closest( '[data-servantly-print]' );
		if ( trigger ) {
			event.preventDefault();
			openPrintDialog();
		}
	} );

	var back = document.querySelector( '[data-servantly-back]' );
	var cameFromSermon = false;
	try {
		cameFromSermon = !! document.referrer && new URL( document.referrer ).pathname === new URL( back.href ).pathname;
	} catch ( e ) {}

	if ( back && window.history.length <= 1 ) {
		// Opened in a tab of its own: close it so the visitor lands on the sermon they came from.
		back.textContent = back.getAttribute( 'data-close-label' ) || back.textContent;
		back.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			window.close();
			// Still open (the browser refused to close it): go to the sermon instead.
			window.setTimeout( function () {
				window.location.href = back.href;
			}, 300 );
		} );
	} else if ( back && cameFromSermon ) {
		// Same tab: step back so the sermon page is restored where the visitor left it.
		back.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			window.history.back();
		} );
	}

	window.addEventListener( 'load', function () {
		var ready = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();
		ready.then( function () {
			window.setTimeout( openPrintDialog, 300 );
		} );
	} );
}() );
