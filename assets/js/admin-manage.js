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
			var row            = btn.closest( '.servantly-si-desc-row' );
			var postId         = btn.dataset.postId;
			var textarea       = row.querySelector( '.servantly-si-desc-textarea' );
			var excerptArea    = row.querySelector( '.servantly-si-excerpt-textarea' );
			var status         = row.querySelector( '.servantly-si-desc-status' );
			var data           = new FormData();

			data.append( 'action',      'servantly_si_save_sermon' );
			data.append( 'nonce',       nonce );
			data.append( 'post_id',     postId );
			data.append( 'description', textarea.value );
			if ( excerptArea ) {
				data.append( 'excerpt', excerptArea.value );
			}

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

	/* ── Resources row toggle ──────────────────────────────────────────────── */
	document.querySelectorAll( '.servantly-si-res-toggle' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var targetId = btn.dataset.target;
			var row = document.getElementById( targetId );
			if ( ! row ) { return; }
			var open = row.style.display !== 'none';
			row.style.display = open ? 'none' : 'table-row';
			btn.textContent   = open ? 'Files \u25BC' : 'Files \u25B2';
		} );
	} );

	/* ── Resources type toggle (PDF vs HTML) ────────────────────────────────── */
	document.querySelectorAll( '.servantly-si-res-type' ).forEach( function ( sel ) {
		sel.addEventListener( 'change', function () {
			var resource = sel.dataset.resource;
			var type     = sel.value;
			var resRow   = sel.closest( '.servantly-si-res-row' );
			if ( ! resRow ) { return; }
			var pdfWrap  = resRow.querySelector( '.servantly-si-res-pdf-wrap--' + resource );
			var htmlWrap = resRow.querySelector( '.servantly-si-res-html-wrap--' + resource );
			if ( pdfWrap )  { pdfWrap.style.display  = type === 'pdf'  ? '' : 'none'; }
			if ( htmlWrap ) { htmlWrap.style.display = type === 'html' ? '' : 'none'; }
		} );
	} );

	/* ── MP3 media picker ────────────────────────────────────────────────────── */
	var servantlyAudioFrame  = null;
	var servantlyAudioTarget = null;

	document.querySelectorAll( '.servantly-si-mp3-pick' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			servantlyAudioTarget = btn.closest( '.servantly-si-res-fields--mp3' );

			if ( servantlyAudioFrame ) {
				servantlyAudioFrame.open();
				return;
			}

			if ( ! ( window.wp && window.wp.media ) ) { return; }

			servantlyAudioFrame = window.wp.media( {
				title:    s.chooseAudio  || 'Choose Audio File',
				button:   { text: s.useThisAudio || 'Use this file' },
				multiple: false,
				library:  { type: 'audio' }
			} );

			servantlyAudioFrame.on( 'select', function () {
				var attachment = servantlyAudioFrame.state().get( 'selection' ).first().toJSON();
				var url        = attachment.url;
				var wrap       = servantlyAudioTarget;
				if ( ! wrap ) { return; }
				var urlInput = wrap.querySelector( '.servantly-si-mp3-url' );
				var nameSpan = wrap.querySelector( '.servantly-si-mp3-filename' );
				var clearBtn = wrap.querySelector( '.servantly-si-mp3-clear' );
				if ( urlInput ) { urlInput.value = url; }
				if ( nameSpan ) { nameSpan.textContent = attachment.filename || url.split( '/' ).pop(); }
				if ( clearBtn ) { clearBtn.style.display = ''; }
				servantlyMarkDirty();
			} );

			servantlyAudioFrame.open();
		} );
	} );

	/* ── MP3: remove the chosen file (falls back to podcast audio) ───────────── */
	document.querySelectorAll( '.servantly-si-mp3-clear' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var wrap     = btn.closest( '.servantly-si-res-fields--mp3' );
			var urlInput = wrap ? wrap.querySelector( '.servantly-si-mp3-url' ) : null;
			var nameSpan = wrap ? wrap.querySelector( '.servantly-si-mp3-filename' ) : null;
			if ( urlInput ) { urlInput.value = ''; }
			if ( nameSpan ) { nameSpan.textContent = nameSpan.dataset.fallback || ''; }
			btn.style.display = 'none';
			servantlyMarkDirty();
		} );
	} );

	/* ── MP3: follow the site default, or set it for this sermon ─────────────── */
	function servantlyMp3SetFollows( chk, follows ) {
		var section = chk.closest( '.servantly-si-res-section' );
		var text    = section ? section.querySelector( '.servantly-si-mp3-default-text' ) : null;
		var reset   = section ? section.querySelector( '.servantly-si-mp3-use-default' ) : null;
		chk.dataset.followsDefault = follows ? '1' : '0';
		if ( text ) { text.textContent = follows ? text.dataset.follows : text.dataset.override; }
		if ( reset ) { reset.style.display = follows ? 'none' : ''; }
	}

	document.querySelectorAll( '.servantly-si-res-enabled[data-resource="mp3"]' ).forEach( function ( chk ) {
		chk.addEventListener( 'change', function () {
			servantlyMp3SetFollows( chk, false );
		} );

		var section = chk.closest( '.servantly-si-res-section' );
		var reset   = section ? section.querySelector( '.servantly-si-mp3-use-default' ) : null;
		if ( reset ) {
			reset.addEventListener( 'click', function () {
				chk.checked = '1' === chk.dataset.siteDefault;
				servantlyMp3SetFollows( chk, true );
				servantlyMarkDirty();
			} );
		}
	} );

	/* ── PDF media picker ────────────────────────────────────────────────────── */
	var servantlyPdfFrame  = null;
	var servantlyPdfTarget = null;

	document.querySelectorAll( '.servantly-si-pdf-pick' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			servantlyPdfTarget = btn.closest( '.servantly-si-res-pdf-wrap' );

			if ( servantlyPdfFrame ) {
				servantlyPdfFrame.open();
				return;
			}

			if ( ! ( window.wp && window.wp.media ) ) { return; }

			servantlyPdfFrame = window.wp.media( {
				title:    'Choose PDF / File',
				button:   { text: 'Use this file' },
				multiple: false,
			} );

			servantlyPdfFrame.on( 'select', function () {
				var attachment = servantlyPdfFrame.state().get( 'selection' ).first().toJSON();
				var url        = attachment.url;
				var wrap       = servantlyPdfTarget;
				if ( ! wrap ) { return; }
				var urlInput = wrap.querySelector( '.servantly-si-res-pdf-url' );
				var nameSpan = wrap.querySelector( '.servantly-si-pdf-filename' );
				if ( urlInput ) { urlInput.value = url; }
				if ( nameSpan ) { nameSpan.textContent = attachment.filename || url.split( '/' ).pop(); }
				servantlyMarkDirty();
			} );

			servantlyPdfFrame.open();
		} );
	} );

	/* ── Resources save ──────────────────────────────────────────────────────── */
	document.querySelectorAll( '.servantly-si-res-save-btn' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var resRow = btn.closest( '.servantly-si-res-row' );
			var postId = btn.dataset.postId;
			var status = resRow ? resRow.querySelector( '.servantly-si-res-status' ) : null;
			var data   = new FormData();

			data.append( 'action',  'servantly_si_save_sermon' );
			data.append( 'nonce',   nonce );
			data.append( 'post_id', postId );

			// MP3.
			var mp3Chk = resRow ? resRow.querySelector( '.servantly-si-res-enabled[data-resource="mp3"]' ) : null;
			if ( mp3Chk ) {
				data.append( 'mp3_enabled', '1' === mp3Chk.dataset.followsDefault ? 'default' : ( mp3Chk.checked ? '1' : '0' ) );
			}
			var mp3Url = resRow ? resRow.querySelector( '.servantly-si-mp3-url' ) : null;
			if ( mp3Url ) { data.append( 'mp3_url', mp3Url.value ); }

			// Notes.
			var notesChk  = resRow ? resRow.querySelector( '.servantly-si-res-enabled[data-resource="notes"]' ) : null;
			if ( notesChk ) { data.append( 'notes_enabled', notesChk.checked ? '1' : '0' ); }
			var notesType = resRow ? resRow.querySelector( '.servantly-si-res-type[data-resource="notes"]' ) : null;
			if ( notesType ) { data.append( 'notes_type', notesType.value ); }
			var notesPdf  = resRow ? resRow.querySelector( '.servantly-si-res-pdf-url[data-resource="notes"]' ) : null;
			if ( notesPdf ) { data.append( 'notes_pdf_url', notesPdf.value ); }
			var notesHtml = resRow ? resRow.querySelector( '.servantly-si-res-html[data-resource="notes"]' ) : null;
			if ( notesHtml ) { data.append( 'notes_html', notesHtml.value ); }

			// Transcript.
			var transChk  = resRow ? resRow.querySelector( '.servantly-si-res-enabled[data-resource="transcript"]' ) : null;
			if ( transChk ) { data.append( 'transcript_enabled', transChk.checked ? '1' : '0' ); }
			var transType = resRow ? resRow.querySelector( '.servantly-si-res-type[data-resource="transcript"]' ) : null;
			if ( transType ) { data.append( 'transcript_type', transType.value ); }
			var transPdf  = resRow ? resRow.querySelector( '.servantly-si-res-pdf-url[data-resource="transcript"]' ) : null;
			if ( transPdf ) { data.append( 'transcript_pdf_url', transPdf.value ); }
			var transHtml = resRow ? resRow.querySelector( '.servantly-si-res-html[data-resource="transcript"]' ) : null;
			if ( transHtml ) { data.append( 'transcript_html', transHtml.value ); }

			btn.disabled    = true;
			btn.textContent = s.savingRes || 'Saving\u2026';
			if ( status ) { status.textContent = ''; }

			fetch( ajaxUrl, { method: 'POST', body: data } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( json ) {
					btn.disabled    = false;
					btn.textContent = s.saveResources || 'Save Resources';
					if ( status ) {
						status.textContent = json.success ? ( s.savedRes || '\u2713 Saved' ) : ( s.errorRes || '\u2717 Error' );
						status.style.color = json.success ? '#2e7d32' : '#b32d2e';
						setTimeout( function () { status.textContent = ''; }, 3000 );
					}
					if ( json.success ) { servantlyMarkClean(); }
				} )
				.catch( function () {
					btn.disabled    = false;
					btn.textContent = s.saveResources || 'Save Resources';
					if ( status ) {
						status.textContent = s.errorRes || '\u2717 Error';
						status.style.color = '#b32d2e';
					}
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
