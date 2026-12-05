/**
 * Auto calc() in the builder's CSS editors (SB_Bricks_Calc_Wrap). A finished
 * declaration whose value is maths, such as width: var(--space-m) * 1.1;
 * becomes width: calc(var(--space-m) * 1.1); when you type ; (stepping over
 * one AT or Bricks already added), when you leave the line (Enter, arrows, a
 * click) or when you leave the editor. Ctrl/Cmd+Z takes the wrap off.
 */
( function () {
	'use strict';

	/* Properties where / or spaces are their own syntax, never maths. */
	var SKIP = /^(font|grid|grid-area|grid-row|grid-column|grid-template.*|aspect-ratio|border(-[a-z]+)*-radius|border-radius|background.*|mask.*|border-image.*|src|content|inset|transition.*|animation.*)$/i;
	var FUNCS = /^(calc|clamp|min|max)\(/i;

	/**
	 * Splits a value into operands at its top level: * and / anywhere,
	 * + and - only with a space either side. Returns null when it isn't a
	 * single expression (a shorthand like "0 var(--x) * 2", or no operator).
	 */
	function operands( value ) {
		var parts = [];
		var ops = 0;
		var depth = 0;
		var buf = '';

		for ( var i = 0; i < value.length; i++ ) {
			var ch = value[ i ];

			if ( ch === '(' ) {
				depth++;
			} else if ( ch === ')' ) {
				depth--;
			}

			var spaced = value[ i - 1 ] === ' ' && value[ i + 1 ] === ' ';

			if ( depth === 0 && ( ch === '*' || ch === '/' || ( ( ch === '+' || ch === '-' ) && spaced ) ) ) {
				parts.push( buf.trim() );
				buf = '';
				ops++;
				continue;
			}

			buf += ch;
		}

		parts.push( buf.trim() );

		if ( depth !== 0 || ops === 0 ) {
			return null;
		}

		// Every operand one term: a number, a length, var(), or a function.
		for ( var p = 0; p < parts.length; p++ ) {
			if ( ! /^(-?[\d.]+[a-z%]*|-?[a-z-]*\([^]*\))$/i.test( parts[ p ] ) || /^[^(]*\s/.test( parts[ p ] ) ) {
				return null;
			}
		}

		return parts;
	}

	/** The wrapped value, or '' to leave it alone. */
	function wrapped( prop, value ) {
		var important = '';
		var m = value.match( /^(.*?)\s*(!important)$/i );

		if ( m ) {
			value = m[1];
			important = ' ' + m[2];
		}

		value = value.trim();

		if ( value === '' || SKIP.test( prop ) || FUNCS.test( value ) && operands( value ) === null ) {
			return '';
		}

		return operands( value ) ? 'calc(' + value + ')' + important : '';
	}

	function isCss( cm ) {
		var mode = cm.getOption( 'mode' );
		var name = typeof mode === 'string' ? mode : ( mode && mode.name ) || '';

		return /css|scss|sass|less/i.test( name );
	}

	/**
	 * Wraps every finished declaration on a line (one ending in ;) whose
	 * value is maths. Right to left, so earlier positions stay put.
	 */
	function wrapLine( cm, n ) {
		if ( n < 0 || n >= cm.lineCount() || ! isCss( cm ) ) {
			return;
		}

		var text = cm.getLine( n );
		var re = /(^|[{;])(\s*)(--[\w-]+|[a-z-]+)(\s*:\s*)([^;{}]+);/gi;
		var edits = [];
		var m;

		while ( ( m = re.exec( text ) ) !== null ) {
			var out = wrapped( m[3], m[5] );

			if ( out ) {
				var start = m.index + m[1].length + m[2].length + m[3].length + m[4].length;
				edits.push( [ start, start + m[5].length, out ] );
			}

			re.lastIndex = m.index + m[0].length - 1;
		}

		if ( ! edits.length ) {
			return;
		}

		// Its own operation, so its own undo step.

		cm.sbCalcBusy = true;
		cm.operation( function () {
			for ( var i = edits.length - 1; i >= 0; i-- ) {
				cm.replaceRange( edits[ i ][2], { line: n, ch: edits[ i ][0] }, { line: n, ch: edits[ i ][1] }, 'sbcalc' );
			}
		} );
		cm.sbCalcBusy = false;
	}

	/* Typing ; : over an auto-added ; it steps over it, then the line is wrapped. */
	function onInput( cm, change ) {
		if ( ! change || change.text.join( '' ) !== ';' || ! isCss( cm ) ) {
			return;
		}

		var cur = cm.getCursor();

		if ( cm.getLine( cur.line ).charAt( cur.ch ) === ';' ) {
			cm.replaceRange( '', cur, { line: cur.line, ch: cur.ch + 1 }, '+input' );
		}

		later( cm, cur.line );
	}

	/* After the typing that set it off, as a separate step to undo. */
	function later( cm, n ) {
		setTimeout( function () {
			wrapLine( cm, n );
		}, 0 );
	}

	/*
	 * Enter just before a trailing ; (AT and Bricks add one when you pick a
	 * property) starts the new line after it, instead of carrying the ; down:
	 * the Enter is dropped, and the cursor goes to the end of the line and
	 * presses it again there.
	 */
	function onBeforeChange( cm, change ) {
		if ( change.origin !== '+input' || change.text.length !== 2 || change.text[0] !== '' || ! isCss( cm ) ) {
			return;
		}

		var line = cm.getLine( change.from.line );

		if ( change.from.line === change.to.line && change.from.ch === change.to.ch && /^;\s*$/.test( line.slice( change.from.ch ) ) ) {
			var n = change.from.line;

			change.cancel();
			setTimeout( function () {
				cm.setCursor( { line: n, ch: cm.getLine( n ).length } );
				cm.execCommand( 'newlineAndIndent' );
			}, 0 );
		}
	}

	/* Leaving a line, by Enter, arrows or a click, wraps the line left behind. */
	function onCursor( cm ) {
		if ( cm.sbCalcBusy ) {
			return;
		}

		var now = cm.getCursor().line;

		if ( cm.sbCalcLine !== undefined && cm.sbCalcLine !== now ) {
			later( cm, cm.sbCalcLine );
		}

		cm.sbCalcLine = cm.getCursor().line;
	}

	/* Leaving the editor wraps the line the cursor was on. */
	function onBlur( cm ) {
		later( cm, cm.getCursor().line );
	}

	function attach( el ) {
		var cm = el.CodeMirror;

		if ( ! cm || el.sbCalcWrap ) {
			return;
		}

		el.sbCalcWrap = true;
		cm.sbCalcLine = cm.getCursor().line;
		cm.on( 'inputRead', onInput );
		cm.on( 'beforeChange', onBeforeChange );
		cm.on( 'cursorActivity', onCursor );
		cm.on( 'blur', onBlur );
	}

	function scan() {
		document.querySelectorAll( '.CodeMirror' ).forEach( attach );
	}

	new MutationObserver( scan ).observe( document.documentElement, { childList: true, subtree: true } );
	scan();

	// For testing outside the builder.
	window.sbCalcWrapTest = wrapped;
}() );
