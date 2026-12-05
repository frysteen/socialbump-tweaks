<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Outscraper API key: entered on the Settings page and kept encrypted in
 * the option sbgr_api_key, never in the code. In the snippet it was written
 * into the code, which can't go in a public plugin.
 *
 * Encrypted with the site's auth salt (AES-256-CBC), the way SocialBUMP
 * Tweaks keeps its GitHub token. A copy of the database on another site
 * can't read it, so a site built from the hub needs its own key entered.
 * SBGR_API_KEY defined in wp-config.php wins over the saved key.
 */
class sbgr_Key {

	const OPTION = 'sbgr_api_key';

	public static function init() {
		add_action( 'admin_post_sbgr_save_key', [ __CLASS__, 'save' ] );
	}

	private static function secret() {
		return hash( 'sha256', wp_salt( 'auth' ) . 'sbgr-outscraper', true );
	}

	private static function encrypt( $plain ) {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return 'raw:' . base64_encode( $plain );
		}

		$iv     = random_bytes( 16 );
		$cipher = openssl_encrypt( $plain, 'aes-256-cbc', self::secret(), OPENSSL_RAW_DATA, $iv );

		return 'enc:' . base64_encode( $iv . $cipher );
	}

	private static function decrypt( $stored ) {
		$stored = (string) $stored;

		if ( strpos( $stored, 'raw:' ) === 0 ) {
			return (string) base64_decode( substr( $stored, 4 ) );
		}

		if ( strpos( $stored, 'enc:' ) !== 0 || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}

		$data = (string) base64_decode( substr( $stored, 4 ) );

		if ( strlen( $data ) < 17 ) {
			return '';
		}

		$plain = openssl_decrypt( substr( $data, 16 ), 'aes-256-cbc', self::secret(), OPENSSL_RAW_DATA, substr( $data, 0, 16 ) );

		return $plain === false ? '' : $plain;
	}

	/** True when wp-config.php sets the key. */
	public static function from_config() {
		return defined( 'SBGR_API_KEY' ) && is_string( SBGR_API_KEY ) && SBGR_API_KEY !== '';
	}

	/** The key to use, or ''. */
	public static function get() {
		if ( self::from_config() ) {
			return SBGR_API_KEY;
		}

		return self::decrypt( get_option( self::OPTION, '' ) );
	}

	/** True when a key is saved but can't be read here, such as after the database was copied from another site. */
	public static function unreadable() {
		$stored = (string) get_option( self::OPTION, '' );

		return $stored !== '' && self::decrypt( $stored ) === '';
	}

	/** The last four characters, to show which key is saved. */
	public static function ending() {
		$key = self::get();

		return $key === '' ? '' : substr( $key, -4 );
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'sb-tweaks' ) );
		}

		check_admin_referer( 'sbgr_save_key' );

		$msg = 'key_saved';

		if ( ! empty( $_POST['sbgr_remove_key'] ) ) {
			delete_option( self::OPTION );
			$msg = 'key_removed';
		} else {
			$key = isset( $_POST['sbgr_api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['sbgr_api_key'] ) ) ) : '';

			if ( $key === '' ) {
				$msg = 'key_empty';
			} else {
				update_option( self::OPTION, self::encrypt( $key ), false );
			}
		}

		wp_safe_redirect( add_query_arg( 'sbgr_key', $msg, sbgr_Module::page_url( 'settings' ) ) );
		exit;
	}

	/** The key card at the top of the Settings page. */
	/** What happened after the key was saved or removed. Printed as notices; the framework shows them as toasts. */
	public static function render_notices() {
		$msg = isset( $_GET['sbgr_key'] ) ? sanitize_key( $_GET['sbgr_key'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		$notices = [
			'key_saved'   => [ 'success', 'Outscraper key saved.' ],
			'key_removed' => [ 'success', 'Outscraper key removed.' ],
			'key_empty'   => [ 'error', 'Paste a key before saving.' ],
		];

		if ( isset( $notices[ $msg ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $notices[ $msg ][0] ) . ' is-dismissible"><p>' . esc_html( $notices[ $msg ][1] ) . '</p></div>';
		}
	}

	/** True when there is no key to work with yet, so it belongs at the top of Settings. */
	public static function needs_attention() {
		return ! self::from_config() && ( self::unreadable() || self::ending() === '' );
	}

	/**
	 * The key's form. At the top of Settings as a section while there is no
	 * key, as nothing works without one; once saved, a card at the foot of
	 * Settings beside Reset everything (Sam, 17 November 2026).
	 */
	public static function render_card( $as_card = false ) {
		$ending = self::ending();
		$q      = chr( 34 );

		if ( $as_card ) {
			echo '<div class="sb-tweaks-card sbgr-key-card" id="sbgr-key">';
			echo '<div class="sb-tweaks-card__head"><h3>' . esc_html__( 'Outscraper API key', 'sb-tweaks' ) . '</h3></div>';
			echo '<p class="sb-tweaks-card__desc">' . esc_html__( 'Used for every Google search and sync. Kept encrypted.', 'sb-tweaks' ) . '</p>';
		} else {
			echo '<div class="sb-tweaks-section sbgr-key" id="sbgr-key">';
			echo '<div class="sb-tweaks-section__head"><h2>' . esc_html__( 'Outscraper API key', 'sb-tweaks' ) . '</h2></div>';
		}

		if ( self::from_config() ) {
			echo '<p>' . esc_html( sprintf( 'Set in wp-config.php (SBGR_API_KEY), ending %s.', $ending ) ) . '</p>';
			echo '</div>';

			return;
		}

		if ( self::unreadable() ) {
			echo '<p class="sbgr-key-warn">' . esc_html__( 'A key is saved but can\'t be read on this site. Paste it again.', 'sb-tweaks' ) . '</p>';
		}

		echo '<form method=' . $q . 'post' . $q . ' action=' . $q . esc_url( admin_url( 'admin-post.php' ) ) . $q . ' class=' . $q . 'sbgr-key-form' . $q . ' autocomplete=' . $q . 'off' . $q . '>';
		echo '<input type=' . $q . 'hidden' . $q . ' name=' . $q . 'action' . $q . ' value=' . $q . 'sbgr_save_key' . $q . '>';
		wp_nonce_field( 'sbgr_save_key' );

		if ( $ending !== '' ) {
			echo '<span class=' . $q . 'sbgr-key-saved' . $q . '>' . esc_html( sprintf( 'Saved, ending %s', $ending ) ) . '</span>';
		}

		echo '<input type=' . $q . 'password' . $q . ' name=' . $q . 'sbgr_api_key' . $q . ' class=' . $q . 'regular-text' . $q . ' placeholder=' . $q . esc_attr( $ending !== '' ? 'Paste a new key to replace it' : 'Paste the Outscraper API key' ) . $q . ' autocomplete=' . $q . 'new-password' . $q . ' spellcheck=' . $q . 'false' . $q . '>';
		echo '<button type=' . $q . 'submit' . $q . ' class=' . $q . 'button button-primary' . $q . '>' . esc_html( $ending !== '' ? 'Replace key' : 'Save key' ) . '</button>';

		if ( $ending !== '' ) {
			echo '<button type=' . $q . 'submit' . $q . ' name=' . $q . 'sbgr_remove_key' . $q . ' value=' . $q . '1' . $q . ' class=' . $q . 'button sb-tweaks-button--danger' . $q . ' data-sb-tweaks-confirm=' . $q . 'Remove the Outscraper key? Syncing stops until a key is saved again.' . $q . ' data-sb-tweaks-confirm-tone=' . $q . 'danger' . $q . ' data-sb-tweaks-confirm-action=' . $q . 'Remove' . $q . '>' . esc_html__( 'Remove', 'sb-tweaks' ) . '</button>';
		}

		echo '</form>';
		echo '</div>';
	}
}
