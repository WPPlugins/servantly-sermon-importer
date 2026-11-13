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

	// Print page plan, in CSS px (96 per inch). The page height is kept on the
	// short side (US Letter / A4 minus browser margins, less ~10% because
	// Safari sets text a little taller in print than on screen): every planned
	// page then fits on a real page, so the forced breaks below line up.
	var PX_PER_IN  = 96;
	var PRINT_PAGE = 8.8 * PX_PER_IN;
	var PRINT_RULE = 0.34 * PX_PER_IN;
	var PRINT_MIN  = 1 * PX_PER_IN;
	var KEEP_WHOLE = 'p, li, blockquote, figure, img, table, tr, h1, h2, h3, h4, div[style*="grid"], div[style*="flex"], div:not(:has(div, section, ul, ol, table))';
	var HEADING    = 'h1, h2, h3, h4, h5, h6, .ccla-section-label';

	/**
	 * The heading directly before el (or before the wrapper el opens), if any.
	 *
	 * @param {Element} el   Block being moved to a new page.
	 * @param {Element} body Drawer body; the search stops here.
	 * @return {Element|null}
	 */
	function headingBefore( el, body ) {
		while ( el && el !== body && ! el.previousElementSibling ) {
			el = el.parentElement;
		}
		if ( ! el || el === body ) { return null; }
		var prev = el.previousElementSibling;
		return prev && prev.matches( HEADING ) ? prev : null;
	}

	/**
	 * Blocks that should start a new page rather than be split, in document
	 * order. Flex and grid boxes count as one block: browsers (Safari
	 * especially) can't break cleanly inside them, so nothing within is listed.
	 *
	 * @param {Element}   root Element whose children are walked.
	 * @param {Element[]} list Collected blocks.
	 * @return {Element[]}
	 */
	function printBlocks( root, list ) {
		Array.prototype.forEach.call( root.children, function ( el ) {
			var display = window.getComputedStyle( el ).display;
			if ( 'none' === display || /^inline(?!-?(flex|grid|block))/.test( display ) ) {
				return;
			}
			if ( /flex|grid/.test( display ) ) {
				list.push( el );
				return;
			}
			if ( el.matches( KEEP_WHOLE ) ) {
				list.push( el );
			}
			printBlocks( el, list );
		} );
		return list;
	}

	/**
	 * Plan the printed pages of a drawer laid out with .is-printing.
	 *
	 * Browsers (Safari especially) slice cards and leave headings stranded at
	 * the bottom of a page, so the blocks that would straddle a page edge get
	 * an explicit page break, taking a heading right before them along. The
	 * full-width "more notes" lines are then sized to fill the last page.
	 *
	 * @param {HTMLElement} drawer Drawer being printed.
	 * @return {Element[]} Elements given an inline page break, for cleanup.
	 */
	function planPrintPages( drawer ) {
		var body   = drawer.querySelector( '.servantly-res-drawer__body' );
		var more   = drawer.querySelector( '.servantly-res-drawer__more-lines' );
		var footer = drawer.querySelector( '.servantly-res-drawer__print-footer' );
		var breaks = [];
		var blocks;
		if ( ! body ) { return breaks; }
		if ( more ) { more.style.height = '0px'; }
		try {
			blocks = printBlocks( body, [] );
		} catch ( err ) {
			return breaks;
		}

		var origin  = drawer.getBoundingClientRect().top;
		var pageEnd = PRINT_PAGE;
		var shift   = 0;
		var y       = function ( el, edge ) {
			return el.getBoundingClientRect()[ edge ] - origin + shift;
		};

		// Every block that starts a planned page gets a forced break, so the
		// real pages (which are at least as tall) never drift from the plan.
		blocks.forEach( function ( el ) {
			var r = el.getBoundingClientRect();
			if ( ! r.height ) { return; }
			var top    = y( el, 'top' );
			var bottom = y( el, 'bottom' );
			if ( bottom <= pageEnd ) { return; }
			if ( r.height > PRINT_PAGE ) {
				while ( bottom > pageEnd ) { pageEnd += PRINT_PAGE; }
				return;
			}
			var target  = el;
			var heading = headingBefore( el, body );
			if ( heading && y( heading, 'top' ) > pageEnd - PRINT_PAGE + 1 ) {
				target = heading;
				top    = y( heading, 'top' );
			}
			target.style.breakBefore     = 'page';
			target.style.pageBreakBefore = 'always';
			breaks.push( target );
			shift  += pageEnd - top + ( parseFloat( window.getComputedStyle( target ).marginTop ) || 0 );
			pageEnd += PRINT_PAGE;
		} );

		if ( more ) {
			var end  = y( more, 'top' );
			var tail = footer ? footer.getBoundingClientRect().bottom - more.getBoundingClientRect().bottom : 0;
			var room = pageEnd - end - tail;
			if ( end < pageEnd && room >= PRINT_MIN ) {
				more.style.height = ( Math.floor( room / PRINT_RULE ) * PRINT_RULE ) + 'px';
			}
		}
		return breaks;
	}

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

		// Printer icon: print the open drawer in place. The print stylesheet in
		// sermons.css shows only the drawer marked .is-printing. Without
		// JavaScript the link opens the standalone print page instead.
		document.querySelectorAll( '.servantly-res-drawer__print' ).forEach( function ( link ) {
			link.addEventListener( 'click', function ( e ) {
				var drawer = link.closest( '.servantly-res-drawer' );
				if ( ! drawer || typeof window.print !== 'function' ) { return; }
				e.preventDefault();

				var breaks = [];
				var done   = function () {
					breaks.forEach( function ( el ) {
						el.style.breakBefore     = '';
						el.style.pageBreakBefore = '';
					} );
					document.body.classList.remove( 'servantly-printing' );
					drawer.classList.remove( 'is-printing' );
					window.removeEventListener( 'afterprint', done );
				};
				document.body.classList.add( 'servantly-printing' );
				drawer.classList.add( 'is-printing' );
				breaks = planPrintPages( drawer );
				window.addEventListener( 'afterprint', done );
				window.print();
			} );
		} );

		// Back button / "Sermons" breadcrumb: ask the sermons page to restore its
		// last state in this tab (sermons.js). When the visitor came straight
		// from the sermons page, go back in history; otherwise follow the link.
		// The request is set either way because Safari on the Mac can reload the
		// page on history.back() and report it as a plain reload.
		document.querySelectorAll( '[data-servantly-back]' ).forEach( function ( link ) {
			link.addEventListener( 'click', function ( e ) {
				if ( e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey ) { return; }
				try {
					var dest     = new URL( link.href, window.location.href );
					var destPath = dest.pathname.replace( /\/+$/, '' );
					if ( dest.origin === window.location.origin ) {
						window.sessionStorage.setItem( 'servantlySiArchiveRestore', destPath + '|' + Date.now() );
					}
					if ( document.referrer && window.history.length >= 2 ) {
						var ref = new URL( document.referrer );
						if ( ref.origin === dest.origin && ref.pathname.replace( /\/+$/, '' ) === destPath && ref.search === dest.search ) {
							e.preventDefault();
							window.history.back();
						}
					}
				} catch ( err ) { /* fall through to the normal link */ }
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
