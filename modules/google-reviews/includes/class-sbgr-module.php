<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the Google Reviews code when the module is switched on, puts the
 * reviews list under the module's menu, and gives WordPress's review screens
 * the SocialBUMP banner and stylesheet.
 *
 * module.php is read on every request, switched on or not, so this file only
 * declares the class. Nothing loads until boot().
 */
class sbgr_Module {

	/** The module's menu slug, which every page address starts with. */
	const SLUG = 'sb-google-reviews';

	/** The post type, kept from the snippet. */
	const CPT = 'sbgr_review';

	/** The module's Screen, for the banner. */
	private static $screen = null;

	/** True once the review code has loaded. */
	private static $loaded = false;

	public static function boot( $context ) {
		self::$screen = isset( $context['screen'] ) ? $context['screen'] : null;

		require_once SBGR_DIR . 'includes/class-sbgr-key.php';
		sbgr_Key::init();

		// After WPCodeBox has run its snippets, so the old one can be seen.
		add_action( 'plugins_loaded', [ __CLASS__, 'load' ], 999 );

		add_action( 'admin_menu', [ __CLASS__, 'order_menu' ], 999 );
		// After the framework's (10), so its popups are there first.
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'styles' ], 20 );
		add_action( 'all_admin_notices', [ __CLASS__, 'banner' ], 1 );
		add_action( 'admin_notices', [ __CLASS__, 'snippet_notice' ] );
	}

	/**
	 * The WPCodeBox snippet this came from declares sb_reviews_settings().
	 * While it is on, both would register the post type, schedule the sync
	 * and add menus, so this module stays out of the way until it is off.
	 */
	public static function snippet_running() {
		return function_exists( 'sb_reviews_settings' );
	}

	public static function load() {
		if ( self::$loaded || self::snippet_running() ) {
			return;
		}

		foreach ( [ 'post-type', 'data', 'api', 'queue', 'pages', 'elementor', 'shortcodes', 'schedule', 'screens', 'acp', 'sync', 'bricks' ] as $part ) {
			require_once SBGR_DIR . 'includes/sbgr-' . $part . '.php';
		}

		self::$loaded = true;
	}

	public static function loaded() {
		return self::$loaded;
	}

	/** A module page's address, by group: businesses, settings or shortcodes. */
	public static function page_url( $group ) {
		return admin_url( 'admin.php?page=' . self::SLUG . '-' . sanitize_key( $group ) );
	}

	/** Draws one of the module's pages, called from its feature.php. */
	public static function render( $function ) {
		if ( ! self::$loaded ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( self::snippet_message() ) . '</p></div>';

			return;
		}

		if ( function_exists( $function ) ) {
			call_user_func( $function );
		}
	}

	private static function snippet_message() {
		return 'The SocialBUMP Google Reviews snippet is still on in WPCodeBox. Switch it off and this module takes over, with every review and setting as it was.';
	}

	/** On the module's own pages and the plugins screen, while the old snippet is still on. */
	public static function snippet_notice() {
		if ( self::$loaded || ! self::snippet_running() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || ( strpos( (string) $screen->id, self::SLUG ) === false && $screen->id !== 'plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-warning"><p>' . esc_html( self::snippet_message() ) . '</p></div>';
	}

	/** Reviews, Businesses, Settings, Shortcodes, Documentation. Add New stays on the list's own button. */
	public static function order_menu() {
		global $submenu;

		if ( empty( $submenu[ self::SLUG ] ) || ! is_array( $submenu[ self::SLUG ] ) ) {
			return;
		}

		$wanted = [
			'edit.php?post_type=' . self::CPT,
			self::SLUG . '-businesses',
			self::SLUG . '-settings',
			self::SLUG . '-shortcodes',
			self::SLUG . '-documentation',
		];
		$hidden = [ 'post-new.php?post_type=' . self::CPT ];

		$items = array_values(
			array_filter(
				$submenu[ self::SLUG ],
				function ( $item ) use ( $hidden ) {
					return ! in_array( $item[2], $hidden, true );
				}
			)
		);

		usort(
			$items,
			function ( $a, $b ) use ( $wanted ) {
				$ia = array_search( $a[2], $wanted, true );
				$ib = array_search( $b[2], $wanted, true );
				$ia = ( $ia === false ) ? 50 : $ia;
				$ib = ( $ib === false ) ? 50 : $ib;

				return $ia <=> $ib;
			}
		);

		$submenu[ self::SLUG ] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	}

	/** True on the reviews list or a review's edit screen: WordPress's screens, not the framework's. */
	public static function is_own_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && $screen->post_type === self::CPT && in_array( $screen->base, [ 'edit', 'post' ], true );
	}

	/** Version for one of the module's files: the plugin's plus the file's time. */
	public static function asset_version( $rel ) {
		$file = SBGR_DIR . ltrim( $rel, '/' );
		$base = defined( 'SB_TWEAKS_VERSION' ) ? SB_TWEAKS_VERSION : '1';

		return $base . ( file_exists( $file ) ? '.' . filemtime( $file ) : '' );
	}

	/**
	 * The module's stylesheet and script on its own pages. The review list
	 * and edit screens are WordPress's, which the framework doesn't style by
	 * itself, so they get its stylesheets here too: admin.css and ui.css for
	 * the banner, kept light as the list below it is WordPress's own.
	 */
	public static function styles( $hook ) {
		$ours = strpos( (string) $hook, self::SLUG ) !== false;
		$own  = self::is_own_screen();

		if ( ! $ours && ! $own ) {
			return;
		}

		if ( $own && defined( 'SB_TWEAKS_PATH' ) ) {
			$css = SB_TWEAKS_PATH . 'assets/css/admin.css';
			$ver = ( defined( 'SB_TWEAKS_VERSION' ) ? SB_TWEAKS_VERSION : '1' ) . ( file_exists( $css ) ? '.' . filemtime( $css ) : '' );

			wp_enqueue_style( 'sb-tweaks-admin', SB_TWEAKS_URL . 'assets/css/admin.css', wp_style_is( 'sb-tweaks-colour', 'registered' ) ? [ 'sb-tweaks-colour' ] : [], $ver );

			if ( class_exists( 'SB_Tweaks_UI' ) ) {
				SB_Tweaks_UI::enqueue( false );
			}
		}

		wp_enqueue_style( 'sbgr-admin', SBGR_URL . 'assets/admin.css', $own ? [ 'sb-tweaks-admin' ] : [], self::asset_version( 'assets/admin.css' ) );

		if ( ! $ours || ! self::$loaded ) {
			return;
		}

		// After the framework's popups, which it loads on these pages.
		$deps = [ 'jquery' ];

		foreach ( [ 'sb-tweaks-confirm', 'sb-tweaks-progress' ] as $handle ) {
			if ( wp_script_is( $handle, 'registered' ) ) {
				$deps[] = $handle;
			}
		}

		wp_enqueue_script( 'sbgr-admin', SBGR_URL . 'assets/admin.js', $deps, self::asset_version( 'assets/admin.js' ), true );
		wp_localize_script(
			'sbgr-admin',
			'sbgrAdmin',
			[
				'ajax'        => admin_url( 'admin-ajax.php' ),
				'nonceCheck'  => wp_create_nonce( 'sbgr_check_step' ),
				'nonceFetch'  => wp_create_nonce( 'sbgr_fetch' ),
				'nonceBatch'  => wp_create_nonce( 'sbgr_batch' ),
				'nonceLookup' => wp_create_nonce( 'sbgr_lookup' ),
				'noncePreview' => wp_create_nonce( 'sbgr_preview' ),
				'nonceSync'   => wp_create_nonce( 'sbgr_sync_job' ),
				'previewDone' => add_query_arg( [ 'page' => self::SLUG . '-settings', 'sbgr_ran' => 'preview' ], admin_url( 'admin.php' ) ) . '#sbgr-preview',
				'syncDone'    => add_query_arg( [ 'page' => self::SLUG . '-settings', 'sbgr_msg' => 'sync_ok' ], admin_url( 'admin.php' ) ),
			]
		);
	}

	/** The SocialBUMP banner above the review screens, like the module's own pages. */
	public static function banner() {
		if ( ! self::$screen || ! self::is_own_screen() ) {
			return;
		}

		$screen = get_current_screen();

		if ( $screen->base === 'post' ) {
			$adding = $screen->action === 'add';
			$title  = $adding ? 'Add Review' : 'Edit Review';
			$intro  = $adding ? 'A review added by hand, listed alongside the ones from Google.' : 'The review, its rating and the details that came with it.';
		} else {
			$title = 'Reviews';
			$intro = 'Every review held on this site, from Google and added by hand.';
		}

		echo '<div class="wrap sb-tweaks-wrap sbgr-banner">';
		self::$screen->render_header( $title, $intro );

		if ( function_exists( 'sbgr_key_banner' ) ) {
			sbgr_key_banner();
		}
		echo '</div>';
	}
}
