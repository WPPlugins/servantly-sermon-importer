/**
 * Sermon Resources — drawer / bottom-sheet for HTML content panels.
 *
 * Works with .servantly-res-drawer elements injected by the template class.
 * Desktop: slides in from the right.
 * Mobile (≤ 640 px): rises as a bottom sheet.
 *
 * @package Servantly_Sermon_Importer
 */
( function () {
	'use strict';

	var MOBILE_BP  = 640;
	var openDrawer = null;

	/**
	 * Open the named drawer and lock body scroll.
	 *
	 * @param {HTMLElement} drawer
	 */
	function openPanel( drawer ) {
		if ( openDrawer && openDrawer !== drawer ) {
			closePanel( openDrawer, false );
		}
		openDrawer = drawer;
		document.body.classList.add( 'servantly-drawer-open' );
		drawer.setAttribute( 'aria-hidden', 'false' );
		drawer.classList.add( 'is-open' );

		// Move focus to the close button for accessibility.
		var closeBtn = drawer.querySelector( '.servantly-res-drawer__close' );
		if ( closeBtn ) {
			setTimeout( function () { closeBtn.focus(); }, 60 );
		}
	}

	/**
	 * Close the drawer and, optionally, restore focus to the trigger.
	 *
	 * @param {HTMLElement} drawer
	 * @param {boolean}     restoreFocus
	 */
	function closePanel( drawer, restoreFocus ) {
		drawer.classList.remove( 'is-open' );
		drawer.setAttribute( 'aria-hidden', 'true' );
		document.body.classList.remove( 'servantly-drawer-open' );
		if ( openDrawer === drawer ) {
			openDrawer = null;
		}
		if ( restoreFocus !== false ) {
			var trigger = document.querySelector( '[data-res-target="' + drawer.id + '"]' );
			if ( trigger ) { trigger.focus(); }
		}
	}

	/**
	 * Wire up all resource trigger buttons and drawers on the page.
	 */
	function init() {
		// Portal all drawers to <body> so position:fixed is relative to the
		// viewport and not trapped inside an ancestor stacking context created
		// by CSS transforms (common in Salient / WPBakery page builder themes).
		document.querySelectorAll( '.servantly-res-drawer' ).forEach( function ( drawer ) {
			document.body.appendChild( drawer );
		} );

		// Trigger buttons (open drawer / follow PDF link).
		document.querySelectorAll( '[data-res-target]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function ( e ) {
				var targetId = btn.getAttribute( 'data-res-target' );
				if ( ! targetId ) { return; }
				var drawer = document.getElementById( targetId );
				if ( ! drawer ) { return; }
				e.preventDefault();
				openPanel( drawer );
			} );
		} );

		// Close button inside each drawer.
		document.querySelectorAll( '.servantly-res-drawer__close' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var drawer = btn.closest( '.servantly-res-drawer' );
				if ( drawer ) { closePanel( drawer, true ); }
			} );
		} );

		// Click on the backdrop (outside the panel) closes the drawer.
		document.querySelectorAll( '.servantly-res-drawer' ).forEach( function ( drawer ) {
			drawer.addEventListener( 'click', function ( e ) {
				if ( e.target === drawer ) {
					closePanel( drawer, true );
				}
			} );
		} );

		// Escape key closes the active drawer.
		document.addEventListener( 'keydown', function ( e ) {
			if ( ( e.key === 'Escape' || e.key === 'Esc' ) && openDrawer ) {
				closePanel( openDrawer, true );
			}
		} );

		// ── Touch / swipe to dismiss (bottom sheet on mobile) ────────────────
		document.querySelectorAll( '.servantly-res-drawer__panel' ).forEach( function ( panel ) {
			var startY     = 0;
			var isDragging = false;

			panel.addEventListener( 'touchstart', function ( e ) {
				if ( window.innerWidth > MOBILE_BP ) { return; }
				startY     = e.touches[0].clientY;
				isDragging = true;
				panel.style.transition = 'none';
			}, { passive: true } );

			panel.addEventListener( 'touchmove', function ( e ) {
				if ( ! isDragging || window.innerWidth > MOBILE_BP ) { return; }
				var delta = e.touches[0].clientY - startY;
				if ( delta > 0 ) {
					panel.style.transform = 'translateY(' + delta + 'px)';
				}
			}, { passive: true } );

			panel.addEventListener( 'touchend', function ( e ) {
				if ( ! isDragging || window.innerWidth > MOBILE_BP ) { return; }
				isDragging = false;
				panel.style.transition = '';
				var delta = e.changedTouches[0].clientY - startY;
				if ( delta > 100 ) {
					// Swiped down far enough — close.
					var drawer = panel.closest( '.servantly-res-drawer' );
					if ( drawer ) { closePanel( drawer, true ); }
				} else {
					// Snap back.
					panel.style.transform = '';
				}
			} );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
