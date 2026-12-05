<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CSS variables in WPCodeBox's autocomplete (Sam, 5 December 2026).
 *
 * On WPCodeBox's page (admin_print_footer_scripts, after WPCodeBox's
 * scripts) this hands the editor a list of variables: on a Bricks site every
 * Bricks global variable (bricks/list-global-variables, the Clamp
 * Calculator's among them) and every palette colour
 * (bricks/list-color-palettes: --primary from raw var(--primary), else
 * --bricks-color-<id>); without Bricks the Clamp Calculator's variables,
 * while that feature is on. With Core Framework active, its variables too
 * (Sam, 5 December 2026: older sites still take text sizes and spacing from
 * it), read from the stylesheet it generates; a name Bricks has wins.
 *
 * Two ways in, the second taking over from the first:
 *
 * 1. WPCodeBox's Automatic.css list (the first version, kept as the
 *    fallback). With ACSS active WPCodeBox loads dist/ACSS_Variables.js,
 *    which sets window.WPCB_ACSS_INSTALLED = true and window.WPCB_ACSS_VARS
 *    ([{ action: '--name', description }]); its editor offers each anywhere
 *    in CSS or SCSS, inserting var(--name), labelled "ACSS (description)".
 *    The list is read when you type, so it can be changed later.
 *
 * 2. Our own suggestions. WPCodeBox loads Monaco through @monaco-editor's
 *    loader, which leaves it on window.monaco. Once it is there, this
 *    registers a completion provider for css, scss and less, and puts the
 *    ACSS list back as it was (empty, or ACSS's own), so nothing shows twice.
 *    It offers the variables after "--", inside var(, or while typing a
 *    value after "property:" (Sam, 5 December 2026: "text" finds --text-m).
 *    Inside var( it inserts just the name, otherwise var(--name). Each shows
 *    its palette or category, and its value; palette colours get a swatch.
 */
class SB_Site_Kit_WPCodeBox_Variables {

	const SCREENS = [ 'toplevel_page_wpcodebox2', 'tools_page_wpcodebox2' ];

	public static function boot() {
		add_action( 'admin_print_footer_scripts', [ __CLASS__, 'script' ] );
	}

	private static function n( $value ) {
		return rtrim( rtrim( sprintf( '%.4F', (float) $value ), '0' ), '.' );
	}

	/** Every page of a Bricks list ability, or null when it isn't there. */
	private static function all( $name ) {
		$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( $name ) : null;

		if ( ! $ability ) {
			return null;
		}

		$items = [];
		$extra = [];

		for ( $page = 1; $page <= 50; $page++ ) {
			$result = $ability->execute(
				[
					'page'    => $page,
					'perPage' => 200,
				]
			);

			if ( ! is_array( $result ) || ! isset( $result['items'] ) ) {
				break;
			}

			$items = array_merge( $items, (array) $result['items'] );
			$extra = array_merge( $extra, (array) ( $result['categories'] ?? [] ) );

			if ( empty( $result['hasMore'] ) ) {
				break;
			}
		}

		return [ $items, $extra ];
	}

	/** Bricks' palette colours and global variables, or null without Bricks. */
	private static function bricks() {
		if ( ! defined( 'BRICKS_VERSION' ) && get_template() !== 'bricks' ) {
			return null;
		}

		$list     = [];
		$palettes = self::all( 'bricks/list-color-palettes' );
		$vars     = self::all( 'bricks/list-global-variables' );

		if ( $palettes === null && $vars === null ) {
			return null;
		}

		foreach ( $palettes ? $palettes[0] : [] as $palette ) {
			if ( ( $palette['status'] ?? '' ) === 'disabled' ) {
				continue;
			}

			foreach ( (array) ( $palette['colors'] ?? [] ) as $colour ) {
				$raw  = (string) ( $colour['raw'] ?? '' );
				$name = preg_match( '/^var\(\s*(--[\w-]+)\s*\)$/', $raw, $m ) ? $m[1] : ( ! empty( $colour['id'] ) ? '--bricks-color-' . $colour['id'] : '' );
				$val  = (string) ( $colour['rawValue']['light'] ?? $colour['light'] ?? $colour['hex'] ?? $colour['rgb'] ?? $colour['hsl'] ?? '' );

				$list[] = [ $name, (string) ( $palette['name'] ?? 'Colours' ), $val, true ];
			}
		}

		$cats = [];

		foreach ( $vars ? $vars[1] : [] as $cat ) {
			$cats[ (string) ( $cat['id'] ?? '' ) ] = (string) ( $cat['name'] ?? '' );
		}

		foreach ( $vars ? $vars[0] : [] as $row ) {
			$cat    = $cats[ (string) ( $row['category'] ?? '' ) ] ?? '';
			$list[] = [ (string) ( $row['name'] ?? '' ), $cat !== '' ? $cat : 'Bricks', trim( (string) ( $row['value'] ?? '' ) ), false ];
		}

		return $list;
	}

	/** The Clamp Calculator's variables, while it is on. */
	private static function clamp() {
		if ( ! SB_Site_Kit::is_enabled( 'clamp-calculator' ) ) {
			return [];
		}

		$list = [];

		foreach ( (array) SB_Site_Kit::setting( 'clamp-calculator', 'vars' ) as $row ) {
			if ( ! empty( $row['name'] ) ) {
				$list[] = [ (string) $row['name'], 'SocialBUMP', self::n( $row['min'] ?? 0 ) . 'px to ' . self::n( $row['max'] ?? 0 ) . 'px', false ];
			}
		}

		return $list;
	}

	/**
	 * Core Framework's variables, from the stylesheet it writes
	 * (uploads/core-framework/css/core_framework.css), while it is active:
	 * every --name: value, the first one found for each name.
	 */
	private static function core_framework() {
		if ( ! in_array( 'core-framework/core-framework.php', (array) get_option( 'active_plugins', [] ), true ) ) {
			return [];
		}

		$upload = wp_upload_dir( null, false );
		$file   = trailingslashit( $upload['basedir'] ) . 'core-framework/css/core_framework.css';

		if ( ! empty( $upload['error'] ) || ! is_file( $file ) || filesize( $file ) > 3000000 ) {
			return [];
		}

		$css = (string) file_get_contents( $file );
		$css = preg_replace( '#/\*.*?\*/#s', '', $css );

		if ( ! preg_match_all( '/(--[\w-]+)\s*:\s*([^;{}]+)/', $css, $m, PREG_SET_ORDER ) ) {
			return [];
		}

		$list = [];
		$seen = [];

		foreach ( $m as $hit ) {
			if ( isset( $seen[ $hit[1] ] ) ) {
				continue;
			}

			$seen[ $hit[1] ] = true;
			$value           = trim( $hit[2] );
			$list[]          = [ $hit[1], 'Core Framework', $value, (bool) preg_match( '/^(#[0-9a-f]{3,8}|(rgb|hsl)a?\()/i', $value ) ];
		}

		return $list;
	}

	/** n: --name, d: palette or category, v: value, c: 1 for a colour. */
	public static function variables() {
		$rows = self::bricks();
		$rows = array_merge( $rows === null ? self::clamp() : $rows, self::core_framework() );
		$list = [];
		$seen = [];

		foreach ( $rows as $row ) {
			$name = ltrim( trim( $row[0] ), '-' );

			if ( $name === '' || isset( $seen[ $name ] ) ) {
				continue;
			}

			$seen[ $name ] = true;
			$list[]        = [
				'n' => '--' . $name,
				'd' => $row[1],
				'v' => $row[2],
				'c' => $row[3] ? 1 : 0,
			];
		}

		return $list;
	}

	public static function script() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || ! in_array( $screen->id, self::SCREENS, true ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$list = self::variables();

		if ( ! $list ) {
			return;
		}

		$json = wp_json_encode( $list, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );

		echo '<script>' . "\n";
		echo '(function () {' . "\n";
		echo '	var vars = ' . $json . ';' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON, tags hex-encoded.
		?>
	var own = Array.isArray( window.WPCB_ACSS_VARS ) ? window.WPCB_ACSS_VARS : [];
	var have = {};

	own.forEach( function ( v ) { have[ v.action ] = 1; } );

	/* 1. Fallback: WPCodeBox's ACSS list. */
	window.WPCB_ACSS_VARS = own.concat( vars.filter( function ( v ) { return ! have[ v.n ]; } ).map( function ( v ) {
		return { action: v.n, description: v.d + ( v.v && v.v.length <= 32 ? ', ' + v.v : '' ) };
	} ) );
	window.WPCB_ACSS_INSTALLED = true;

	/* 2. Our own suggestions once Monaco is on window; the ACSS list goes back as it was. */
	var tries = 0;
	var wait = setInterval( function () {
		var m = window.monaco;

		if ( ! ( m && m.languages && m.languages.registerCompletionItemProvider ) ) {
			if ( ++tries > 400 ) {
				clearInterval( wait );
			}
			return;
		}

		clearInterval( wait );
		window.WPCB_ACSS_VARS = own;

		var K = m.languages.CompletionItemKind;

		[ 'css', 'scss', 'less' ].forEach( function ( lang ) {
			m.languages.registerCompletionItemProvider( lang, {
				triggerCharacters: [ '-', '(' ],
				provideCompletionItems: function ( model, pos ) {
					var before = model.getLineContent( pos.lineNumber ).slice( 0, pos.column - 1 );
					var token = before.match( /(--[\w-]*)$/ );
					var inVar = /var\(\s*[\w-]*$/.test( before );
					var word = before.match( /([\w-]*)$/ )[1];
					var inValue = ! token && ! inVar && word !== '' && /^\s*[\w-]+\s*:[^;{}]*$/.test( before );

					if ( ! token && ! inVar && ! inValue ) {
						return { suggestions: [] };
					}

					var start = token ? pos.column - token[1].length : pos.column - word.length;
					var range = { startLineNumber: pos.lineNumber, endLineNumber: pos.lineNumber, startColumn: start, endColumn: pos.column };

					return {
						suggestions: vars.map( function ( v ) {
							return {
								label: { label: v.n, description: v.d },
								kind: v.c ? K.Color : K.Variable,
								detail: v.v,
								documentation: v.c ? v.v : undefined,
								insertText: inVar ? v.n : 'var(' + v.n + ')',
								filterText: inValue ? v.n.slice( 2 ) : v.n,
								sortText: '0' + v.n,
								range: range
							};
						} )
					};
				}
			} );
		} );
	}, 150 );
}() );
</script>
		<?php
	}
}
