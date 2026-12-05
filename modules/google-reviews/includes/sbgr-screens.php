<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The module's three pages, drawn with the SocialBUMP Tweaks framework: the
 * bar at the top (SB_Tweaks_UI::bar), cards below (.sb-tweaks-grid,
 * .sb-tweaks-card), the framework's confirm and progress popups (assets/admin.js)
 * and toasts for messages. The actions they post to are the snippet's, in
 * sbgr-pages.php, sbgr-api.php and sbgr-queue.php.
 */

/** A form posting to admin-post.php: its opening tag, action and nonce. */
function sbgr_form_open( $action, $attrs = '' ) {
	return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $attrs . '><input type="hidden" name="action" value="' . esc_attr( $action ) . '">' . wp_nonce_field( $action, '_wpnonce', true, false );
}

/** A small icon. */
function sbgr_icon( $name ) {
	$paths = array(
		'copy'     => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
		'external' => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6"/><path d="M10 14L21 3"/>',
		'search'   => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
		'trash'    => '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/>',
		'check'    => '<path d="M20 6L9 17l-5-5"/>',
		'edit'     => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
		'warn'     => '<path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
		'sync'     => '<path d="M21 12a9 9 0 0 1-15.5 6.2L3 16"/><path d="M3 21v-5h5"/><path d="M3 12a9 9 0 0 1 15.5-6.2L21 8"/><path d="M21 3v5h-5"/>',
	);

	return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( isset( $paths[ $name ] ) ? $paths[ $name ] : '' ) . '</svg>';
}

/** A copy button: copies data-sbgr-copy, says Copied in its tip. */
function sbgr_copy_button( $text, $tip = 'Copy' ) {
	return '<button type="button" class="button button-small sb-tweaks-button--icon sbgr-copy" data-sbgr-copy="' . esc_attr( $text ) . '" data-sb-tip="' . esc_attr( $tip ) . '">' . sbgr_icon( 'copy' ) . '</button>';
}

/** Messages after an action. Printed as notices; the framework shows them as toasts. */
function sbgr_screen_notices() {
	$msg = isset( $_GET['sbgr_msg'] ) ? sanitize_key( $_GET['sbgr_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$uid = get_current_user_id();

	if ( '' === $msg ) {
		return;
	}

	$plain = array(
		'saved'         => array( 'success', 'Saved.' ),
		'stats_ok'      => array( 'success', 'Numbers refreshed from Google.' ),
		'stats_failed'  => array( 'error', 'Could not refresh the numbers from Google.' ),
		'sync_failed'   => array( 'error', 'The sync did not finish.' ),
		'sync_locked'   => array( 'warning', 'A sync is already running. Wait for it to finish.' ),
		'check_failed'  => array( 'error', 'The check did not finish, so nothing was binned.' ),
		'restore_ok'    => array( 'info', 'Rebuilding from the saved file.' ),
		'no_backup'     => array( 'error', 'No saved file to rebuild from.' ),
		'upload_failed' => array( 'error', 'That file could not be restored.' ),
		'backup_ok'     => array( 'success', 'Backup saved.' ),
		'backup_empty'  => array( 'warning', 'Nothing to back up yet.' ),
		'reset_done'    => array( 'success', 'Erased.' ),
		'reset_failed'  => array( 'error', 'Reset cancelled.' ),
		'add_expired'   => array( 'warning', 'Nothing was added. The search had expired, so search again and tick the businesses.' ),
		'slug_saved'    => array( 'success', 'Short name saved. Shortcodes and Bricks tags using the old one need changing to match.' ),
		'slug_empty'    => array( 'error', 'Short name not changed: it needs at least one letter or number.' ),
		'slug_taken'    => array( 'error', 'Short name not changed: another business already uses it.' ),
	);

	if ( 'reset_done' === $msg ) {
		$names  = array( 'reviews' => 'reviews', 'businesses' => 'businesses', 'settings' => 'sync settings', 'backups' => 'backup files', 'key' => 'the Outscraper key' );
		$erased = isset( $_GET['sbgr_erased'] ) ? array_intersect_key( $names, array_flip( explode( '.', sanitize_text_field( wp_unslash( $_GET['sbgr_erased'] ) ) ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification

		if ( $erased ) {
			$list = array_values( $erased );
			$last = array_pop( $list );
			$text = 'Erased ' . ( $list ? implode( ', ', $list ) . ' and ' . $last : $last ) . '.';

			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';

			return;
		}
	}

	if ( 'reviews_deleted' === $msg || 'biz_removed' === $msg ) {
		$n    = isset( $_GET['sbgr_n'] ) ? absint( $_GET['sbgr_n'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$name = isset( $_GET['sbgr_name'] ) ? sanitize_text_field( wp_unslash( $_GET['sbgr_name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$bk   = ! empty( $_GET['sbgr_b'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$what = 1 === $n ? '1 review' : $n . ' reviews';
		$text = 'reviews_deleted' === $msg
			? 'Deleted ' . $what . ( '' !== $name ? ' for ' . $name : '' ) . '.'
			: ( '' !== $name ? $name : 'Business' ) . ' removed' . ( $n ? ', with its ' . $what : '' ) . '.';

		if ( $bk ) {
			$text .= ' A backup was saved first: download it from Settings to keep a copy.';
		}

		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';

		return;
	}

	if ( 'added' === $msg ) {
		$n = isset( $_GET['sbgr_n'] ) ? absint( $_GET['sbgr_n'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification

		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( 1 === $n ? 'Business added. Sync its reviews from its card.' : $n . ' businesses added. Sync their reviews from their cards.' ) . '</p></div>';

		return;
	}

	if ( 'sync_ok' === $msg ) {
		$sr = get_transient( 'sbgr_sync_result_' . $uid );

		if ( ! $sr ) {
			return;
		}

		$restore = ! empty( $sr['restore'] );
		$text    = ( $restore ? 'Restore' : ( ! empty( $sr['full'] ) ? 'Full sync' : 'Sync' ) ) . ' finished: ' . (int) $sr['imported'] . ' imported';

		if ( ! empty( $sr['updated'] ) ) {
			$text .= ', ' . (int) $sr['updated'] . ' updated';
		}

		$text .= ', ' . (int) $sr['skipped'] . ' unchanged';

		if ( ! empty( $sr['filtered'] ) ) {
			$text .= ', ' . (int) $sr['filtered'] . ' below the lowest rating';
		}

		$text .= $restore ? '. No API calls.' : ', ' . (int) $sr['calls'] . ' API call' . ( 1 === (int) $sr['calls'] ? '' : 's' ) . '.';

		if ( ! empty( $sr['binned'] ) ) {
			$text .= ' Moved to the bin (gone from Google): ' . implode( ', ', (array) $sr['binned'] ) . '.';
		}

		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';

		return;
	}

	if ( isset( $plain[ $msg ] ) ) {
		$text = $plain[ $msg ][1];
		$why  = get_transient( 'sbgr_upload_error_' . $uid );

		if ( 'upload_failed' === $msg && $why ) {
			$text .= ' ' . $why;
			delete_transient( 'sbgr_upload_error_' . $uid );
		}

		echo '<div class="notice notice-' . esc_attr( $plain[ $msg ][0] ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}
}

/**
 * A warning that stays at the top of the module's pages while there is no
 * Outscraper key to use, with a link to where it goes (Sam, 17 November 2026).
 * Not dismissible, so the framework leaves it on the page as a notice, and
 * inline, so WordPress doesn't copy it under every heading marker on the
 * review list (it has two, and showed it twice).
 */
function sbgr_key_banner() {
	if ( ! class_exists( 'sbgr_Key' ) || ! sbgr_Key::needs_attention() ) {
		return;
	}

	$why = sbgr_Key::unreadable() ? 'The saved Outscraper API key can\'t be read on this site, so searching Google and syncing reviews won\'t work.' : 'No Outscraper API key is saved, so searching Google and syncing reviews won\'t work.';

	echo '<div class="notice notice-warning inline sbgr-key-missing"><p><strong>' . esc_html( $why ) . '</strong> <a href="' . esc_url( sbgr_Module::page_url( 'settings' ) . '#sbgr-key' ) . '">Add the key on Settings</a></p></div>';
}

/** A label and value row in a card's details list. */
function sbgr_detail( $label, $value_html ) {
	return '<div class="sbgr-detail"><dt>' . esc_html( $label ) . '</dt><dd>' . $value_html . '</dd></div>';
}

function sbgr_when( $ts, $with_time = true ) {
	if ( ! $ts ) {
		return '<span class="sbgr-muted">Never</span>';
	}

	return esc_html( wp_date( $with_time ? 'j M Y, g:ia' : 'j M Y', $ts ) ) . ' <span class="sbgr-muted">' . esc_html( human_time_diff( $ts ) ) . ' ago</span>';
}

/* ------------------------------------------------------------------ */
/* Businesses                                                          */
/* ------------------------------------------------------------------ */

function sbgr_screen_businesses() {
	sbgr_screen_notices();
	sbgr_key_banner();

	$list  = sbgr_businesses();
	$count = '<span class="sb-ui-pill"><strong>' . count( $list ) . '</strong>&nbsp;connected</span>';
	$add   = '<button type="button" class="button button-primary sbgr-add-business">' . esc_html( 'Add business' ) . '</button>';

	echo SB_Tweaks_UI::bar( array( array( 'Businesses', $count ) ), $add ); // phpcs:ignore WordPress.Security.EscapeOutput

	// The popup's Add button posts the ticked Place IDs through this form (admin.js).
	echo sbgr_form_open( 'sbgr_add_businesses', 'id="sbgr-add-form" hidden' ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput

	if ( ! $list ) {
		echo '<div class="sb-ui-empty sbgr-empty"><p>No businesses yet. Add one to start pulling in its Google reviews.</p>';
		echo '<button type="button" class="button button-primary sbgr-add-business">' . esc_html( 'Add business' ) . '</button></div>';

		return;
	}

	echo '<div class="sb-tweaks-grid sbgr-grid-wide sbgr-biz-grid">';

	foreach ( $list as $b ) {
		sbgr_business_card( $b );
	}

	echo '</div>';

	// Remove business posts this form, filled in by admin.js.
	echo sbgr_form_open( 'sbgr_reset_business', 'id="sbgr-remove-form" hidden' ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<input type="hidden" name="place_id" value=""><input type="hidden" name="delete_reviews" value=""><input type="hidden" name="backup" value=""></form>';

	// Change short name posts this form, filled in by admin.js.
	echo sbgr_form_open( 'sbgr_business_slug', 'id="sbgr-slug-form" hidden' ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<input type="hidden" name="place_id" value=""><input type="hidden" name="slug" value=""></form>';

	// Delete all reviews posts this form, filled in by admin.js.
	echo sbgr_form_open( 'sbgr_delete_reviews', 'id="sbgr-wipe-form" hidden' ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<input type="hidden" name="place_id" value=""><input type="hidden" name="backup" value=""></form>';
}

function sbgr_business_card( $b ) {
	$bd   = sbgr_business_data( $b['place_id'] );
	$name = $b['business_name'] ? $b['business_name'] : $b['place_id'];
	$held = sbgr_count_for_place( $b['place_id'] );
	$low  = sbgr_count_low_for_place( $b['place_id'] );

	foreach ( array( 'category', 'address', 'phone', 'website', 'business_status', 'verified', 'rating', 'reviews_total', 'last_sync', 'stats_checked', 'newest_timestamp' ) as $k ) {
		if ( ! isset( $bd[ $k ] ) ) {
			$bd[ $k ] = '';
		}
	}

	$unknown = '<span class="sbgr-muted">Not known yet</span>';

	echo '<div class="sb-tweaks-card sbgr-biz" data-place="' . esc_attr( $b['place_id'] ) . '">';
	echo '<div class="sb-tweaks-card__head"><h3>' . esc_html( $name );

	if ( ! empty( $bd['verified'] ) ) {
		echo ' <span class="sbgr-verified" data-sb-tip="Verified Google Business Profile">' . sbgr_icon( 'check' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	echo '</h3></div>';

	$rating = $bd['rating'] ? esc_html( $bd['rating'] ) . ' out of 5' : '<span class="sbgr-muted">Not synced yet</span>';
	$total  = $bd['reviews_total'] ? esc_html( number_format_i18n( (int) $bd['reviews_total'] ) ) : '<span class="sbgr-muted">Not synced yet</span>';

	echo '<div class="sbgr-stats">';
	echo '<div class="sbgr-stat"><span>Rating</span><strong>' . $rating . '</strong></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<div class="sbgr-stat"><span>On Google</span><strong>' . $total . '</strong></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	// More from Google here than Google shows: Google has likely removed some. Reviews added
	// by hand are left out of the comparison, as Google never had them.
	$from_google = sbgr_count_google_for_place( $b['place_id'] );
	$extra       = (int) $bd['reviews_total'] ? $from_google - (int) $bd['reviews_total'] : 0;

	if ( $extra > 0 ) {
		$tip = sprintf( '%s more from Google here than Google shows, so Google has likely removed %s. Run Sync all reviews or Check 1 and 2 star reviews from Actions to bin %s.', number_format_i18n( $extra ), 1 === $extra ? 'one' : 'some', 1 === $extra ? 'it' : 'them' );
		echo '<div class="sbgr-stat is-warning" data-sb-tip="' . esc_attr( $tip ) . '"><span>Held here ' . sbgr_icon( 'warn' ) . '</span><strong>' . esc_html( number_format_i18n( $held ) ) . '</strong></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	} else {
		echo '<div class="sbgr-stat"><span>Held here</span><strong>' . esc_html( number_format_i18n( $held ) ) . '</strong></div>';
	}
	echo '</div>';

	$status = $bd['business_status'] ? esc_html( ucwords( strtolower( str_replace( '_', ' ', $bd['business_status'] ) ) ) ) : $unknown;
	$site   = $bd['website'] ? '<a href="' . esc_url( $bd['website'] ) . '" target="_blank" rel="noopener">' . esc_html( preg_replace( '#^https?://#', '', untrailingslashit( $bd['website'] ) ) ) . '</a>' : $unknown;

	echo '<dl class="sbgr-details">';
	echo sbgr_detail( 'Category', $bd['category'] ? esc_html( $bd['category'] ) : $unknown ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo sbgr_detail( 'Address', $bd['address'] ? esc_html( $bd['address'] ) : $unknown ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo sbgr_detail( 'Phone', $bd['phone'] ? esc_html( $bd['phone'] ) : $unknown ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo sbgr_detail( 'Website', $site ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo sbgr_detail( 'Status', $status ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo sbgr_detail( 'Last review sync', sbgr_when( (int) $bd['last_sync'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo sbgr_detail( 'Last stats sync', sbgr_when( (int) $bd['stats_checked'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo sbgr_detail( 'Newest review held', $bd['newest_timestamp'] ? esc_html( wp_date( 'j M Y', (int) $bd['newest_timestamp'] ) ) : '<span class="sbgr-muted">None</span>' ); // phpcs:ignore WordPress.Security.EscapeOutput
	// Short name: picks this business in shortcodes and Bricks tags, as the Place ID does.
	$edit = '<button type="button" class="button button-small sb-tweaks-button--icon sbgr-slug-edit" data-place="' . esc_attr( $b['place_id'] ) . '" data-slug="' . esc_attr( $b['slug'] ) . '" data-name="' . esc_attr( $name ) . '" data-sb-tip="Change short name">' . sbgr_icon( 'edit' ) . '</button>';
	echo sbgr_detail( 'Short name', '<code class="sbgr-mono">' . esc_html( $b['slug'] ) . '</code>' . sbgr_copy_button( $b['slug'], 'Copy short name' ) . $edit ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo sbgr_detail( 'Google CID', '<code class="sbgr-mono">' . esc_html( $b['cid'] ) . '</code>' . ( $b['cid'] ? sbgr_copy_button( $b['cid'], 'Copy CID' ) : '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo sbgr_detail( 'Place ID', '<code class="sbgr-mono">' . esc_html( $b['place_id'] ) . '</code>' . sbgr_copy_button( $b['place_id'], 'Copy Place ID' ) ); // phpcs:ignore WordPress.Security.EscapeOutput

	foreach ( array( 'Read reviews' => sbgr_read_reviews_url( $b['place_id'] ), 'Leave a review' => sbgr_write_review_url( $b['place_id'] ) ) as $label => $url ) {
		$links = $url ? '<a class="button button-small" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . sbgr_icon( 'external' ) . '<span>Open on Google</span></a>' . sbgr_copy_button( $url, 'Copy link' ) : $unknown;
		echo sbgr_detail( $label, $links ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	echo '</dl>';

	// Footer: syncing, then the rest in Actions.
	echo '<div class="sbgr-card-foot">';
	echo sbgr_form_open( 'sbgr_refresh_stats' ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<input type="hidden" name="place_id" value="' . esc_attr( $b['place_id'] ) . '"><input type="hidden" name="sbgr_return" value="businesses">';
	echo '<button type="submit" class="button" data-sb-tweaks-confirm="' . esc_attr( 'Refresh the rating and review total for ' . $name . '? This uses one API call.' ) . '" data-sb-tweaks-confirm-title="Sync stats" data-sb-tweaks-confirm-action="Sync">Sync stats</button></form>';

	// Run in the progress window by admin.js (sbgr-sync.php).
	// New only: anything newer than the newest review held. With none held yet, that is all of them.
	$on_google = (int) $bd['reviews_total'];
	$ask_new   = $bd['newest_timestamp']
		? 'Import new reviews for ' . $name . '? This brings in anything posted on Google after ' . wp_date( 'j M Y', (int) $bd['newest_timestamp'] ) . ', the newest review held.'
		: 'Import the reviews for ' . $name . '? None are held yet, so this reads ' . ( $on_google ? 'all ' . number_format_i18n( $on_google ) : 'every one' ) . ' from Google.';

	echo '<button type="button" class="button button-primary sbgr-sync-run" data-mode="new" data-place="' . esc_attr( $b['place_id'] ) . '" data-title="' . esc_attr( 'Sync ' . $name ) . '" data-ask="' . esc_attr( $ask_new ) . '">Sync reviews</button>';

	// Full sync: every review again, updating changed ones and binning any Google has deleted.
	$all_label = $on_google ? sprintf( 'Sync all %s reviews', number_format_i18n( $on_google ) ) : 'Sync all reviews';
	$ask_all   = 'Read every review for ' . $name . ' from Google' . ( $on_google ? ', ' . number_format_i18n( $on_google ) . ' in all' : '' ) . '? New ones are imported, changed ones are updated, and any Google has deleted go to the bin.' . ( $on_google ? ' Uses about ' . number_format_i18n( $on_google ) . ' API units.' : '' );

	$items  = SB_Tweaks_UI::dropdown_head( 'Full sync' );
	$items .= SB_Tweaks_UI::dropdown_item( $all_label, sbgr_icon( 'sync' ), array( 'class' => 'sbgr-sync-run', 'data-mode' => 'all', 'data-place' => $b['place_id'], 'data-title' => 'Full sync ' . $name, 'data-ask' => $ask_all, 'data-action' => 'Sync all', 'data-tone' => 'danger' ) );
	$items .= SB_Tweaks_UI::dropdown_line();
	$items .= SB_Tweaks_UI::dropdown_head( 'Find reviews deleted from Google' );
	$items .= SB_Tweaks_UI::dropdown_item( 'Check 1 and 2 star reviews', sbgr_icon( 'search' ), array( 'class' => 'sbgr-check', 'data-scope' => 'low', 'data-held' => $low, 'data-name' => $name, 'data-place' => $b['place_id'] ) );
	$items .= SB_Tweaks_UI::dropdown_line();

	if ( $held ) {
		$items .= SB_Tweaks_UI::dropdown_item( sprintf( 'Delete all %s reviews', number_format_i18n( $held ) ), sbgr_icon( 'trash' ), array( 'class' => 'sbgr-wipe', 'danger' => true, 'data-held' => $held, 'data-name' => $name, 'data-place' => $b['place_id'] ) );
	}

	$items .= SB_Tweaks_UI::dropdown_item( 'Remove business', sbgr_icon( 'trash' ), array( 'class' => 'sbgr-remove', 'danger' => true, 'data-held' => $held, 'data-name' => $name, 'data-place' => $b['place_id'] ) );

	echo SB_Tweaks_UI::dropdown( array( 'items' => $items, 'align' => 'right' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo '</div>';
	echo '</div>';
}

/* ------------------------------------------------------------------ */
/* Settings                                                            */
/* ------------------------------------------------------------------ */

function sbgr_screen_settings() {
	sbgr_screen_notices();
	sbgr_Key::render_notices();

	$list = sbgr_businesses();

	// No key yet: it goes first, as nothing works without one.
	$key_first = ! $list || sbgr_Key::needs_attention();

	if ( $key_first ) {
		sbgr_Key::render_card();
	}

	if ( ! $list ) {
		echo '<div class="sb-ui-empty">No business connected yet. <a class="sb-ui-link" href="' . esc_url( sbgr_Module::page_url( 'businesses' ) ) . '">Add one on Businesses</a></div>';

		return;
	}

	$s      = sbgr_settings();
	$d      = sbgr_data();
	$queue  = sbgr_queue();
	$fetch  = (bool) get_option( 'sbgr_pending_fetch' );
	$busy   = $fetch || ! empty( $queue['file'] );
	$locked = $busy || (bool) get_transient( 'sbgr_sync_lock' );

	if ( $d['last_error'] ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html( 'The last sync reported a problem: ' . $d['last_error'] ) . '</p></div>';
	}

	// A full sync in progress: admin.js opens the progress popup and carries it on.
	if ( $busy ) {
		echo '<div id="sbgr-job" hidden data-fetch="' . ( $fetch ? '1' : '' ) . '" data-total="' . esc_attr( isset( $queue['total'] ) ? (int) $queue['total'] : 0 ) . '" data-processed="' . esc_attr( isset( $queue['processed'] ) ? (int) $queue['processed'] : 0 ) . '"></div>';
		echo sbgr_form_open( 'sbgr_cancel_queue', 'id="sbgr-cancel-queue" hidden' ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	$full_label = $d['reviews_total'] ? sprintf( 'Sync all %s', number_format_i18n( (int) $d['reviews_total'] ) ) : 'Full sync';

	if ( $locked ) {
		$sync = '<span class="sbgr-muted">A sync is running.</span>';
	} else {
		$sync  = sbgr_form_open( 'sbgr_refresh_stats', 'class="sbgr-inline"' ) . '<button type="submit" class="button" data-sb-tweaks-confirm="Refresh the rating and review total for every business? One API call each." data-sb-tweaks-confirm-title="Sync stats" data-sb-tweaks-confirm-action="Sync">Sync stats</button></form>';
		// Run in the progress window by admin.js (sbgr-sync.php).
		$sync .= '<button type="button" class="button button-primary sbgr-sync-run" data-mode="new" data-title="Sync reviews" data-ask="Import new reviews for every business? This brings in anything newer than the newest review held.">Sync reviews</button>';
		// Full sync, set apart in red: it reads everything again and bins what Google has deleted.
		$full_ask = 'Read every review from every business' . ( $d['reviews_total'] ? ', ' . number_format_i18n( (int) $d['reviews_total'] ) . ' in all' : '' ) . '? New ones are imported, changed ones are updated, and any Google has deleted go to the bin.' . ( $d['reviews_total'] ? ' Uses about ' . number_format_i18n( (int) $d['reviews_total'] ) . ' API units.' : '' );
		$full     = '<button type="button" class="button sb-tweaks-button--danger sbgr-sync-run" data-mode="all" data-title="' . esc_attr( $full_label ) . '" data-ask="' . esc_attr( $full_ask ) . '" data-action="Sync all" data-tone="danger">' . esc_html( $full_label ) . '</button>';
	}

	$groups = array( array( 'Sync', $sync ) );

	if ( ! $locked ) {
		$groups[] = array( 'Full sync', $full );
	}

	echo SB_Tweaks_UI::bar( $groups, SB_Tweaks_UI::save_button( 'sbgr-settings-form' ) ); // phpcs:ignore WordPress.Security.EscapeOutput

	echo '<div class="sb-tweaks-grid sbgr-settings-grid">';
	sbgr_card_status( $s, $d );
	sbgr_card_sync_settings( $s );

	if ( ! $busy ) {
		sbgr_card_backup( $d );
		sbgr_card_preview();
	}

	if ( ! $key_first ) {
		sbgr_Key::render_card( true );
	}

	if ( ! $busy ) {
		sbgr_card_danger();
	}

	echo '</div>';
}

function sbgr_card_status( $s, $d ) {
	global $wpdb;

	$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'sbgr_review' AND post_status = 'publish'" );
	$google = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'sbgr_source' WHERE p.post_type = 'sbgr_review' AND p.post_status = 'publish' AND m.meta_value = 'outscraper'" );
	$next   = wp_next_scheduled( 'sbgr_scheduled_sync' );

	if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
		$auto = '<span class="sbgr-muted">Scheduled tasks are off on this site</span>';
	} elseif ( 'manual' === $s['frequency'] ) {
		$auto = '<span class="sbgr-muted">Manual only</span>';
	} elseif ( $next ) {
		$auto = esc_html( wp_date( 'j M Y, g:ia', $next ) ) . ' <span class="sbgr-muted">in ' . esc_html( human_time_diff( $next ) ) . '</span>';
	} else {
		$auto = '<span class="sbgr-muted">Not scheduled</span>';
	}

	if ( ! empty( $d['last_cron'] ) ) {
		$auto .= '<br><span class="sbgr-muted">Last ran ' . esc_html( human_time_diff( $d['last_cron'] ) ) . ' ago, ' . ( (int) $d['last_cron_new'] ? esc_html( number_format_i18n( $d['last_cron_new'] ) ) . ' new' : 'nothing new' ) . '</span>';
	}

	echo '<div class="sb-tweaks-card sbgr-status">';
	echo '<div class="sb-tweaks-card__head"><h3>Status</h3></div>';
	echo '<div class="sbgr-stats">';
	echo '<div class="sbgr-stat"><span>Rating</span><strong>' . ( $d['rating'] ? esc_html( $d['rating'] ) : '&ndash;' ) . '</strong></div>';
	echo '<div class="sbgr-stat"><span>On Google</span><strong>' . esc_html( number_format_i18n( (int) $d['reviews_total'] ) ) . '</strong></div>';
	// Checked business by business: one over and another under would cancel out in the totals.
	$over = array();

	foreach ( sbgr_businesses() as $b ) {
		$on_google = (int) sbgr_business_data( $b['place_id'], 'reviews_total', 0 );
		$extra     = $on_google ? sbgr_count_google_for_place( $b['place_id'] ) - $on_google : 0;

		if ( $extra > 0 ) {
			$over[] = ( $b['business_name'] ? $b['business_name'] : $b['place_id'] ) . ' ' . number_format_i18n( $extra );
		}
	}

	if ( $over ) {
		$tip = 'More from Google here than Google shows, so Google has likely removed some: ' . implode( ', ', $over ) . '. Run Sync all reviews or Check 1 and 2 star reviews from the business\'s Actions on Businesses.';
		echo '<div class="sbgr-stat is-warning" data-sb-tip="' . esc_attr( $tip ) . '"><span>Published here ' . sbgr_icon( 'warn' ) . '</span><strong>' . esc_html( number_format_i18n( $total ) ) . '</strong></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	} else {
		echo '<div class="sbgr-stat"><span>Published here</span><strong>' . esc_html( number_format_i18n( $total ) ) . '</strong></div>';
	}
	echo '</div><dl class="sbgr-details">';
	echo sbgr_detail( 'Businesses', esc_html( (string) count( sbgr_businesses() ) ) . ' <a class="sb-ui-link" href="' . esc_url( sbgr_Module::page_url( 'businesses' ) ) . '">Manage</a>' ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo sbgr_detail( 'From Google', esc_html( number_format_i18n( $google ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo sbgr_detail( 'Added by hand', esc_html( number_format_i18n( max( 0, $total - $google ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo sbgr_detail( 'Last review sync', sbgr_when( (int) $d['last_sync'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo sbgr_detail( 'Last stats sync', sbgr_when( (int) $d['stats_checked'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo sbgr_detail( 'Next automatic sync', $auto ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo sbgr_detail( 'Newest review held', $d['newest_timestamp'] ? esc_html( wp_date( 'j M Y', (int) $d['newest_timestamp'] ) ) : '<span class="sbgr-muted">None</span>' ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo '</dl></div>';
}

function sbgr_card_sync_settings( $s ) {
	$freq = array( 'hourly' => 'Hourly', 'twicedaily' => 'Twice daily', 'daily' => 'Daily', 'weekly' => 'Weekly', 'manual' => 'Manually only' );

	echo '<div class="sb-tweaks-card sbgr-sync-settings">';
	echo '<div class="sb-tweaks-card__head"><h3>Sync settings</h3></div>';
	echo sbgr_form_open( 'sbgr_save_settings', 'id="sbgr-settings-form" class="sbgr-form" data-sb-dirty autocomplete="off"' ); // phpcs:ignore WordPress.Security.EscapeOutput

	echo '<label class="sbgr-field"><span>Check for new reviews</span><select name="frequency">';
	foreach ( $freq as $k => $label ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( $s['frequency'], $k, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label>';

	echo '<label class="sbgr-field"><span>Most reviews per request</span><input type="number" name="sync_depth" min="10" max="500" step="10" class="small-text" value="' . esc_attr( $s['sync_depth'] ) . '"></label>';

	foreach ( array( 'min_rating' => 'Lowest rating to import', 'display_rating' => 'Lowest rating to show' ) as $key => $label ) {
		echo '<label class="sbgr-field"><span>' . esc_html( $label ) . '</span><select name="' . esc_attr( $key ) . '">';
		for ( $i = 1; $i <= 5; $i++ ) {
			echo '<option value="' . (int) $i . '"' . selected( (int) $s[ $key ], $i, false ) . '>' . esc_html( 1 === $i ? '1 star and up (all)' : $i . ' stars and up' ) . '</option>';
		}
		echo '</select>' . ( 'display_rating' === $key ? '<small class="sbgr-muted">For the Elementor queries only.</small>' : '' ) . '</label>';
	}

	echo SB_Tweaks_UI::small_switch( 'Skip ratings with no words', array( 'name' => 'ignore_empty', 'value' => '1', 'checked' => (int) $s['ignore_empty'] === 1 ) ); // phpcs:ignore WordPress.Security.EscapeOutput

	echo '<p class="sbgr-form__save"><button type="submit" class="button button-primary sb-save--clean">Save changes</button></p>';
	echo '</form></div>';
}

function sbgr_card_backup( $d ) {
	$file = sbgr_backup_file();

	echo '<div class="sb-tweaks-card sbgr-backup">';
	echo '<div class="sb-tweaks-card__head"><h3>Backup</h3></div>';
	echo '<p class="sb-tweaks-card__desc">' . ( $file ? esc_html( number_format_i18n( (int) $d['backup_count'] ) . ' reviews saved ' . wp_date( 'j M Y, g:ia', (int) $d['backup_date'] ) . ' (' . size_format( filesize( $file ) ) . ')' ) : 'No backup saved yet.' ) . '</p>';

	echo '<div class="sbgr-card-foot">';
	echo sbgr_form_open( 'sbgr_backup' ) . '<button type="submit" class="button sb-tweaks-button--go">Back up now</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput

	if ( $file ) {
		echo '<a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'sbgr_download_backup' ), admin_url( 'admin-post.php' ) ), 'sbgr_download_backup' ) ) . '">Download</a>';
		echo sbgr_form_open( 'sbgr_restore' ) . '<button type="submit" class="button" data-sb-tweaks-confirm="Rebuild from the saved file? Only missing reviews are added, and no API call is made." data-sb-tweaks-confirm-title="Restore backup" data-sb-tweaks-confirm-action="Restore">Restore</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	echo '</div>';

	echo sbgr_form_open( 'sbgr_restore_upload', 'enctype="multipart/form-data" class="sbgr-upload"' ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<input type="file" name="sbgr_file" accept=".json,application/json" required>';
	echo '<button type="submit" class="button" disabled data-sb-tweaks-confirm="Restore from this file? Only reviews that are missing are added." data-sb-tweaks-confirm-title="Restore from file" data-sb-tweaks-confirm-action="Restore">Restore from file</button>';
	echo '<small class="sbgr-muted sbgr-upload__note"></small></form>';
	echo '</div>';
}

function sbgr_card_preview() {
	if ( ! sbgr_identifier() ) {
		return;
	}

	$uid     = get_current_user_id();
	$preview = get_transient( 'sbgr_preview_' . $uid );
	$error   = get_transient( 'sbgr_preview_error_' . $uid );

	if ( $error ) {
		delete_transient( 'sbgr_preview_error_' . $uid );
	}

	echo '<div class="sb-tweaks-card sb-tweaks-card--wide sbgr-preview" id="sbgr-preview">';
	echo '<div class="sb-tweaks-card__head"><h3>Test fetch</h3></div>';
	echo '<p class="sb-tweaks-card__desc">Shows what would be saved. Writes nothing.</p>';

	if ( $error ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html( $error ) . '</p></div>';
	}

	echo '<div class="sbgr-card-foot">';
	echo sbgr_form_open( 'sbgr_preview', 'class="sbgr-inline"' ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<label class="sbgr-inline-field">Reviews <input type="number" name="sbgr_count" class="small-text" min="1" max="100" value="' . esc_attr( (int) get_option( 'sbgr_preview_count', 10 ) ) . '"></label>';
	// admin.js asks first, then runs it in the progress window.
	echo '<button type="button" class="button sbgr-preview-run">Run test fetch</button></form>';

	if ( $preview ) {
		echo sbgr_form_open( 'sbgr_clear_preview', 'class="sbgr-inline"' ) . '<button type="submit" class="button sb-tweaks-button--quiet">Clear</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	echo '</div>';

	if ( is_array( $preview ) && ! empty( $preview['reviews'] ) ) {
		$new = 0;

		foreach ( $preview['reviews'] as $r ) {
			if ( ! sbgr_existing_id( $r['review_id'] ) ) {
				$new++;
			}
		}

		echo '<p>' . esc_html( sprintf( 'Asked for %d, got %d, %d would be new.', (int) $preview['requested'], (int) $preview['returned'], $new ) ) . '</p>';
		echo '<div class="sbgr-table-wrap"><table class="widefat striped sbgr-preview-table"><thead><tr><th></th><th>Reviewer</th><th>Stars</th><th>Date</th><th>Review</th><th>Status</th></tr></thead><tbody>';

		foreach ( $preview['reviews'] as $r ) {
			$held = sbgr_existing_id( $r['review_id'] );
			echo '<tr><td>' . ( $r['author_image'] ? '<img class="sbgr-avatar" src="' . esc_url( $r['author_image'] ) . '" alt="" referrerpolicy="no-referrer">' : '' ) . '</td>';
			echo '<td><strong>' . esc_html( $r['author'] ) . '</strong>' . ( $r['images'] ? '<br><span class="sbgr-muted">' . esc_html( count( $r['images'] ) . ' photo' . ( count( $r['images'] ) === 1 ? '' : 's' ) ) . '</span>' : '' ) . '</td>';
			echo '<td>' . esc_html( $r['rating'] ) . '</td>';
			echo '<td>' . ( $r['timestamp'] ? esc_html( wp_date( 'j M Y', $r['timestamp'] ) ) : '<span class="sbgr-muted">None</span>' ) . '</td>';
			echo '<td>' . esc_html( wp_trim_words( $r['text'], 26 ) ) . ( $r['owner_answer'] ? '<br><span class="sbgr-muted">Reply: ' . esc_html( wp_trim_words( $r['owner_answer'], 14 ) ) . '</span>' : '' ) . '</td>';
			echo '<td>' . ( $held ? '<span class="sbgr-muted">Held</span>' : '<strong class="sbgr-new">New</strong>' ) . '</td></tr>';
		}

		echo '</tbody></table></div>';
	}

	echo '</div>';
}

function sbgr_card_danger() {
	global $wpdb;

	// Every review the reset would erase, binned ones too, but not the empty
	// drafts WordPress makes whenever Add Review is opened.
	$reviews = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'sbgr_review' AND post_status <> 'auto-draft'" );
	$backups = count( (array) glob( trailingslashit( sbgr_queue_dir() ) . '*.json' ) );

	// What the popup offers to erase, each with what it holds now (admin.js).
	$parts = array(
		array( 'reviews', 'Reviews', sprintf( '%s held, including any added by hand or in the bin', number_format_i18n( $reviews ) ) ),
		array( 'businesses', 'Businesses', sprintf( '%s connected, with their stats and links', number_format_i18n( count( sbgr_businesses() ) ) ) ),
		array( 'settings', 'Sync settings', 'Back to the defaults' ),
		array( 'backups', 'Backup files', $backups ? sprintf( '%s on the server', number_format_i18n( $backups ) ) : 'None saved' ),
	);

	if ( sbgr_Key::from_config() ) {
		$parts[] = array( 'key', 'Outscraper API key', 'Set in wp-config.php, so it can only be removed there', 'locked' );
	} else {
		$ending  = sbgr_Key::ending();
		$parts[] = array( 'key', 'Outscraper API key', $ending !== '' ? sprintf( 'Saved, ending %s', $ending ) : 'None saved' );
	}

	echo '<div class="sb-tweaks-card sbgr-danger">';
	echo '<div class="sb-tweaks-card__head"><h3>Reset everything</h3></div>';
	echo '<p class="sb-tweaks-card__desc">Erases what you choose: reviews, businesses, sync settings, backup files and the Outscraper key.</p>';
	echo '<div class="sbgr-card-foot">';
	echo sbgr_form_open( 'sbgr_reset_all', 'id="sbgr-reset-form"' ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<input type="hidden" name="sbgr_confirm" value="">';
	echo '<button type="button" class="button sb-tweaks-button--danger" id="sbgr-reset" data-parts="' . esc_attr( wp_json_encode( $parts ) ) . '">Reset everything</button>';
	echo '</form></div></div>';
}

/* ------------------------------------------------------------------ */
/* Shortcodes                                                          */
/* ------------------------------------------------------------------ */

function sbgr_screen_shortcodes() {
	sbgr_key_banner();

	$chip = function ( $text ) {
		return '<button type="button" class="sbgr-chip" data-sbgr-copy="' . esc_attr( $text ) . '" data-sb-tip="Copy">' . esc_html( $text ) . '</button>';
	};

	foreach ( sbgr_shortcode_rows() as $group => $rows ) {
		$intro = 'One business only' === $group ? '<p>business="" takes a business\'s short name or its Place ID, both on its card on Businesses. Separate two or more with commas.</p>' : '';

		echo '<div class="sb-tweaks-section sbgr-codes"><div class="sb-tweaks-section__head"><h2>' . esc_html( $group ) . '</h2>' . $intro . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="sbgr-table-wrap"><table class="widefat striped"><thead><tr><th>Shows</th><th>WordPress</th><th>Dynamic Shortcodes</th></tr></thead><tbody>';

		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( $row[0] ) . '</td><td>' . $chip( '[sb-reviews ' . $row[1] . ']' ) . '</td><td>' . $chip( '{wp-shortcode:sb-reviews @ ' . $row[1] . '}' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}

		echo '</tbody></table></div></div>';
	}

	// Bricks: the tags in the dynamic data picker's Google Reviews group, and the query loop.
	if ( defined( 'BRICKS_VERSION' ) && function_exists( 'sbgr_bricks_tags' ) ) {
		$list    = sbgr_businesses();
		$example = $list ? $list[0]['slug'] : 'short-name';

		echo '<div class="sb-tweaks-section sbgr-codes"><div class="sb-tweaks-section__head"><h2>Bricks dynamic data</h2><p>In the dynamic data picker, under Google Reviews. Business tags take a short name or Place ID after a colon; without one they use every business together. Review tags go inside a query loop with Query type set to Google Reviews.</p></div>';
		echo '<div class="sbgr-table-wrap"><table class="widefat striped"><thead><tr><th>Shows</th><th>Tag</th><th>One business</th></tr></thead><tbody>';

		foreach ( sbgr_bricks_tags() as $name => $tag ) {
			$one = 'business' === $tag[1] ? $chip( '{' . $name . ':' . $example . '}' ) : '';

			if ( 'sbgr_review_date' === $name ) {
				$one = $chip( '{sbgr_review_date:ago}' ) . ' ' . $chip( '{sbgr_review_date:j M Y}' );
			} elseif ( 'sbgr_reviewer_photo' === $name ) {
				$one = $chip( '{sbgr_reviewer_photo:128}' );
			}

			echo '<tr><td>' . esc_html( $tag[0] ) . '</td><td>' . $chip( '{' . $name . '}' ) . '</td><td>' . $one . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}

		echo '</tbody></table></div></div>';
	}

	if ( did_action( 'elementor/loaded' ) ) {
		$min   = max( 1, min( 5, (int) sbgr_settings( 'display_rating', 5 ) ) );
		$label = ( 5 === $min ) ? 'Five stars' : $min . ' stars and up';

		echo '<div class="sb-tweaks-section sbgr-codes"><div class="sb-tweaks-section__head"><h2>Elementor queries</h2><p>Paste the Query ID into the widget under Query, with Source set to Google Reviews. Order by Date is newest first.</p></div>';
		echo '<div class="sbgr-table-wrap"><table class="widefat striped"><thead><tr><th>Shows</th><th>Query ID</th></tr></thead><tbody>';
		echo '<tr><td>' . esc_html( $label . ', with words' ) . '</td><td>' . $chip( 'five_star_reviews' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><td>' . esc_html( $label . ', all' ) . '</td><td>' . $chip( 'five_star_reviews_all' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</tbody></table></div></div>';
	}

	echo '<p class="sbgr-note sbgr-muted">Loop values need a review in context. Outside a loop, add id="123" for one review.</p>';
}
