/**
 * Clamp Calculator (SB_Site_Kit_Clamp): the variables table and settings. Reset
 * puts the settings back to the defaults (saved like any other change). Adds and removes
 * rows (asking first for one already in Bricks), tidies names as they're
 * typed, keeps the column headings in step with the screen widths, and stops
 * a save that Bricks would refuse: a missing name or size, a name used twice,
 * or one another Bricks variable already has. The clamp() is worked out when
 * the page saves (SB_Site_Kit_Clamp::save()).
 */
( function () {
	'use strict';

	var form  = document.getElementById( 'sb-site-kit-clamp-form' );
	var list  = document.getElementById( 'sb-site-kit-clamp-rows' );
	var tpl   = document.getElementById( 'sb-site-kit-clamp-template' );
	var add   = document.getElementById( 'sb-site-kit-clamp-add' );
	var empty = document.getElementById( 'sb-site-kit-clamp-empty' );

	if ( ! form || ! list || ! tpl || ! add ) {
		return;
	}

	var taken = ( window.sbSiteKitClamp && window.sbSiteKitClamp.taken ) || [];

	function toast( message ) {
		if ( window.SBTweaksUI && window.SBTweaksUI.toast ) {
			window.SBTweaksUI.toast( message, 'danger' );
		}
	}

	/** As Bricks keeps it: lowercase, spaces to -, no leading --. */
	function clean( name ) {
		return name.toLowerCase().trim().replace( /^-+/, '' ).replace( /\s+/g, '-' ).replace( /[^a-z0-9_-]/g, '' ).slice( 0, 80 );
	}

	function changed() {
		list.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}

	function showEmpty() {
		if ( empty ) {
			empty.hidden = list.children.length > 0;
		}
	}

	/* The column headings follow the screen widths. */
	var heads = {
		sb_clamp_min_screen: document.getElementById( 'sb-clamp-head-min' ),
		sb_clamp_max_screen: document.getElementById( 'sb-clamp-head-max' )
	};

	Object.keys( heads ).forEach( function ( name ) {
		var input = form.elements[ name ];

		if ( input && heads[ name ] ) {
			input.addEventListener( 'input', function () {
				var v = input.value.trim();
				heads[ name ].textContent = v === '' ? '' : 'At ' + v + 'px';
			} );
		}
	} );

	/* Reset: the three settings back to the defaults, greyed out while they match. */
	var reset    = document.getElementById( 'sb-site-kit-clamp-reset' );
	var settings = [ 'sb_clamp_root', 'sb_clamp_min_screen', 'sb_clamp_max_screen' ].map( function ( name ) {
		return form.elements[ name ];
	} ).filter( Boolean );

	/* A setting that isn't the default gets its own border, and Reset lights up. */
	function checkReset() {
		settings.forEach( function ( input ) {
			input.classList.toggle( 'is-custom', Number( input.value ) !== Number( input.getAttribute( 'data-default' ) ) );
		} );

		if ( reset ) {
			reset.disabled = settings.every( function ( input ) {
				return ! input.classList.contains( 'is-custom' );
			} );
		}
	}

	settings.forEach( function ( input ) {
		input.addEventListener( 'input', checkReset );
	} );

	if ( reset ) {
		reset.addEventListener( 'click', function () {
			settings.forEach( function ( input ) {
				input.value = input.getAttribute( 'data-default' );
				input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} );
		} );
	}

	checkReset();

	add.addEventListener( 'click', function () {
		var row = tpl.content.firstElementChild.cloneNode( true );

		list.appendChild( row );
		row.querySelector( 'input[type="text"]' ).focus();
		showEmpty();
		changed();
	} );

	/* Copy: var(--name), ready to paste into CSS. */
	function copyText( text, done ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( text ).then( done, function () { toast( 'Couldn’t copy. Select the name and copy it by hand.' ); } );
			return;
		}

		var area = document.createElement( 'textarea' );
		area.value = text;
		area.setAttribute( 'readonly', '' );
		area.style.position = 'fixed';
		area.style.opacity = '0';
		document.body.appendChild( area );
		area.select();

		try {
			document.execCommand( 'copy' );
			done();
		} catch ( e ) {
			toast( 'Couldn’t copy. Select the name and copy it by hand.' );
		}

		area.remove();
	}

	list.addEventListener( 'click', function ( event ) {
		var copy = event.target.closest( '.sb-site-kit-clamp-row__copy' );

		if ( ! copy ) {
			return;
		}

		var name = clean( copy.closest( '.sb-site-kit-clamp-row' ).querySelector( 'input[type="text"]' ).value );

		if ( name === '' ) {
			toast( 'Give it a name first.' );
			return;
		}

		copyText( 'var(--' + name + ')', function () {
			if ( window.SBTweaksUI && window.SBTweaksUI.toast ) {
				window.SBTweaksUI.toast( 'Copied var(--' + name + ')', 'ok' );
			}
		} );
	} );

	list.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.sb-site-kit-clamp-row__remove' );

		if ( ! button ) {
			return;
		}

		var row  = button.closest( '.sb-site-kit-clamp-row' );
		var name = clean( row.querySelector( 'input[type="text"]' ).value );
		var gone = function () {
			row.remove();
			showEmpty();
			changed();
		};

		// A new row goes straight away; one already in Bricks asks first.
		if ( ! row.hasAttribute( 'data-saved' ) || ! window.SBTweaksConfirm ) {
			gone();
			return;
		}

		window.SBTweaksConfirm.open( {
			title: 'Remove --' + name + '?',
			message: 'It\'s removed when you save. Anything using it loses its size.',
			tone: 'danger',
			cancel: 'Cancel',
			action: 'Remove variable'
		}, gone );
	} );

	list.addEventListener( 'change', function ( event ) {
		var input = event.target;

		if ( input.matches && input.matches( 'input[type="text"]' ) && input.value !== clean( input.value ) ) {
			input.value = clean( input.value );
		}
	} );

	form.addEventListener( 'submit', function ( event ) {
		var seen    = {};
		var problem = '';

		list.querySelectorAll( 'input.is-wrong' ).forEach( function ( input ) {
			input.classList.remove( 'is-wrong' );
		} );

		Array.prototype.forEach.call( list.querySelectorAll( '.sb-site-kit-clamp-row' ), function ( row ) {
			var inputs = row.querySelectorAll( 'input:not([type="hidden"])' );
			var name   = clean( inputs[0].value );
			var min    = inputs[1].value.trim();
			var max    = inputs[2].value.trim();
			var wrong  = function ( input, message ) {
				input.classList.add( 'is-wrong' );
				problem = problem || message;
			};

			inputs[0].value = name;

			if ( name === '' && min === '' && max === '' ) {
				return;
			}

			if ( name === '' ) {
				wrong( inputs[0], 'Give every variable a name.' );
			} else if ( seen[ name ] ) {
				wrong( inputs[0], '--' + name + ' is in the list twice.' );
			} else if ( taken.indexOf( name ) !== -1 ) {
				wrong( inputs[0], 'Bricks already has a variable called --' + name + '. Pick another name.' );
			}

			seen[ name ] = true;

			if ( min === '' ) {
				wrong( inputs[1], 'Fill in both sizes for every variable.' );
			}

			if ( max === '' ) {
				wrong( inputs[2], 'Fill in both sizes for every variable.' );
			}
		} );

		var small = Number( form.elements.sb_clamp_min_screen.value );
		var large = Number( form.elements.sb_clamp_max_screen.value );

		if ( ! ( large > small ) ) {
			form.elements.sb_clamp_max_screen.classList.add( 'is-wrong' );
			problem = problem || 'The largest screen has to be wider than the smallest.';
		} else {
			form.elements.sb_clamp_max_screen.classList.remove( 'is-wrong' );
		}

		if ( problem ) {
			event.preventDefault();
			event.stopImmediatePropagation();
			toast( problem );
		}
	}, true );

	showEmpty();
}() );
