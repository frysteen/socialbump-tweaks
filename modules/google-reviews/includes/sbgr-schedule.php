<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Danger zone, scheduled syncs, review links and the Elementor query filters.
 *
 * Ported from the WPCodeBox snippet SocialBUMP Google Reviews (36 on
 * epoxyflooringco.com.au), November 2026. Loaded by sbgr_Module::load().
 */

// ---------------------------------------------------------------
// Danger zone: erase everything this snippet has created
// ---------------------------------------------------------------
add_action( 'admin_post_sbgr_reset_all', 'sbgr_handle_reset_all' );
function sbgr_handle_reset_all() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		wp_die( 'This action must be submitted from the settings page.' );
	}

	check_admin_referer( 'sbgr_reset_all' );

	// The typed confirmation is checked here as well as in the browser.
	$typed = isset( $_POST['sbgr_confirm'] ) ? strtoupper( trim( sanitize_text_field( wp_unslash( $_POST['sbgr_confirm'] ) ) ) ) : '';

	if ( 'RESET' !== $typed ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'sb-google-reviews-settings', 'sbgr_msg' => 'reset_failed' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	// What to erase, ticked in the popup (Sam, 17 November 2026).
	$allowed = array( 'reviews', 'businesses', 'settings', 'backups', 'key' );
	$parts   = isset( $_POST['sbgr_parts'] ) ? array_values( array_intersect( $allowed, array_map( 'sanitize_key', (array) wp_unslash( $_POST['sbgr_parts'] ) ) ) ) : array();

	if ( ! $parts ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'sb-google-reviews-settings', 'sbgr_msg' => 'reset_failed' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	@set_time_limit( 0 );

	global $wpdb;

	if ( in_array( 'reviews', $parts, true ) ) {
		// Reviews, their meta and their term links.
		$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'sbgr_review'" );

		if ( $ids ) {
			foreach ( array_chunk( $ids, 200 ) as $chunk ) {
				$list = implode( ',', array_map( 'absint', $chunk ) );
				$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE post_id IN ({$list})" );
				$wpdb->query( "DELETE FROM {$wpdb->term_relationships} WHERE object_id IN ({$list})" );
				$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE ID IN ({$list})" );
			}
		}

		// Rating terms, seeded again on the next page load.
		$terms = get_terms( array( 'taxonomy' => 'sbgr_rating', 'hide_empty' => false ) );

		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				wp_delete_term( $term->term_id, 'sbgr_rating' );
			}
		}

		delete_option( 'sbgr_rating_terms_seeded' );
		delete_transient( 'sbgr_rating_counts' );
	}

	// Businesses live in sbgr_settings beside the sync settings, so either
	// can go without the other.
	$business_keys = array( 'businesses', 'place_id', 'cid', 'business_name' );
	$settings      = (array) get_option( 'sbgr_settings', array() );
	$wipe_biz      = in_array( 'businesses', $parts, true );
	$wipe_set      = in_array( 'settings', $parts, true );

	if ( $wipe_biz && $wipe_set ) {
		delete_option( 'sbgr_settings' );
	} elseif ( $wipe_biz ) {
		update_option( 'sbgr_settings', array_diff_key( $settings, array_flip( $business_keys ) ), false );
	} elseif ( $wipe_set ) {
		$keep = array_intersect_key( $settings, array_flip( $business_keys ) );

		if ( $keep ) {
			update_option( 'sbgr_settings', $keep, false );
		} else {
			delete_option( 'sbgr_settings' );
		}

		delete_option( 'sbgr_preview_count' );
	}

	// Each business's stats and links.
	if ( $wipe_biz ) {
		delete_option( 'sbgr_data' );
	} else {
		$data = (array) get_option( 'sbgr_data', array() );

		// With the reviews gone, the next sync must start from the beginning
		// again, not from the newest review that used to be held.
		if ( in_array( 'reviews', $parts, true ) ) {
			unset( $data['newest_timestamp'], $data['last_sync'] );

			if ( isset( $data['businesses'] ) && is_array( $data['businesses'] ) ) {
				foreach ( $data['businesses'] as $pid => $one ) {
					unset( $data['businesses'][ $pid ]['newest_timestamp'], $data['businesses'][ $pid ]['last_sync'] );
				}
			}
		}

		if ( in_array( 'backups', $parts, true ) ) {
			unset( $data['backup_count'], $data['backup_date'] );
		}

		update_option( 'sbgr_data', $data, false );
	}

	if ( in_array( 'backups', $parts, true ) ) {
		$dir = sbgr_queue_dir();

		foreach ( (array) glob( trailingslashit( $dir ) . '*.json' ) as $file ) {
			@unlink( $file );
		}

		foreach ( (array) glob( trailingslashit( $dir ) . '*.tmp' ) as $file ) {
			@unlink( $file );
		}
	}

	if ( in_array( 'key', $parts, true ) ) {
		delete_option( sbgr_Key::OPTION );
	}

	// Work in progress goes whatever was ticked: a half run sync makes no
	// sense once any of it has gone.
	delete_option( 'sbgr_queue' );
	delete_option( 'sbgr_pending_fetch' );
	delete_option( 'sbgr_full_live_ids' );
	delete_transient( 'sbgr_sync_lock' );

	$uid = get_current_user_id();

	foreach ( array( 'sbgr_lookup_results_', 'sbgr_lookup_query_', 'sbgr_lookup_error_', 'sbgr_preview_', 'sbgr_preview_error_', 'sbgr_sync_result_', 'sbgr_upload_error_' ) as $prefix ) {
		delete_transient( $prefix . $uid );
	}

	wp_safe_redirect( add_query_arg( array( 'page' => 'sb-google-reviews-settings', 'sbgr_msg' => 'reset_done', 'sbgr_erased' => implode( '.', $parts ) ), admin_url( 'admin.php' ) ) );
	exit;
}

// ---------------------------------------------------------------
// Danger zone panel
// ---------------------------------------------------------------

// ---------------------------------------------------------------
// Match a review that carries no Google ID, by name and date
// ---------------------------------------------------------------
function sbgr_existing_by_author( $author, $timestamp ) {

	if ( ! $author || ! $timestamp ) {
		return 0;
	}

	global $wpdb;

	return (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT p.ID FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'sbgr_timestamp'
		 WHERE p.post_type = 'sbgr_review' AND p.post_status != 'trash'
		 AND p.post_title = %s AND m.meta_value = %d
		 LIMIT 1",
		$author,
		$timestamp
	) );
}

// ---------------------------------------------------------------
// Scheduled syncing
// ---------------------------------------------------------------
add_filter( 'cron_schedules', 'sbgr_cron_schedules' );
function sbgr_cron_schedules( $schedules ) {

	if ( ! isset( $schedules['weekly'] ) ) {
		$schedules['weekly'] = array(
			'interval' => WEEK_IN_SECONDS,
			'display'  => 'Once weekly',
		);
	}

	return $schedules;
}

// Keep the schedule matching the setting.
add_action( 'init', 'sbgr_maybe_schedule', 20 );
function sbgr_maybe_schedule() {

	$wanted = sbgr_settings( 'frequency', 'daily' );
	$next   = wp_next_scheduled( 'sbgr_scheduled_sync' );

	// Nothing should run without a business, or when set to manual.
	if ( 'manual' === $wanted || ! sbgr_identifier() ) {

		if ( $next ) {
			wp_clear_scheduled_hook( 'sbgr_scheduled_sync' );
		}

		return;
	}

	$current = $next ? wp_get_schedule( 'sbgr_scheduled_sync' ) : '';

	// Already scheduled at the right frequency.
	if ( $next && $current === $wanted ) {
		return;
	}

	if ( $next ) {
		wp_clear_scheduled_hook( 'sbgr_scheduled_sync' );
	}

	// Start one interval from now rather than immediately.
	$delay = array(
		'hourly'     => HOUR_IN_SECONDS,
		'twicedaily' => 12 * HOUR_IN_SECONDS,
		'daily'      => DAY_IN_SECONDS,
		'weekly'     => DAY_IN_SECONDS,
	);

	$offset = isset( $delay[ $wanted ] ) ? $delay[ $wanted ] : DAY_IN_SECONDS;

	wp_schedule_event( time() + $offset, $wanted, 'sbgr_scheduled_sync' );
}

// The job itself.
add_action( 'sbgr_scheduled_sync', 'sbgr_run_scheduled_sync' );
function sbgr_run_scheduled_sync() {

	if ( ! sbgr_identifier() ) {
		return;
	}

	// Never fight a sync started from the settings page.
	if ( get_transient( 'sbgr_sync_lock' ) || get_option( 'sbgr_pending_fetch' ) ) {
		return;
	}

	$queue = sbgr_queue();

	if ( ! empty( $queue['file'] ) ) {
		return; // an import is part way through
	}

	@set_time_limit( 0 );

	$imported = 0;
	$binned   = 0;

	// Every connected business, not just the first.
	foreach ( sbgr_businesses() as $b ) {

		$result = sbgr_run_sync( false, $b['place_id'] );

		if ( ! is_wp_error( $result ) ) {
			$imported += (int) $result['imported'];
		}

		// Low star reviews are the ones Google removes, so check those each run.
		if ( sbgr_settings( 'check_low_on_cron', 1 ) ) {

			$check = sbgr_reconcile( $b['place_id'], 2, true );

			if ( ! is_wp_error( $check ) ) {
				$binned += count( $check['gone'] );
			}
		}
	}

	sbgr_refresh_newest();

	sbgr_update_data( array(
		'last_cron'        => time(),
		'last_cron_new'    => $imported,
		'last_cron_binned' => $binned,
	) );
}

// Reschedule as soon as the frequency is changed.
add_action( 'update_option_sbgr_settings', 'sbgr_settings_changed', 10, 2 );
function sbgr_settings_changed( $old, $new ) {

	$was = isset( $old['frequency'] ) ? $old['frequency'] : '';
	$now = isset( $new['frequency'] ) ? $new['frequency'] : '';

	if ( $was !== $now ) {
		wp_clear_scheduled_hook( 'sbgr_scheduled_sync' );
	}

	sbgr_maybe_schedule();
}

// ---------------------------------------------------------------
// The link that opens Google's write a review dialog
// ---------------------------------------------------------------
function sbgr_write_review_url( $place_id = '' ) {

	if ( ! $place_id ) {
		$place_id = sbgr_settings( 'place_id', '' );
	}

	if ( $place_id ) {
		return 'https://search.google.com/local/writereview?placeid=' . rawurlencode( $place_id );
	}

	// Nothing to build from, so fall back to whatever the API gave us.
	return (string) sbgr_data( 'write_review_link', '' );
}

// ---------------------------------------------------------------
// The link that opens the full review list on Google
// ---------------------------------------------------------------
function sbgr_read_reviews_url( $place_id = '' ) {

	if ( ! $place_id ) {
		$place_id = sbgr_settings( 'place_id', '' );
	}

	if ( $place_id ) {
		return add_query_arg(
			array(
				'placeid' => rawurlencode( $place_id ),
				'hl'      => 'en',
				'gl'      => 'AU',
			),
			'https://search.google.com/local/reviews'
		);
	}

	return (string) sbgr_data( 'reviews_link', '' );
}

// ---------------------------------------------------------------
// Elementor query filters
// Query ID: five_star_reviews      five stars, with review text
// Query ID: five_star_reviews_all  five stars, text or not
// ---------------------------------------------------------------
// Registering by name is safe even if Elementor is absent: the hook simply never fires.
add_action( 'elementor/query/five_star_reviews', 'sbgr_query_five_star' );
add_action( 'elementor/query/five_star_reviews_all', 'sbgr_query_five_star_all' );
// Shared setup: our post type, published only, rated five stars.
function sbgr_query_base( $query ) {

	$query->set( 'post_type', 'sbgr_review' );
	$query->set( 'post_status', 'publish' );

	$tax = $query->get( 'tax_query' );

	if ( ! is_array( $tax ) ) {
		$tax = array();
	}

	// Everything from the configured rating up to five.
	$min   = max( 1, min( 5, (int) sbgr_settings( 'display_rating', 5 ) ) );
	$terms = array();

	for ( $i = $min; $i <= 5; $i++ ) {
		$terms[] = (string) $i;
	}

	$tax[] = array(
		'taxonomy' => 'sbgr_rating',
		'field'    => 'slug',
		'terms'    => $terms,
	);

	$query->set( 'tax_query', $tax );
}

// Default: only reviews that actually say something.
function sbgr_query_five_star( $query ) {

	sbgr_query_base( $query );
	$query->set( 'sbgr_require_text', true );
}

// Everything, including star ratings left without a comment.
function sbgr_query_five_star_all( $query ) {

	sbgr_query_base( $query );
}

// A review with no text has empty post_content, so filter on that.
add_filter( 'posts_where', 'sbgr_require_text_where', 10, 2 );
function sbgr_require_text_where( $where, $query ) {

	if ( $query->get( 'sbgr_require_text' ) ) {
		global $wpdb;
		$where .= " AND TRIM( {$wpdb->posts}.post_content ) <> ''";
	}

	return $where;
}
