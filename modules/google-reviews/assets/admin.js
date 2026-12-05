/**
 * Google Reviews module pages: the framework's confirm popup (SBTweaksConfirm)
 * and progress popup (SBTweaksProgress) for everything that asks first or
 * takes a while, copy buttons, the add business search, and the backup file
 * picker. Settings come from wp_localize_script as sbgrAdmin.
 */
( function () {
	'use strict';

	var cfg      = window.sbgrAdmin || {};
	var confirmP = window.SBTweaksConfirm;
	var progress = window.SBTweaksProgress;

	function post( action, nonce, fields ) {
		var body = new FormData();

		body.append( 'action', action );
		body.append( '_wpnonce', nonce );

		Object.keys( fields || {} ).forEach( function ( k ) {
			body.append( k, fields[ k ] );
		} );

		return fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) {
			return r.json();
		} );
	}

	function ask( options, then ) {
		if ( confirmP ) {
			confirmP.open( options, then );
		} else {
			then( false );
		}
	}

	function plural( n, word ) {
		return n + ' ' + word + ( 1 === n ? '' : 's' );
	}

	/* Copy buttons and chips */
	document.addEventListener( 'click', function ( e ) {
		var el = e.target.closest( '[data-sbgr-copy]' );

		if ( ! el ) {
			return;
		}

		var tip  = el.getAttribute( 'data-sb-tip' ) || '';
		var done = function () {
			el.setAttribute( 'data-sb-tip', 'Copied' );
			el.classList.add( 'is-copied' );
			window.setTimeout( function () {
				el.setAttribute( 'data-sb-tip', tip );
				el.classList.remove( 'is-copied' );
			}, 1200 );
		};

		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( el.getAttribute( 'data-sbgr-copy' ) ).then( done, function () {} );
		}
	} );

	/*
	 * Add business: a popup with a search box. The search runs through
	 * admin-ajax (one Outscraper call each time) and lists what Google found,
	 * each with a tick box. Add posts the ticked Place IDs to
	 * sbgr_add_businesses; the details come from the search kept on the server.
	 */
	function el( tag, cls, text ) {
		var node = document.createElement( tag );

		if ( cls ) {
			node.className = cls;
		}

		if ( undefined !== text && null !== text ) {
			node.textContent = text;
		}

		return node;
	}

	function openLookup() {
		var addForm = document.getElementById( 'sbgr-add-form' );

		if ( ! confirmP || ! addForm ) {
			return;
		}

		var body    = el( 'div', 'sbgr-find' );
		var row     = el( 'div', 'sbgr-find__row' );
		var field   = el( 'input', 'regular-text' );
		var go      = el( 'button', 'button', 'Search' );
		var note    = el( 'p', 'sbgr-find__note', 'Search by business name and suburb. Each search uses one Outscraper API call.' );
		var list    = el( 'div', 'sbgr-find__list' );
		var picked  = {};
		var $modal;

		field.type        = 'search';
		field.placeholder = 'Business name, suburb';
		field.setAttribute( 'aria-label', 'Business name and suburb' );
		go.type           = 'button';

		row.appendChild( field );
		row.appendChild( go );
		body.appendChild( row );
		body.appendChild( note );
		body.appendChild( list );

		var addButton = function () {
			return $modal ? $modal.find( '.sb-tweaks-dialog__go' )[0] : null;
		};

		var refresh = function () {
			var n   = Object.keys( picked ).length;
			var btn = addButton();

			if ( btn ) {
				btn.disabled    = ! n;
				btn.textContent = n > 1 ? 'Add ' + n + ' businesses' : 'Add business';
			}
		};

		var show = function ( results ) {
			list.innerHTML = '';
			picked         = {};
			refresh();

			if ( ! results.length ) {
				list.appendChild( el( 'p', 'sbgr-find__empty', 'Nothing matched. Try adding the suburb or state.' ) );
				return;
			}

			results.forEach( function ( r ) {
				var item  = el( 'label', 'sbgr-pick' + ( r.added ? ' is-added' : '' ) );
				var box   = el( 'input' );
				var text  = el( 'span', 'sbgr-pick__text' );
				var name  = el( 'strong', 'sbgr-pick__name', r.name );
				var bits  = [];

				box.type     = 'checkbox';
				box.value    = r.place_id;
				box.disabled = !! r.added;
				box.checked  = !! r.added;

				if ( r.rating ) {
					bits.push( r.rating + ' stars from ' + r.reviews + ' review' + ( 1 === r.reviews ? '' : 's' ) );
				} else {
					bits.push( 'No rating yet' );
				}

				if ( r.category ) {
					bits.push( r.category );
				}

				text.appendChild( name );

				if ( r.verified ) {
					name.appendChild( el( 'span', 'sbgr-pick__tag', 'Verified' ) );
				}

				if ( r.added ) {
					name.appendChild( el( 'span', 'sbgr-pick__tag is-added', 'Already added' ) );
				}

				text.appendChild( el( 'span', 'sbgr-pick__line', r.address || 'No address' ) );
				text.appendChild( el( 'span', 'sbgr-pick__line sbgr-muted', bits.join( ' · ' ) + ( r.website ? ' · ' + r.website : '' ) ) );

				box.addEventListener( 'change', function () {
					if ( box.checked ) {
						picked[ r.place_id ] = true;
					} else {
						delete picked[ r.place_id ];
					}

					item.classList.toggle( 'is-picked', box.checked );
					refresh();
				} );

				item.appendChild( box );
				item.appendChild( text );
				list.appendChild( item );
			} );
		};

		var search = function () {
			var query = field.value.trim();

			if ( ! query || go.disabled ) {
				return;
			}

			go.disabled    = true;
			field.disabled = true;
			list.innerHTML = '';
			picked         = {};
			refresh();

			var busy = el( 'p', 'sbgr-find__busy' );

			busy.appendChild( el( 'span', 'spinner is-active' ) );
			busy.appendChild( document.createTextNode( 'Searching Google for ' + query ) );
			list.appendChild( busy );

			post( 'sbgr_lookup', cfg.nonceLookup, { query: query } ).then( function ( res ) {
				if ( ! res || ! res.success ) {
					list.innerHTML = '';
					list.appendChild( el( 'p', 'sbgr-find__error', res && res.data && res.data.message ? res.data.message : 'The search did not work. Try again.' ) );
					return;
				}

				show( res.data.results || [] );
			} ).catch( function () {
				list.innerHTML = '';
				list.appendChild( el( 'p', 'sbgr-find__error', 'The search did not finish. Check the connection and try again.' ) );
			} ).then( function () {
				go.disabled    = false;
				field.disabled = false;
				field.focus();
			} );
		};

		go.addEventListener( 'click', search );
		field.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				search();
			}
		} );

		$modal = confirmP.open( {
			title: 'Add a business',
			body: body,
			action: 'Add business'
		}, function () {
			var ids = Object.keys( picked );

			if ( ! ids.length ) {
				return;
			}

			ids.forEach( function ( id ) {
				var input = document.createElement( 'input' );

				input.type  = 'hidden';
				input.name  = 'place_ids[]';
				input.value = id;
				addForm.appendChild( input );
			} );

			addForm.submit();
		} );

		$modal.find( '.sb-tweaks-dialog' ).addClass( 'sbgr-find-dialog' );
		refresh();
		field.focus();
	}

	document.addEventListener( 'click', function ( e ) {
		if ( e.target.closest( '.sbgr-add-business' ) ) {
			e.preventDefault();
			openLookup();
		}
	} );

	/*
	 * Sync in the progress window (sbgr-sync.php): ask, start, then one Google
	 * request at a time, each a batch of reviews saved straight away. The bar
	 * follows the reviews read, Stop keeps what was saved, and the report
	 * says what came in. Close reloads the page.
	 */
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.sbgr-sync-run' );

		if ( ! btn || ! progress ) {
			return;
		}

		var mode  = btn.getAttribute( 'data-mode' ) || 'new';
		var place = btn.getAttribute( 'data-place' ) || '';
		var title = btn.getAttribute( 'data-title' ) || 'Sync reviews';

		var opts = {
			title: title,
			message: btn.getAttribute( 'data-ask' ) || '',
			action: btn.getAttribute( 'data-action' ) || 'Sync'
		};

		if ( btn.getAttribute( 'data-tone' ) ) {
			opts.tone = btn.getAttribute( 'data-tone' );
		}

		ask( opts, function () {
			var job = progress.open( title, { stop: true } );

			var report = function ( d ) {
				( d.lines || [] ).forEach( function ( line ) {
					job.log( line[0], line[1], !! line[2] );
				} );

				if ( d.stopped ) {
					job.finish( 'Stopped. Everything already imported is kept' );
				} else {
					var bits = [];

					if ( d.imported ) {
						bits.push( plural( d.imported, 'new review' ) );
					}

					if ( d.updated ) {
						bits.push( d.updated + ' updated' );
					}

					if ( d.binned ) {
						bits.push( d.binned + ' moved to the bin' );
					}

					job.finish( bits.length ? 'Sync done, ' + bits.join( ', ' ) : ( 'all' === mode ? 'Sync done, nothing changed' : 'Sync done, nothing new' ) );
				}
			};

			var giveUp = function ( message ) {
				job.fail( message );
				post( 'sbgr_sync_stop', cfg.nonceSync ).catch( function () {} );
			};

			var total = 0;

			var step = function () {
				if ( job.stopping() ) {
					job.status( 'Stopping' );
					post( 'sbgr_sync_stop', cfg.nonceSync ).then( function ( res ) {
						report( res && res.data ? res.data : { stopped: true } );
					} ).catch( function () {
						job.fail( 'Stopped, but the page could not confirm it. Anything already imported is kept.' );
					} );
					return;
				}

				post( 'sbgr_sync_step', cfg.nonceSync ).then( function ( res ) {
					if ( ! res || ! res.success ) {
						giveUp( res && res.data && res.data.message ? res.data.message : 'The sync stopped. Anything already imported is kept.' );
						return;
					}

					var d = res.data;

					if ( d.done ) {
						report( d );
						return;
					}

					var where = d.business + ': ' + ( d.page ? 'batch ' + d.page + ', ' + d.read + ' read' : 'starting' );

					if ( d.total ) {
						job.step( Math.min( d.processed, d.total ), d.total, where );
					} else {
						job.current( where );
					}

					job.status( plural( d.imported, 'new review' ) + ' so far, ' + d.skipped + ' already held' );
					step();
				} ).catch( function () {
					giveUp( 'The connection dropped. Anything already imported is kept; sync again to carry on.' );
				} );
			};

			job.busy();
			job.status( 'Starting' );

			post( 'sbgr_sync_start', cfg.nonceSync, { mode: mode, place_id: place } ).then( function ( res ) {
				if ( ! res || ! res.success ) {
					job.fail( res && res.data && res.data.message ? res.data.message : 'The sync could not start.' );
					return;
				}

				total = res.data.total;

				if ( total ) {
					job.step( 0, total, res.data.businesses[0] + ': asking Google' );
				} else {
					job.current( res.data.businesses[0] + ': asking Google' );
				}

				job.status( 'Batches of ' + res.data.size + ' reviews' );
				step();
			} ).catch( function () {
				job.fail( 'The sync could not start. Check the connection and try again.' );
			} );
		} );
	} );

	/* Remove business */
	document.addEventListener( 'click', function ( e ) {
		var btn  = e.target.closest( '.sbgr-remove' );
		var form = document.getElementById( 'sbgr-remove-form' );

		if ( ! btn || ! form ) {
			return;
		}

		var held   = parseInt( btn.getAttribute( 'data-held' ), 10 ) || 0;
		var name   = btn.getAttribute( 'data-name' );
		var backup = backupBox();

		ask( {
			title: 'Remove ' + name,
			message: 'Disconnect this business from the site. Syncing stops for it. Deleted reviews cannot be brought back without a backup.',
			body: backup.el,
			check: held ? 'Also delete its ' + plural( held, 'imported review' ) : 'Also delete its imported reviews',
			action: 'Remove',
			tone: 'danger'
		}, function ( checked ) {
			form.querySelector( 'input[name="place_id"]' ).value       = btn.getAttribute( 'data-place' );
			form.querySelector( 'input[name="delete_reviews"]' ).value = checked ? '1' : '';
			form.querySelector( 'input[name="backup"]' ).value         = backup.box.checked ? '1' : '';
			form.submit();
		} );
	} );

	/* Change a business's short name */
	document.addEventListener( 'click', function ( e ) {
		var btn  = e.target.closest( '.sbgr-slug-edit' );
		var form = document.getElementById( 'sbgr-slug-form' );

		if ( ! btn || ! form ) {
			return;
		}

		var input = document.createElement( 'input' );
		var wrap  = document.createElement( 'div' );

		input.type      = 'text';
		input.className = 'regular-text sbgr-slug-input';
		input.value     = btn.getAttribute( 'data-slug' ) || '';
		input.setAttribute( 'aria-label', 'Short name' );
		input.setAttribute( 'spellcheck', 'false' );
		wrap.className  = 'sbgr-slug-wrap';
		wrap.appendChild( input );

		// Lowercase letters, numbers and hyphens, as it is saved.
		input.addEventListener( 'input', function () {
			var at = input.selectionStart;
			input.value = input.value.toLowerCase().replace( /[^a-z0-9-]+/g, '-' ).replace( /-{2,}/g, '-' );
			input.setSelectionRange( at, at );
		} );

		ask( {
			title: 'Short name for ' + btn.getAttribute( 'data-name' ),
			message: 'Picks this business in shortcodes and Bricks tags, as its Place ID does. Lowercase letters, numbers and hyphens. Anything already using the old short name will need changing to match.',
			body: wrap,
			action: 'Save'
		}, function () {
			form.querySelector( 'input[name="place_id"]' ).value = btn.getAttribute( 'data-place' );
			form.querySelector( 'input[name="slug"]' ).value     = input.value.replace( /^-+|-+$/g, '' );
			form.submit();
		} );

		setTimeout( function () {
			input.focus();
			input.select();
		}, 50 );
	} );

	/* Delete all reviews for one business, keeping the business */
	document.addEventListener( 'click', function ( e ) {
		var btn  = e.target.closest( '.sbgr-wipe' );
		var form = document.getElementById( 'sbgr-wipe-form' );

		if ( ! btn || ! form ) {
			return;
		}

		var held   = parseInt( btn.getAttribute( 'data-held' ), 10 ) || 0;
		var name   = btn.getAttribute( 'data-name' );
		var backup = backupBox();

		ask( {
			title: 'Delete all reviews for ' + name,
			message: 'Deletes all ' + plural( held, 'review' ) + ' held for this business, for good. The business stays connected, and Sync reviews brings them back from Google (at API cost) or restore them from a backup.',
			body: backup.el,
			action: 'Delete',
			tone: 'danger'
		}, function () {
			form.querySelector( 'input[name="place_id"]' ).value = btn.getAttribute( 'data-place' );
			form.querySelector( 'input[name="backup"]' ).value   = backup.box.checked ? '1' : '';
			form.submit();
		} );
	} );

	/* The backup box in the delete and remove popups: ticked, so a backup is taken unless unticked. */
	function backupBox() {
		var row  = document.createElement( 'label' );
		var box  = document.createElement( 'input' );
		var text = document.createElement( 'span' );
		var name = document.createElement( 'strong' );
		var note = document.createElement( 'span' );
		var wrap = document.createElement( 'div' );

		wrap.className = 'sbgr-erase';
		row.className  = 'sbgr-erase__row';
		box.type       = 'checkbox';
		box.checked    = true;
		note.className = 'sbgr-erase__note';

		name.textContent = 'Back up all reviews first (recommended)';
		note.textContent = 'Saves every review on the site to the backup on Settings, replacing the one there. Download it from Settings to keep a copy off the site.';

		text.appendChild( name );
		text.appendChild( note );
		row.appendChild( box );
		row.appendChild( text );
		wrap.appendChild( row );

		return { el: wrap, box: box };
	}

	/* Check for reviews Google has removed */
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.sbgr-check' );

		if ( ! btn || ! progress ) {
			return;
		}

		var scope = btn.getAttribute( 'data-scope' );
		var held  = parseInt( btn.getAttribute( 'data-held' ), 10 ) || 0;
		var name  = btn.getAttribute( 'data-name' );
		var place = btn.getAttribute( 'data-place' );
		var cost  = 'full' === scope ? 'Reads all ' + plural( held, 'review' ) + ' from Google, about ' + held + ' API units.' : 'Reads the 1 and 2 star reviews only, about one API call.';

		ask( {
			title: 'Check ' + name,
			message: cost + ' Anything Google has removed goes to the bin.',
			action: 'Check'
		}, function () {
			var job = progress.open( 'Checking ' + name );

			job.busy();
			job.status( 'Asking Google for the review list' );

			var step = function ( cursor, seen ) {
				post( 'sbgr_check_step', cfg.nonceCheck, { place_id: place, scope: scope, cursor: cursor || '', seen: seen || 0 } ).then( function ( res ) {
					if ( ! res.success ) {
						job.fail( res.data && res.data.message ? res.data.message : 'The check did not finish. Nothing was binned.' );
						return;
					}

					var d = res.data;

					if ( ! d.done ) {
						job.status( 'Reading reviews from Google' );
						job.current( d.seen + ' read so far' );
						step( d.cursor, d.seen );
						return;
					}

					( d.gone || [] ).forEach( function ( g ) {
						job.log( g, 'moved to the bin' );
					} );

					job.finish( d.gone && d.gone.length ? 'Moved ' + d.gone.length + ' to the bin' : 'Nothing has been removed from Google' );
				} ).catch( function () {
					job.fail( 'The request did not finish. Nothing was binned.' );
				} );
			};

			step( '', 0 );
		} );
	} );

	/*
	 * Test fetch: ask, then run it in the progress window, which stays open
	 * with a report of what came back. Close reloads Settings at the results.
	 */
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.sbgr-preview-run' );

		if ( ! btn || ! progress ) {
			return;
		}

		var field = btn.form ? btn.form.querySelector( 'input[name="sbgr_count"]' ) : null;
		var count = Math.max( 1, Math.min( 100, parseInt( field ? field.value : '10', 10 ) || 10 ) );

		ask( {
			title: 'Test fetch',
			message: 'Fetch ' + plural( count, 'review' ) + ' from Google to see what would be saved? It makes an API call but writes nothing.',
			action: 'Fetch'
		}, function () {
			var job = progress.open( 'Test fetch' );

			job.busy();
			job.status( 'Asking Google for ' + plural( count, 'review' ) );

			post( 'sbgr_preview', cfg.noncePreview, { sbgr_count: count } ).then( function ( res ) {
				if ( ! res || ! res.success ) {
					job.fail( res && res.data && res.data.message ? res.data.message : 'The test fetch did not finish. Nothing was saved.' );
					return;
				}

				var d = res.data;

				job.log( 'Asked for', String( d.requested ) );
				job.log( 'Google sent', String( d.returned ) );
				job.log( 'Would be new', String( d.new ) );
				job.log( 'Already held', String( d.held ) );
				job.log( 'With a reply', String( d.reply ) );
				job.log( 'Rating only, no words', String( d.rating_only ) );

				[ '5', '4', '3', '2', '1' ].forEach( function ( n ) {
					if ( d.stars && d.stars[ n ] ) {
						job.log( n + ( '1' === n ? ' star' : ' stars' ), String( d.stars[ n ] ) );
					}
				} );

				job.finish( 'Test fetch done, nothing saved', function () {
					window.location.href = cfg.previewDone;
				} );
			} ).catch( function () {
				job.fail( 'The request did not finish. Nothing was saved.' );
			} );
		} );
	} );

	/*
	 * Reset everything: tick what to erase (Sam, 17 November 2026), then
	 * confirm it. The ticked parts go to the server as sbgr_parts[].
	 */
	var reset = document.getElementById( 'sbgr-reset' );

	if ( reset ) {
		reset.addEventListener( 'click', function () {
			var form  = document.getElementById( 'sbgr-reset-form' );
			var parts = [];

			try {
				parts = JSON.parse( reset.getAttribute( 'data-parts' ) || '[]' );
			} catch ( err ) {
				parts = [];
			}

			var list  = document.createElement( 'div' );
			var boxes = [];

			list.className = 'sbgr-erase';

			parts.forEach( function ( p ) {
				var row  = document.createElement( 'label' );
				var box  = document.createElement( 'input' );
				var text = document.createElement( 'span' );
				var name = document.createElement( 'strong' );
				var note = document.createElement( 'span' );

				row.className  = 'sbgr-erase__row' + ( p[3] ? ' is-locked' : '' );
				box.type       = 'checkbox';
				box.value      = p[0];
				box.checked    = ! p[3];
				box.disabled   = !! p[3];
				note.className = 'sbgr-erase__note';

				name.textContent = p[1];
				note.textContent = p[2];

				text.appendChild( name );
				text.appendChild( note );
				row.appendChild( box );
				row.appendChild( text );
				list.appendChild( row );

				if ( ! p[3] ) {
					boxes.push( box );
				}
			} );

			ask( {
				title: 'Reset everything',
				message: 'Tick what to erase. It cannot be undone, so download a backup first if there is any chance you need it again.',
				body: list,
				check: 'I understand what is ticked will be erased',
				action: 'Erase',
				tone: 'danger'
			}, function ( checked ) {
				var picked = boxes.filter( function ( box ) {
					return box.checked;
				} );

				if ( ! checked || ! picked.length ) {
					if ( confirmP && confirmP.tell ) {
						confirmP.tell( {
							title: 'Nothing erased',
							message: ! picked.length ? 'Nothing was ticked to erase.' : 'Tick the box to confirm, then try again.'
						} );
					}
					return;
				}

				picked.forEach( function ( box ) {
					var input = document.createElement( 'input' );

					input.type  = 'hidden';
					input.name  = 'sbgr_parts[]';
					input.value = box.value;
					form.appendChild( input );
				} );

				form.querySelector( 'input[name="sbgr_confirm"]' ).value = 'RESET';
				form.submit();
			} );
		} );
	}

	/* Backup file picker */
	document.querySelectorAll( '.sbgr-upload' ).forEach( function ( form ) {
		var input  = form.querySelector( 'input[type="file"]' );
		var button = form.querySelector( 'button' );
		var note   = form.querySelector( '.sbgr-upload__note' );

		input.addEventListener( 'change', function () {
			var file = input.files && input.files[0];
			var ok   = !! file && file.name.toLowerCase().slice( -5 ) === '.json';

			button.disabled  = ! ok;
			note.textContent = ! file ? '' : ( ok ? Math.round( file.size / 1024 ) + ' KB' : 'That needs to be a .json file.' );
		} );
	} );

	/* A full sync: download, then import in batches */
	var jobEl = document.getElementById( 'sbgr-job' );

	if ( jobEl && progress ) {
		var stopped = false;
		var job     = progress.open( 'Syncing all reviews', {
			stop: function () {
				stopped = true;
			}
		} );
		var done = function () {
			window.location.href = cfg.syncDone;
		};

		var batch = function () {
			if ( stopped || job.stopping() ) {
				var cancelForm = document.getElementById( 'sbgr-cancel-queue' );

				fetch( cancelForm.action, { method: 'POST', body: new FormData( cancelForm ), credentials: 'same-origin' } ).then( function () {
					job.finish( 'Stopped. Anything already imported is kept.', function () {
						window.location.reload();
					} );
				} );
				return;
			}

			post( 'sbgr_process_batch', cfg.nonceBatch ).then( function ( res ) {
				if ( ! res.success ) {
					job.fail( res.data && res.data.message ? res.data.message : 'The import stopped.' );
					return;
				}

				var d = res.data;

				job.step( d.processed, d.total, d.imported + ' imported so far' );
				job.status( 'Importing ' + d.processed + ' of ' + d.total );

				if ( d.done ) {
					job.log( 'Imported', String( d.imported ) );
					job.log( 'Already held', String( d.skipped ) );

					if ( d.filtered ) {
						job.log( 'Below the lowest rating', String( d.filtered ) );
					}

					job.finish( 'Sync complete', done );
					return;
				}

				window.setTimeout( batch, 150 );
			} ).catch( function () {
				job.fail( 'Connection problem. Reload the page to carry on where it stopped.' );
			} );
		};

		if ( jobEl.getAttribute( 'data-fetch' ) ) {
			job.busy();
			job.status( 'Downloading reviews from Google' );

			post( 'sbgr_do_fetch', cfg.nonceFetch ).then( function ( res ) {
				if ( ! res.success ) {
					job.fail( res.data && res.data.message ? res.data.message : 'The download failed.' );
					return;
				}

				if ( res.data.nothing_new ) {
					job.finish( 'Nothing new to import', done );
					return;
				}

				job.status( 'Downloaded ' + res.data.total + ' reviews' );
				batch();
			} ).catch( function () {
				job.fail( 'Connection problem during the download. Reload the page to try again.' );
			} );
		} else {
			job.step( parseInt( jobEl.getAttribute( 'data-processed' ), 10 ) || 0, parseInt( jobEl.getAttribute( 'data-total' ), 10 ) || 0 );
			batch();
		}
	}
} )();
