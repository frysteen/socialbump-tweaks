<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clamp Calculator (Sam, 5 December 2026), set up like Core Framework's fluid
 * variables: a table of variables, each a name and two sizes in px (at the
 * smallest screen and at the largest), and three settings for every one of
 * them (root font size, smallest and largest screen). You never see the
 * clamp() itself: Save writes every row into Bricks as a global variable in a
 * category called SocialBUMP, such as
 *
 *   --auto-map-height: clamp(25rem, calc(25rem + (40 - 25) * ((100vw - 38rem) / (136.6 - 38))), 40rem)
 *
 * so changing 250 to 300, or a screen width, and saving updates Bricks.
 *
 * Only its own variables are ever touched: the ids it made, kept in its
 * settings (SB_Site_Kit::SETTINGS_OPTION, key clamp-calculator), and only
 * while Bricks still has them in the SocialBUMP category. A name already used
 * by any other Bricks variable is refused. Every Bricks write goes through
 * Bricks' own abilities (bricks/list-global-variables, set-global-variables,
 * set-global-variable-categories and delete-global-variable), never Bricks'
 * options directly.
 */
class SB_Site_Kit_Clamp {

	const FEATURE  = 'clamp-calculator';
	const ACTION   = 'sb_site_kit_save_clamp';
	const CATEGORY = 'SocialBUMP';

	/** Used when the site says nothing: Sam's standard build widths. */
	const MIN_SCREEN = 380;

	const MAX_SCREEN = 1366;

	public static function register() {
		add_action( 'admin_post_' . self::ACTION, [ __CLASS__, 'save' ] );
	}

	/**
	 * While the feature is on. With Bricks, Bricks prints the variables. Without
	 * it (Sam, 5 December 2026), Site Kit prints them itself as :root
	 * variables, on the front end and inside the block editor.
	 */
	public static function boot() {
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'print_variables' ] );
		add_action( 'enqueue_block_assets', [ __CLASS__, 'print_variables' ] );
	}

	/** The :root rule for every saved variable, or '' when there are none. */
	public static function css() {
		$settings = self::settings();
		$lines    = [];

		foreach ( self::saved_rows() as $row ) {
			$lines[] = '--' . self::clean_name( $row['name'] ) . ':' . self::clamp( $row['min'], $row['max'], $settings['min_screen'], $settings['max_screen'], $settings['root'] ) . ';';
		}

		return $lines && $settings['root'] > 0 && $settings['max_screen'] > $settings['min_screen'] ? ':root{' . implode( '', $lines ) . '}' : '';
	}

	public static function print_variables() {
		if ( self::has_bricks() || wp_style_is( 'sb-site-kit-clamp-vars', 'registered' ) ) {
			return;
		}

		$css = self::css();

		if ( $css === '' ) {
			return;
		}

		wp_register_style( 'sb-site-kit-clamp-vars', false, [], SB_TWEAKS_VERSION );
		wp_enqueue_style( 'sb-site-kit-clamp-vars' );
		wp_add_inline_style( 'sb-site-kit-clamp-vars', $css );
	}

	/* ------------------------------------------------------------------ *
	 * Settings
	 * ------------------------------------------------------------------ */

	private static function stored() {
		$settings = (array) get_option( SB_Site_Kit::SETTINGS_OPTION, [] );

		return isset( $settings[ self::FEATURE ] ) && is_array( $settings[ self::FEATURE ] ) ? $settings[ self::FEATURE ] : [];
	}

	private static function store( array $data ) {
		$settings                  = (array) get_option( SB_Site_Kit::SETTINGS_OPTION, [] );
		$settings[ self::FEATURE ] = $data;
		update_option( SB_Site_Kit::SETTINGS_OPTION, $settings );
	}

	/** The rows saved last time: id, name, min, max. */
	private static function saved_rows() {
		$rows = [];

		foreach ( (array) ( self::stored()['vars'] ?? [] ) as $row ) {
			if ( ! empty( $row['id'] ) && ! empty( $row['name'] ) ) {
				$rows[] = [
					'id'   => (string) $row['id'],
					'name' => (string) $row['name'],
					'min'  => (float) ( $row['min'] ?? 0 ),
					'max'  => (float) ( $row['max'] ?? 0 ),
				];
			}
		}

		return $rows;
	}

	/* ------------------------------------------------------------------ *
	 * Bricks
	 * ------------------------------------------------------------------ */

	public static function has_bricks() {
		return defined( 'BRICKS_VERSION' ) || get_template() === 'bricks';
	}

	private static function ability( $name ) {
		return function_exists( 'wp_get_ability' ) ? wp_get_ability( $name ) : null;
	}

	/**
	 * Every variable and category, with the ownership a write needs, from one
	 * run through the pages of bricks/list-global-variables. A WP_Error when
	 * the abilities are missing or Bricks says no (they can be switched off in
	 * Bricks' settings).
	 */
	public static function bricks_variables() {
		$list = self::ability( 'bricks/list-global-variables' );

		if ( ! $list || ! self::ability( 'bricks/set-global-variables' ) ) {
			return new WP_Error( 'sb_clamp_no_abilities', __( 'Bricks\' variable abilities aren\'t available on this site, so nothing can be saved.', 'sb-tweaks' ) );
		}

		$items = [];
		$last  = null;

		for ( $page = 1; $page <= 50; $page++ ) {
			$result = $list->execute(
				[
					'page'    => $page,
					'perPage' => 200,
				]
			);

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			if ( ! is_array( $result ) || ! isset( $result['items'] ) ) {
				return new WP_Error( 'sb_clamp_bad_list', __( 'Bricks didn\'t list its variables.', 'sb-tweaks' ) );
			}

			$items = array_merge( $items, (array) $result['items'] );
			$last  = $result;

			if ( empty( $result['hasMore'] ) ) {
				break;
			}
		}

		return [
			'items'      => $items,
			'categories' => (array) ( $last['categories'] ?? [] ),
			'vo'         => $last['variableOwnership'] ?? null,
			'co'         => $last['categoryOwnership'] ?? null,
		];
	}

	/** The SocialBUMP category's id: the one saved, else one by that name, else ''. */
	private static function category_id( array $variables ) {
		$saved = (string) ( self::stored()['category'] ?? '' );

		foreach ( $variables['categories'] as $cat ) {
			if ( $saved !== '' && (string) ( $cat['id'] ?? '' ) === $saved ) {
				return $saved;
			}
		}

		foreach ( $variables['categories'] as $cat ) {
			if ( strtolower( trim( (string) ( $cat['name'] ?? '' ) ) ) === strtolower( self::CATEGORY ) ) {
				return (string) $cat['id'];
			}
		}

		return '';
	}

	private static function find( array $items, $id ) {
		foreach ( $items as $row ) {
			if ( (string) ( $row['id'] ?? '' ) === (string) $id ) {
				return $row;
			}
		}

		return null;
	}

	/** A Bricks variable's value by name ('min-screen-width'), or ''. */
	private static function variable_value( array $items, $name ) {
		foreach ( $items as $row ) {
			if ( isset( $row['name'] ) && $row['name'] === $name ) {
				return (string) ( $row['value'] ?? '' );
			}
		}

		return '';
	}

	/** A length as px: 380px, 38rem or a bare 380. 0 when it can't be read. */
	private static function to_px( $value, $root ) {
		$value = strtolower( trim( (string) $value ) );

		if ( preg_match( '/^(\d+(?:\.\d+)?)\s*(px|rem)?$/', $value, $m ) ) {
			$n = (float) $m[1];

			return ( isset( $m[2] ) && $m[2] === 'rem' ) ? $n * $root : $n;
		}

		return 0;
	}

	/**
	 * The settings before any are saved: root 10 with Bricks (it sets html to
	 * 62.5%), else 16; the screens from the Bricks variables min-screen-width
	 * and max-screen-width, else Bricks' Style Manager, else 380 and 1366.
	 * 'from' says which: variables, style or standard.
	 */
	public static function defaults( $variables = null ) {
		$root = self::has_bricks() ? 10 : 16;
		$min  = 0;
		$max  = 0;
		$from = '';

		if ( is_array( $variables ) ) {
			$min = self::to_px( self::variable_value( $variables['items'], 'min-screen-width' ), $root );
			$max = self::to_px( self::variable_value( $variables['items'], 'max-screen-width' ), $root );

			if ( $min > 0 && $max > $min ) {
				$from = 'variables';
			}
		}

		if ( $from === '' ) {
			$ability = self::ability( 'bricks/get-style-manager' );
			$style   = $ability ? $ability->execute( [] ) : null;

			if ( is_array( $style ) && isset( $style['styleManager'] ) ) {
				$min = self::to_px( $style['styleManager']['minScreenWidth'] ?? '', $root );
				$max = self::to_px( $style['styleManager']['maxScreenWidth'] ?? '', $root );

				if ( $min > 0 && $max > $min ) {
					$from = 'style';
				}
			}
		}

		if ( $from === '' ) {
			$min  = self::MIN_SCREEN;
			$max  = self::MAX_SCREEN;
			$from = 'standard';
		}

		return [
			'root'       => $root,
			'min_screen' => round( $min, 2 ),
			'max_screen' => round( $max, 2 ),
			'from'       => $from,
		];
	}

	/** The settings in use: saved ones, else the defaults. */
	private static function settings( $variables = null ) {
		$stored = self::stored();

		if ( isset( $stored['root'], $stored['min_screen'], $stored['max_screen'] ) ) {
			return [
				'root'       => (float) $stored['root'],
				'min_screen' => (float) $stored['min_screen'],
				'max_screen' => (float) $stored['max_screen'],
				'from'       => '',
			];
		}

		return self::defaults( $variables );
	}

	/* ------------------------------------------------------------------ *
	 * The clamp()
	 * ------------------------------------------------------------------ */

	/** Up to four decimals, no trailing zeros: 38, 136.6, 0.0625. */
	private static function n( $value ) {
		$out = rtrim( rtrim( sprintf( '%.4F', round( (float) $value, 4 ) ), '0' ), '.' );

		return $out === '-0' ? '0' : $out;
	}

	/**
	 * clamp(MIN, calc(MIN + (MAX - MIN) * ((100vw - SMALL) / (LARGE - SMALL))), MAX)
	 * with every length in rem. A size that shrinks as the screen grows keeps
	 * the same sum, with the bounds swapped round.
	 */
	public static function clamp( $min, $max, $small, $large, $root ) {
		$a = $min / $root;
		$b = $max / $root;
		$s = $small / $root;
		$l = $large / $root;

		return 'clamp(' . self::n( min( $a, $b ) ) . 'rem, calc(' . self::n( $a ) . 'rem + (' . self::n( $b ) . ' - ' . self::n( $a ) . ') * ((100vw - ' . self::n( $s ) . 'rem) / (' . self::n( $l ) . ' - ' . self::n( $s ) . '))), ' . self::n( max( $a, $b ) ) . 'rem)';
	}

	/* ------------------------------------------------------------------ *
	 * Saving
	 * ------------------------------------------------------------------ */

	/** A new id in Bricks' style: six lowercase letters, not taken. */
	private static function new_id( array $taken ) {
		do {
			$id = '';

			for ( $i = 0; $i < 6; $i++ ) {
				$id .= chr( wp_rand( 97, 122 ) );
			}
		} while ( isset( $taken[ $id ] ) );

		return $id;
	}

	/** A variable name as Bricks keeps it: no leading --, lowercase letters, numbers, - and _. */
	public static function clean_name( $name ) {
		$name = strtolower( trim( (string) $name ) );
		$name = preg_replace( '/^-+/', '', $name );
		$name = preg_replace( '/\s+/', '-', $name );

		return substr( preg_replace( '/[^a-z0-9_-]/', '', $name ), 0, 80 );
	}

	private static function number( $value ) {
		$value = trim( (string) $value );

		return ( $value !== '' && is_numeric( $value ) ) ? (float) $value : null;
	}

	/** Back to the page with a message, keeping what was typed when it failed. */
	private static function back( $message, $posted = null ) {
		set_transient(
			'sb_site_kit_clamp_' . get_current_user_id(),
			[
				'message' => $message,
				'posted'  => $posted,
			],
			120
		);

		wp_safe_redirect( admin_url( 'admin.php?page=' . SB_Site_Kit::page_slug( 'tools' ) ) );
		exit;
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'sb-tweaks' ) );
		}

		check_admin_referer( self::ACTION );

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- each value is cleaned below.
		$root  = self::number( wp_unslash( $_POST['sb_clamp_root'] ?? '' ) );
		$small = self::number( wp_unslash( $_POST['sb_clamp_min_screen'] ?? '' ) );
		$large = self::number( wp_unslash( $_POST['sb_clamp_max_screen'] ?? '' ) );
		$ids   = isset( $_POST['sb_clamp_id'] ) ? (array) wp_unslash( $_POST['sb_clamp_id'] ) : [];
		$names = isset( $_POST['sb_clamp_name'] ) ? (array) wp_unslash( $_POST['sb_clamp_name'] ) : [];
		$mins  = isset( $_POST['sb_clamp_min'] ) ? (array) wp_unslash( $_POST['sb_clamp_min'] ) : [];
		$maxes = isset( $_POST['sb_clamp_max'] ) ? (array) wp_unslash( $_POST['sb_clamp_max'] ) : [];
		// phpcs:enable

		$posted = [
			'root'       => (string) ( $root ?? '' ),
			'min_screen' => (string) ( $small ?? '' ),
			'max_screen' => (string) ( $large ?? '' ),
			'rows'       => [],
		];

		foreach ( $names as $key => $name ) {
			$posted['rows'][] = [
				'id'   => sanitize_key( (string) ( $ids[ $key ] ?? '' ) ),
				'name' => self::clean_name( $name ),
				'min'  => (string) ( self::number( $mins[ $key ] ?? '' ) ?? '' ),
				'max'  => (string) ( self::number( $maxes[ $key ] ?? '' ) ?? '' ),
			];
		}

		if ( ! $root || $root <= 0 || null === $small || null === $large || $small < 0 || $large <= $small ) {
			self::back( [ 'error', __( 'Not saved: the largest screen has to be wider than the smallest, and the root font size above 0.', 'sb-tweaks' ) ], $posted );
		}

		// The rows: blank ones dropped, every other one needs a name and both sizes.
		$saved_ids = wp_list_pluck( self::saved_rows(), 'id' );
		$rows      = [];
		$seen      = [];

		foreach ( $posted['rows'] as $row ) {
			if ( $row['name'] === '' && $row['min'] === '' && $row['max'] === '' ) {
				continue;
			}

			if ( $row['name'] === '' || $row['min'] === '' || $row['max'] === '' || (float) $row['min'] < 0 || (float) $row['max'] < 0 ) {
				self::back( [ 'error', __( 'Not saved: every variable needs a name and both sizes.', 'sb-tweaks' ) ], $posted );
			}

			if ( isset( $seen[ $row['name'] ] ) ) {
				/* translators: %s: variable name */
				self::back( [ 'error', sprintf( __( 'Not saved: --%s is in the list twice.', 'sb-tweaks' ), $row['name'] ) ], $posted );
			}

			$seen[ $row['name'] ] = true;

			// Only an id this page made can be updated; anything else is a new variable.
			if ( ! in_array( $row['id'], $saved_ids, true ) ) {
				$row['id'] = '';
			}

			$rows[] = $row;
		}

		// Without Bricks the rows are only kept here, and print_variables() puts them on the site.
		if ( ! self::has_bricks() ) {
			$taken = array_flip( $saved_ids );

			foreach ( $rows as $i => $row ) {
				if ( $row['id'] === '' ) {
					$row['id']           = self::new_id( $taken );
					$taken[ $row['id'] ] = true;
					$rows[ $i ]          = $row;
				}
			}

			self::store(
				[
					'root'       => $root,
					'min_screen' => $small,
					'max_screen' => $large,
					'category'   => '',
					'vars'       => array_map(
						function ( $row ) {
							return [
								'id'   => $row['id'],
								'name' => $row['name'],
								'min'  => (float) $row['min'],
								'max'  => (float) $row['max'],
							];
						},
						$rows
					),
				]
			);

			wp_safe_redirect( admin_url( 'admin.php?page=' . SB_Site_Kit::page_slug( 'tools' ) . '&updated=true' ) );
			exit;
		}

		$variables = self::bricks_variables();

		if ( is_wp_error( $variables ) ) {
			self::back( [ 'error', $variables->get_error_message() ], $posted );
		}

		$category = self::category_id( $variables );

		// Checks against Bricks before anything is written.
		foreach ( $rows as $row ) {
			if ( $row['id'] !== '' ) {
				$there = self::find( $variables['items'], $row['id'] );

				if ( $there && (string) ( $there['category'] ?? '' ) !== $category ) {
					/* translators: %s: variable name */
					self::back( [ 'error', sprintf( __( 'Not saved: --%s has been moved out of the SocialBUMP category in Bricks, so this page leaves it alone. Move it back, or remove it here.', 'sb-tweaks' ), $row['name'] ) ], $posted );
				}
			}

			foreach ( $variables['items'] as $item ) {
				if ( (string) ( $item['name'] ?? '' ) === $row['name'] && (string) ( $item['id'] ?? '' ) !== $row['id'] ) {
					/* translators: %s: variable name */
					self::back( [ 'error', sprintf( __( 'Not saved: Bricks already has a variable called --%s. Pick another name.', 'sb-tweaks' ), $row['name'] ) ], $posted );
				}
			}
		}

		// The SocialBUMP category, made the first time it's needed.
		if ( $category === '' && $rows ) {
			$cats  = self::ability( 'bricks/set-global-variable-categories' );
			$taken = array_flip( wp_list_pluck( $variables['categories'], 'id' ) );

			if ( ! $cats ) {
				self::back( [ 'error', __( 'Not saved: Bricks can\'t add the SocialBUMP category on this site.', 'sb-tweaks' ) ], $posted );
			}

			$category   = self::new_id( $taken );
			$categories = $variables['categories'];

			foreach ( $categories as $i => $cat ) {
				unset( $categories[ $i ]['itemOwnership'], $categories[ $i ]['itemDigest'] );
			}

			$categories[] = [
				'id'   => $category,
				'name' => self::CATEGORY,
			];

			$made = $cats->execute(
				[
					'categories'                => array_values( $categories ),
					'expectedOwnership'         => $variables['co'],
					'expectedVariableOwnership' => $variables['vo'],
				]
			);

			if ( is_wp_error( $made ) ) {
				self::back( [ 'error', $made->get_error_message() ], $posted );
			}

			$variables = self::bricks_variables();

			if ( is_wp_error( $variables ) ) {
				self::back( [ 'error', $variables->get_error_message() ], $posted );
			}
		}

		// Every row into Bricks in one write: new ones get an id, the rest keep theirs.
		$taken = array_flip( wp_list_pluck( $variables['items'], 'id' ) );
		$write = [];

		foreach ( $rows as $i => $row ) {
			if ( $row['id'] === '' || ! self::find( $variables['items'], $row['id'] ) ) {
				$row['id']           = $row['id'] !== '' ? $row['id'] : self::new_id( $taken );
				$taken[ $row['id'] ] = true;
				$base                = [ 'id' => $row['id'] ];
			} else {
				$base = self::find( $variables['items'], $row['id'] );
				unset( $base['itemOwnership'], $base['itemDigest'] );
			}

			$rows[ $i ] = $row;
			$write[]    = array_merge(
				$base,
				[
					'name'     => $row['name'],
					'value'    => self::clamp( (float) $row['min'], (float) $row['max'], $small, $large, $root ),
					'category' => $category,
				]
			);
		}

		if ( $write ) {
			$result = self::ability( 'bricks/set-global-variables' )->execute(
				[
					'variables'                 => $write,
					'expectedVariableOwnership' => $variables['vo'],
					'expectedCategoryOwnership' => $variables['co'],
				]
			);

			if ( is_wp_error( $result ) ) {
				self::back( [ 'error', $result->get_error_message() ], $posted );
			}
		}

		// Rows taken out: deleted from Bricks, only while they're still ours there.
		$kept    = wp_list_pluck( $rows, 'id' );
		$delete  = self::ability( 'bricks/delete-global-variable' );
		$missed  = [];
		$removed = 0;

		foreach ( self::saved_rows() as $old ) {
			if ( in_array( $old['id'], $kept, true ) ) {
				continue;
			}

			$variables = self::bricks_variables();
			$there     = is_array( $variables ) ? self::find( $variables['items'], $old['id'] ) : null;

			if ( ! $there ) {
				continue;
			}

			if ( (string) ( $there['category'] ?? '' ) !== $category || ! $delete ) {
				$missed[] = '--' . $old['name'];
				continue;
			}

			$gone = $delete->execute(
				[
					'variableId'        => $old['id'],
					'expectedOwnership' => $there['itemOwnership'],
					'allowOrphans'      => true,
				]
			);

			if ( is_wp_error( $gone ) ) {
				$missed[] = '--' . $old['name'];
			} else {
				++$removed;
			}
		}

		self::store(
			[
				'root'       => $root,
				'min_screen' => $small,
				'max_screen' => $large,
				'category'   => $category,
				'vars'       => array_map(
					function ( $row ) {
						return [
							'id'   => $row['id'],
							'name' => $row['name'],
							'min'  => (float) $row['min'],
							'max'  => (float) $row['max'],
						];
					},
					$rows
				),
			]
		);

		if ( $missed ) {
			/* translators: %s: variable names */
			self::back( [ 'warning', sprintf( __( 'Saved, but these couldn\'t be deleted from Bricks: %s. Delete them in Bricks if you don\'t need them.', 'sb-tweaks' ), implode( ', ', $missed ) ) ] );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . SB_Site_Kit::page_slug( 'tools' ) . '&updated=true' ) );
		exit;
	}

	/* ------------------------------------------------------------------ *
	 * The page
	 * ------------------------------------------------------------------ */

	private static function setting_field( $name, $label, $value, $default ) {
		return '<div class="sb-tweaks-field"><label class="sb-tweaks-field__label" for="' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label>'
			. '<span class="sb-site-kit-clamp__px"><input type="number" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" min="0" step="any" inputmode="decimal" required value="' . esc_attr( $value ) . '" data-default="' . esc_attr( $default ) . '"' . ( (float) $value !== (float) $default ? ' class="is-custom"' : '' ) . '><span aria-hidden="true">px</span></span></div>';
	}

	/**
	 * Where the defaults come from and where to change them. The Style Manager
	 * and the variables only open inside the builder, so the link opens the
	 * builder on the home page in a new tab.
	 */
	private static function defaults_line( array $defaults ) {
		$sizes   = sprintf( '%1$spx root, %2$spx to %3$spx screens', self::n( $defaults['root'] ), self::n( $defaults['min_screen'] ), self::n( $defaults['max_screen'] ) );
		$builder = '<a href="' . esc_url( add_query_arg( 'bricks', 'run', home_url( '/' ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'open the Bricks builder', 'sb-tweaks' ) . '</a>';

		if ( $defaults['from'] === 'variables' ) {
			/* translators: 1: sizes, 2: builder link */
			return sprintf( esc_html__( 'Bricks defaults: %1$s, from the variables min-screen-width and max-screen-width. To change them, %2$s and go to Variables.', 'sb-tweaks' ), esc_html( $sizes ), $builder );
		}

		if ( $defaults['from'] === 'style' ) {
			/* translators: 1: sizes, 2: builder link */
			return sprintf( esc_html__( 'Bricks defaults: %1$s, from the Style Manager. To change them, %2$s and go to Style Manager.', 'sb-tweaks' ), esc_html( $sizes ), $builder );
		}

		/* translators: %s: sizes */
		return self::has_bricks()
			? sprintf( esc_html__( 'Defaults: %s, the SocialBUMP standard (Bricks doesn\'t set any).', 'sb-tweaks' ), esc_html( $sizes ) )
			: sprintf( esc_html__( 'Defaults: %s, the SocialBUMP standard.', 'sb-tweaks' ), esc_html( $sizes ) );
	}

	private static function row( $id = '', $name = '', $min = '', $max = '' ) {
		$min = $min === '' ? '' : self::n( $min );
		$max = $max === '' ? '' : self::n( $max );

		return '<div class="sb-site-kit-clamp-row"' . ( $id !== '' ? ' data-saved' : '' ) . '>'
			. '<input type="hidden" name="sb_clamp_id[]" value="' . esc_attr( $id ) . '">'
			. '<span class="sb-site-kit-clamp__dashes"><span aria-hidden="true">--</span><input type="text" name="sb_clamp_name[]" value="' . esc_attr( $name ) . '" spellcheck="false" autocomplete="off" placeholder="auto-map-height" aria-label="' . esc_attr__( 'Name', 'sb-tweaks' ) . '"></span>'
			. '<span class="sb-site-kit-clamp__px"><input type="number" name="sb_clamp_min[]" value="' . esc_attr( $min ) . '" min="0" step="any" inputmode="decimal" aria-label="' . esc_attr__( 'Size on the smallest screen', 'sb-tweaks' ) . '"><span aria-hidden="true">px</span></span>'
			. '<span class="sb-site-kit-clamp__px"><input type="number" name="sb_clamp_max[]" value="' . esc_attr( $max ) . '" min="0" step="any" inputmode="decimal" aria-label="' . esc_attr__( 'Size on the largest screen', 'sb-tweaks' ) . '"><span aria-hidden="true">px</span></span>'
			. '<button type="button" class="button-link sb-site-kit-clamp-row__copy" aria-label="' . esc_attr__( 'Copy var()', 'sb-tweaks' ) . '" data-sb-tip="' . esc_attr__( 'Copy var()', 'sb-tweaks' ) . '"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg></button>'
			. '<button type="button" class="button-link sb-site-kit-clamp-row__remove" aria-label="' . esc_attr__( 'Remove', 'sb-tweaks' ) . '" data-sb-tip="' . esc_attr__( 'Remove', 'sb-tweaks' ) . '">&#10005;</button>'
			. '</div>';
	}

	public static function render_page( $feature ) {
		$key  = 'sb_site_kit_clamp_' . get_current_user_id();
		$back = get_transient( $key );

		if ( $back ) {
			delete_transient( $key );
		}

		$bricks    = self::has_bricks();
		$variables = $bricks ? self::bricks_variables() : [
			'items'      => [],
			'categories' => [],
		];

		if ( is_wp_error( $variables ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $variables->get_error_message() ) . '</p></div>';

			return;
		}

		if ( ! empty( $back['message'] ) ) {
			printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $back['message'][0] ), esc_html( $back['message'][1] ) );
		}

		$defaults = self::defaults( $variables );
		$settings = self::settings( $variables );
		$rows     = self::saved_rows();

		// After a refused save: what was typed, so nothing is lost.
		if ( ! empty( $back['posted'] ) && is_array( $back['posted'] ) ) {
			$settings = array_merge( $settings, array_intersect_key( $back['posted'], array_flip( [ 'root', 'min_screen', 'max_screen' ] ) ) );
			$rows     = (array) $back['posted']['rows'];
		}

		// Every other Bricks variable's name, so the page can catch a clash before saving.
		$mine   = array_flip( wp_list_pluck( self::saved_rows(), 'id' ) );
		$others = [];

		foreach ( $variables['items'] as $item ) {
			if ( ! isset( $mine[ (string) ( $item['id'] ?? '' ) ] ) && ! empty( $item['name'] ) ) {
				$others[] = (string) $item['name'];
			}
		}

		$file = $feature['path'] . 'assets/clamp.js';
		wp_enqueue_script( 'sb-site-kit-clamp', SB_SITE_KIT_URL . 'features/clamp-calculator/assets/clamp.js', [], SB_TWEAKS_VERSION . '.' . ( file_exists( $file ) ? filemtime( $file ) : 0 ), true );
		wp_localize_script( 'sb-site-kit-clamp', 'sbSiteKitClamp', [ 'taken' => $others ] );

		echo '<form method="post" autocomplete="off" data-sb-dirty action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="sb-site-kit-clamp-form">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		wp_nonce_field( self::ACTION );

		echo '<div class="sb-site-kit-clamp">';

		// Settings
		echo '<section class="sb-tweaks-section">';
		echo '<div class="sb-tweaks-section__head"><div><h2>' . esc_html__( 'Settings', 'sb-tweaks' ) . '</h2>';
		echo '<p>' . esc_html__( 'Every variable grows from its first size on the smallest screen to its second on the largest.', 'sb-tweaks' ) . '</p></div></div>';
		echo '<div class="sb-site-kit-clamp__settings">';
		echo self::setting_field( 'sb_clamp_root', __( 'Root font size', 'sb-tweaks' ), self::n( $settings['root'] ), self::n( $defaults['root'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		echo self::setting_field( 'sb_clamp_min_screen', __( 'Smallest screen', 'sb-tweaks' ), self::n( $settings['min_screen'] ), self::n( $defaults['min_screen'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::setting_field( 'sb_clamp_max_screen', __( 'Largest screen', 'sb-tweaks' ), self::n( $settings['max_screen'] ), self::n( $defaults['max_screen'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</div>';
		echo '<p class="sb-site-kit-clamp__from">' . self::defaults_line( $defaults ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in defaults_line().
		echo '<p class="sb-site-kit-clamp__reset"><button type="button" class="button sb-tweaks-button--danger" id="sb-site-kit-clamp-reset" data-sb-always-on disabled>' . esc_html__( 'Reset to defaults', 'sb-tweaks' ) . '</button></p>';

		echo '</section>';

		// Variables
		echo '<section class="sb-tweaks-section">';
		echo '<div class="sb-tweaks-section__head"><div><h2>' . esc_html__( 'Variables', 'sb-tweaks' ) . '</h2>';
		echo '<p>' . ( $bricks ? esc_html__( 'Saved in Bricks, in the SocialBUMP category.', 'sb-tweaks' ) : esc_html__( 'Added to the site as :root variables, on the front end and in the block editor.', 'sb-tweaks' ) ) . '</p></div></div>';
		echo '<div class="sb-site-kit-clamp-row sb-site-kit-clamp-row--head" aria-hidden="true"><span>' . esc_html__( 'Name', 'sb-tweaks' ) . '</span><span id="sb-clamp-head-min">' . esc_html( sprintf( 'At %spx', self::n( $settings['min_screen'] ) ) ) . '</span><span id="sb-clamp-head-max">' . esc_html( sprintf( 'At %spx', self::n( $settings['max_screen'] ) ) ) . '</span><span></span><span></span></div>';
		echo '<div class="sb-site-kit-clamp-rows" id="sb-site-kit-clamp-rows">';

		foreach ( $rows as $row ) {
			echo self::row( (string) ( $row['id'] ?? '' ), (string) ( $row['name'] ?? '' ), $row['min'] ?? '', $row['max'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput
		}

		echo '</div>';
		echo '<p class="sb-site-kit-clamp__empty" id="sb-site-kit-clamp-empty"' . ( $rows ? ' hidden' : '' ) . '>' . esc_html__( 'No variables yet.', 'sb-tweaks' ) . '</p>';
		echo '<template id="sb-site-kit-clamp-template">' . self::row() . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p class="sb-site-kit-clamp__add"><button type="button" class="button" id="sb-site-kit-clamp-add">' . esc_html__( 'Add variable', 'sb-tweaks' ) . '</button></p>';
		echo '</section>';

		echo '</div>';

		submit_button( esc_html__( 'Save changes', 'sb-tweaks' ), 'primary sb-save--clean' );
		echo '</form>';
	}
}
