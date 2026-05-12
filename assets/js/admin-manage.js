/* global servantlyManage, ajaxurl */
/**
 * Admin — Manage Sermons tab interactions.
 *
 * Data is injected via wp_localize_script() as window.servantlyManage.
 *
 * @package Servantly_Sermon_Importer
 */
( function () {
	var nonce   = ( window.servantlyManage && window.servantlyManage.nonce )   || '';
	var ajaxUrl = ( window.servantlyManage && window.servantlyManage.ajaxUrl ) || ajaxurl;
	var s       = ( window.servantlyManage && window.servantlyManage.strings ) || {};

	/* ── Unsaved-changes guard ──────────────────────────────────────────── */
	var servantlyIsDirty = false;

	function servantlyMarkDirty()  { servantlyIsDirty = true; }
	function servantlyMarkClean()  { servantlyIsDirty = false; }

	// Watch every field in the table for changes.
	document.querySelectorAll( '#servantly-si-manage-table .servantly-si-field, #servantly-si-manage-table .servantly-si-desc-textarea, #servantly-si-manage-table input[type=checkbox]' ).forEach( function ( el ) {
		el.addEventListener( 'input',  servantlyMarkDirty );
		el.addEventListener( 'change', servantlyMarkDirty );
	} );

	window.addEventListener( 'beforeunload', function ( e ) {
		if ( ! servantlyIsDirty ) { return; }
		e.preventDefault();
		e.returnValue = '';
	} );
	var notice  = document.getElementById( 'servantly-si-save-notice' );

	/* ── Save handler ──────────────────────────────────────────────────── */
	document.querySelectorAll( '.servantly-si-save-btn' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var row    = btn.closest( 'tr' );
			var postId = btn.dataset.postId;
			var data   = new FormData();

			data.append( 'action',  'servantly_si_save_sermon' );
			data.append( 'nonce',   nonce );
			data.append( 'post_id', postId );

			row.querySelectorAll( '.servantly-si-field' ).forEach( function ( field ) {
				if ( field.type === 'checkbox' ) {
					data.append( field.dataset.field, field.checked ? '1' : '0' );
				} else {
					data.append( field.dataset.field, field.value );
				}
			} );

			btn.disabled    = true;
			btn.textContent = s.saving || 'Saving\u2026';

			fetch( ajaxUrl, { method: 'POST', body: data } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( json ) {
					btn.disabled = false;
					if ( json.success ) {
						servantlyMarkClean();
						btn.textContent = s.saved || 'Saved \u2713';
						var lockBtn = row.querySelector( '.servantly-si-lock-btn' );
						if ( lockBtn ) {
							lockBtn.classList.add( 'is-locked' );
							lockBtn.classList.remove( 'is-unlocked' );
							lockBtn.innerHTML = '\uD83D\uDD12 ' + ( s.locked || 'Locked' );
							lockBtn.title = s.lockedTitle || 'Locked \u2014 click to unlock';
						}
						var dateInput = row.querySelector( 'input[data-field="post_date"]' );
						if ( dateInput ) {
							var dateTd = dateInput.closest( 'td' );
							if ( dateTd ) { dateTd.dataset.sort = dateInput.value; }
						}
						showNotice( json.data.message, true );
					} else {
						btn.textContent = s.save || 'Save';
						showNotice( json.data.message, false );
					}
					setTimeout( function () {
						if ( btn.textContent !== ( s.save || 'Save' ) ) {
							btn.textContent = s.save || 'Save';
						}
					}, 3000 );
				} )
				.catch( function () {
					btn.disabled    = false;
					btn.textContent = s.error || 'Error';
				} );
		} );
	} );

	/* ── Lock toggle ───────────────────────────────────────────────────── */
	document.querySelectorAll( '.servantly-si-lock-btn' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var postId   = btn.dataset.postId;
			var btnNonce = btn.dataset.nonce;
			var isLocked = btn.classList.contains( 'is-locked' );

			if ( isLocked && ! window.confirm( s.unlockConfirm || 'Unlock this sermon? Future imports will be able to overwrite its title, speaker, and description.' ) ) {
				return;
			}

			btn.disabled = true;
			var fd = new FormData();
			fd.append( 'action', 'servantly_si_toggle_lock' );
			fd.append( 'nonce', btnNonce );
			fd.append( 'post_id', postId );

			fetch( ajaxurl, { method: 'POST', body: fd } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( json ) {
					btn.disabled = false;
					if ( json.success ) {
						var locked = json.data.locked;
						btn.classList.toggle( 'is-locked', locked );
						btn.classList.toggle( 'is-unlocked', ! locked );
						btn.innerHTML = locked
							? '\uD83D\uDD12 ' + ( s.locked || 'Locked' )
							: '\uD83D\uDD13 ' + ( s.unlocked || 'Unlocked' );
						btn.title = locked
							? ( s.lockedTitle || 'Locked \u2014 click to unlock' )
							: ( s.unlockedTitle || 'Unlocked \u2014 click to lock' );
					}
				} )
				.catch( function () { btn.disabled = false; } );
		} );
	} );

	/* ── Thumbnail picker ──────────────────────────────────────────────── */
	var servantlyMediaFrame = null;
	var servantlyMediaTarget = null;

	document.querySelectorAll( '.servantly-si-thumb-wrap' ).forEach( function ( wrap ) {
		wrap.addEventListener( 'click', function () {
			servantlyMediaTarget = wrap;

			if ( servantlyMediaFrame ) {
				servantlyMediaFrame.open();
				return;
			}

			servantlyMediaFrame = window.wp && window.wp.media ? window.wp.media( {
				title:    s.chooseThumbnail || 'Choose Thumbnail',
				button:   { text: s.useThisImage || 'Use this image' },
				multiple: false,
				library:  { type: 'image' }
			} ) : null;

			if ( ! servantlyMediaFrame ) { return; }

			servantlyMediaFrame.on( 'select', function () {
				var attachment = servantlyMediaFrame.state().get( 'selection' ).first().toJSON();
				var url        = attachment.url;
				var postId     = servantlyMediaTarget.dataset.postId;

				var img = servantlyMediaTarget.querySelector( 'img' );
				if ( img ) {
					img.src = url;
				} else {
					var newImg = document.createElement( 'img' );
					newImg.src    = url;
					newImg.alt    = '';
					newImg.loading = 'lazy';
					var empty = servantlyMediaTarget.querySelector( '.servantly-si-thumb-empty' );
					if ( empty ) { empty.replaceWith( newImg ); } else { servantlyMediaTarget.prepend( newImg ); }
				}

				servantlyMediaTarget.classList.add( 'servantly-si-thumb-saving' );
				var fd = new FormData();
				fd.append( 'action',    'servantly_si_save_sermon' );
				fd.append( 'nonce',     nonce );
				fd.append( 'post_id',   postId );
				fd.append( 'thumbnail', url );

				fetch( ajaxUrl, { method: 'POST', body: fd } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( json ) {
						servantlyMediaTarget.classList.remove( 'servantly-si-thumb-saving' );
						showNotice(
							json.success
								? ( s.thumbnailUpdated || 'Thumbnail updated.' )
								: ( json.data && json.data.message ? json.data.message : ( s.saveFailed || 'Save failed.' ) ),
							!! json.success
						);
					} )
					.catch( function () {
						servantlyMediaTarget.classList.remove( 'servantly-si-thumb-saving' );
					} );
			} );

			servantlyMediaFrame.open();
		} );
	} );

	/* ── Custom autocomplete ────────────────────────────────────────────── */
	var servantlyAcData = {
		speakers: ( window.servantlyManage && window.servantlyManage.speakers ) || [],
		series:   ( window.servantlyManage && window.servantlyManage.series )   || []
	};

	function cclaSetupAc( inputEl, dropdownEl, suggestions ) {
		function rebuild( q ) {
			dropdownEl.innerHTML = '';
			var matches = q
				? suggestions.filter( function ( s ) { return s.toLowerCase().indexOf( q ) !== -1; } )
				: suggestions.slice( 0, 20 );
			if ( ! matches.length ) { dropdownEl.style.display = 'none'; return; }
			matches.forEach( function ( val ) {
				var li = document.createElement( 'li' );
				li.textContent = val;
				li.addEventListener( 'mousedown', function ( e ) {
					e.preventDefault();
					inputEl.value = val;
					var td = inputEl.closest( 'td' );
					if ( td ) { td.dataset.sort = val.toLowerCase(); }
					dropdownEl.style.display = 'none';
				} );
				dropdownEl.appendChild( li );
			} );
			dropdownEl.style.display = 'block';
		}

		inputEl.addEventListener( 'input', function () {
			rebuild( this.value.toLowerCase().trim() );
		} );

		inputEl.addEventListener( 'focus', function () {
			rebuild( this.value.toLowerCase().trim() );
		} );

		inputEl.addEventListener( 'blur', function () {
			setTimeout( function () { dropdownEl.style.display = 'none'; }, 160 );
		} );

		inputEl.addEventListener( 'keydown', function ( e ) {
			var items = dropdownEl.querySelectorAll( 'li' );
			if ( ! items.length ) { return; }
			var active = dropdownEl.querySelector( 'li.is-active' );
			var idx    = active ? Array.from( items ).indexOf( active ) : -1;
			if ( e.key === 'ArrowDown' ) {
				e.preventDefault();
				if ( active ) { active.classList.remove( 'is-active' ); }
				var next = items[ idx + 1 ] || items[ 0 ];
				next.classList.add( 'is-active' );
				next.scrollIntoView( { block: 'nearest' } );
			} else if ( e.key === 'ArrowUp' ) {
				e.preventDefault();
				if ( active ) { active.classList.remove( 'is-active' ); }
				var prev = items[ idx - 1 ] || items[ items.length - 1 ];
				prev.classList.add( 'is-active' );
				prev.scrollIntoView( { block: 'nearest' } );
			} else if ( e.key === 'Enter' ) {
				if ( active ) {
					e.preventDefault();
					inputEl.value = active.textContent;
					var td2 = inputEl.closest( 'td' );
					if ( td2 ) { td2.dataset.sort = active.textContent.toLowerCase(); }
					dropdownEl.style.display = 'none';
				}
			} else if ( e.key === 'Escape' ) {
				dropdownEl.style.display = 'none';
			}
		} );
	}

	document.querySelectorAll( '.servantly-si-ac-input' ).forEach( function ( input ) {
		var dropdown    = input.nextElementSibling;
		var acKey       = input.dataset.ac;
		var suggestions = servantlyAcData[ acKey ] || [];
		if ( dropdown && suggestions.length ) {
			cclaSetupAc( input, dropdown, suggestions );
		}
	} );

	/* ── Lock filter ───────────────────────────────────────────────────── */
	document.querySelectorAll( '.servantly-si-lock-filter' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			document.querySelectorAll( '.servantly-si-lock-filter' ).forEach( function ( b ) {
				b.classList.remove( 'is-active' );
			} );
			btn.classList.add( 'is-active' );

			var filter = btn.dataset.filter;
			document.querySelectorAll( '#servantly-si-tbody tr' ).forEach( function ( row ) {
				var lockBtn  = row.querySelector( '.servantly-si-lock-btn' );
				var isLocked = lockBtn && lockBtn.classList.contains( 'is-locked' );
				if ( filter === 'all' ) {
					row.style.display = '';
				} else if ( filter === 'locked' ) {
					row.style.display = isLocked ? '' : 'none';
				} else {
					row.style.display = ! isLocked ? '' : 'none';
				}
			} );
		} );
	} );

	/* ── Column sort ───────────────────────────────────────────────────── */
	var sortState = { col: -1, dir: 'asc' };
	var tbody     = document.getElementById( 'servantly-si-tbody' );

	document.querySelectorAll( '#servantly-si-manage-table thead th[data-col]' ).forEach( function ( th ) {
		var col = parseInt( th.dataset.col, 10 );
		if ( col === 0 || col === 8 || col === 9 ) { return; }

		th.addEventListener( 'click', function () {
			var dir = ( sortState.col === col && sortState.dir === 'asc' ) ? 'desc' : 'asc';
			sortState = { col: col, dir: dir };

			document.querySelectorAll( '#servantly-si-manage-table thead th' ).forEach( function ( h ) {
				h.classList.remove( 'sort-asc', 'sort-desc' );
			} );
			th.classList.add( dir === 'asc' ? 'sort-asc' : 'sort-desc' );

			var rows = Array.from( tbody.querySelectorAll( 'tr' ) );
			rows.sort( function ( a, b ) {
				var aVal = ( a.querySelectorAll( 'td' )[ col ] || {} ).dataset ? ( a.querySelectorAll( 'td' )[ col ] ).dataset.sort || '' : '';
				var bVal = ( b.querySelectorAll( 'td' )[ col ] || {} ).dataset ? ( b.querySelectorAll( 'td' )[ col ] ).dataset.sort || '' : '';
				var cmp  = aVal.localeCompare( bVal, undefined, { numeric: true, sensitivity: 'base' } );
				return dir === 'asc' ? cmp : -cmp;
			} );

			rows.forEach( function ( row ) { tbody.appendChild( row ); } );
		} );
	} );

	/* ── Description toggle ────────────────────────────────────────────── */
	document.querySelectorAll( '.servantly-si-desc-toggle' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var targetId = btn.dataset.target;
			var row = document.getElementById( targetId );
			if ( ! row ) { return; }
			var open = row.style.display !== 'none';
			row.style.display = open ? 'none' : 'table-row';
			btn.textContent   = open ? 'Desc \u25BC' : 'Desc \u25B2';
		} );
	} );

	/* ── Description save ──────────────────────────────────────────────── */
	document.querySelectorAll( '.servantly-si-desc-save-btn' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var row      = btn.closest( '.servantly-si-desc-row' );
			var postId   = btn.dataset.postId;
			var textarea = row.querySelector( '.servantly-si-desc-textarea' );
			var status   = row.querySelector( '.servantly-si-desc-status' );
			var data     = new FormData();

			data.append( 'action',      'servantly_si_save_sermon' );
			data.append( 'nonce',       nonce );
			data.append( 'post_id',     postId );
			data.append( 'description', textarea.value );

			btn.disabled    = true;
			btn.textContent = s.savingDesc || 'Saving\u2026';

			fetch( ajaxUrl, { method: 'POST', body: data } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( json ) {
					btn.disabled    = false;
					btn.textContent = s.saveDescription || 'Save Description';
					if ( json.success ) { servantlyMarkClean(); }
					status.textContent = json.success
						? ( s.savedDesc || '\u2713 Saved' )
						: ( s.errorDesc || '\u2717 Error' );
					status.style.color = json.success ? '#2e7d32' : '#b32d2e';
					setTimeout( function () { status.textContent = ''; }, 3000 );
				} )
				.catch( function () {
					btn.disabled    = false;
					btn.textContent = s.saveDescription || 'Save Description';
				} );
		} );
	} );

	/* ── Shared notice ─────────────────────────────────────────────────── */
	function showNotice( msg, success ) {
		if ( ! notice ) { return; }
		notice.className = 'notice ' + ( success ? 'notice-success' : 'notice-error' ) + ' inline';
		notice.querySelector( 'p' ).textContent = msg;
		notice.style.display = 'block';
		setTimeout( function () { notice.style.display = 'none'; }, 4000 );
	}
}() );
