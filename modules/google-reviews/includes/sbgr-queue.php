<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Full syncs in batches, the progress screen, and the backup file with restore.
 *
 * Ported from the WPCodeBox snippet SocialBUMP Google Reviews (36 on
 * epoxyflooringco.com.au), November 2026. Loaded by sbgr_Module::load().
 */

define( 'SBGR_BATCH_SIZE', 25 );

function sbgr_queue_dir() {

	$up  = wp_upload_dir();
	$dir = trailingslashit( $up['basedir'] ) . 'sbgr-queue';

	if ( ! file_exists( $dir ) ) {
		wp_mkdir_p( $dir );
		@file_put_contents( $dir . '/index.php', '<?php // Silence is golden.' );
		@file_put_contents( $dir . '/.htaccess', 'Require all denied' );
	}

	return $dir;
}

function sbgr_queue( $changes = null ) {

	if ( null === $changes ) {
		return get_option( 'sbgr_queue', array() );
	}

	$queue = wp_parse_args( $changes, (array) get_option( 'sbgr_queue', array() ) );
	update_option( 'sbgr_queue', $queue, false );

	return $queue;
}

function sbgr_clear_queue() {

	$queue = sbgr_queue();

	if ( ! empty( $queue['file'] ) && file_exists( $queue['file'] ) ) {
		@unlink( $queue['file'] );
	}

	delete_option( 'sbgr_queue' );
	sbgr_release_lock();
}

// ---------------------------------------------------------------
// Phase one: one API call, written straight to disk
// ---------------------------------------------------------------
add_action( 'admin_post_sbgr_stage_full', 'sbgr_handle_stage_full' );
function sbgr_handle_stage_full() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		wp_die( 'This action must be submitted from the settings page.' );
	}

	check_admin_referer( 'sbgr_stage_full' );

	$msg = 'fetching';

	if ( get_transient( 'sbgr_sync_lock' ) ) {
		$msg = 'sync_locked';
	} else {
		// Claim the lock now, then let the browser come back and do the fetch over AJAX.
		set_transient( 'sbgr_sync_lock', time(), 30 * MINUTE_IN_SECONDS );
		update_option( 'sbgr_pending_fetch', 'full', false );
	}

	wp_safe_redirect( add_query_arg(
		array( 'page' => 'sb-google-reviews-settings', 'sbgr_msg' => $msg ),
		admin_url( 'admin.php' )
	) );
	exit;
}

// The download itself, run from the browser so nothing blocks a page load.
add_action( 'wp_ajax_sbgr_do_fetch', 'sbgr_ajax_do_fetch' );
function sbgr_ajax_do_fetch() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Not allowed.' ) );
	}

	check_ajax_referer( 'sbgr_fetch' );

	$mode = get_option( 'sbgr_pending_fetch' );

	if ( ! $mode ) {
		wp_send_json_error( array( 'message' => 'Nothing is waiting to be downloaded.' ) );
	}

	// Clear the flag first so a double request cannot fetch twice.
	delete_option( 'sbgr_pending_fetch' );

	@set_time_limit( 0 );

	$full     = ( 'full' === $mode );
	$settings = sbgr_settings();
	$reviews  = array();
	$calls    = 0;
	$seen     = array();
	$live_ids = array();

	// Page size. Smaller pages keep each request short and well clear of timeouts.
	$page_size = $full ? 100 : max( 10, (int) $settings['sync_depth'] );

	// Each connected business is walked in turn.
	foreach ( sbgr_businesses() as $biz ) {

		$pid      = $biz['place_id'];
		$bdata    = sbgr_business_data( $pid );
		$business = array();
		$cutoff   = $full ? 0 : ( isset( $bdata['newest_timestamp'] ) ? (int) $bdata['newest_timestamp'] : 0 );
		$cursor   = '';
		$target   = 0;
		$got      = 0;

		if ( $full ) {

			$stats  = sbgr_fetch_stats( $pid );
			$calls++;
			$target = ( ! is_wp_error( $stats ) && ! empty( $stats['reviews_total'] ) ) ? (int) $stats['reviews_total'] : 0;
		}

		// Walk the pages until one comes back short, or we have everything.
		for ( $page = 0; $page < 60; $page++ ) {

			$batch = sbgr_fetch_reviews( $page_size, $cutoff, $cursor, $pid );
			$calls++;

			if ( is_wp_error( $batch ) ) {
				// Move on to the next business rather than losing the lot.
				break;
			}

			$business = $batch['business'];
			$added    = 0;

			foreach ( $batch['reviews'] as $r ) {

				$key = $r['review_id'] ? $r['review_id'] : $r['author'] . '|' . $r['timestamp'];

				if ( isset( $seen[ $key ] ) ) {
					continue;
				}

				$r['place_id'] = $pid;
				$seen[ $key ]  = 1;

				if ( $full && ! empty( $r['review_id'] ) ) {
					$live_ids[ $pid ][ $r['review_id'] ] = 1;
				}
				$reviews[]     = $r;
				$added++;
				$got++;
			}

			if ( (int) $batch['returned'] < $page_size ) {
				break;
			}

			if ( ! $added ) {
				break;
			}

			if ( $target && $got >= $target ) {
				break;
			}

			if ( empty( $batch['cursor'] ) ) {
				break;
			}

			$cursor = $batch['cursor'];
		}

		// Keep this business's headline numbers fresh either way.
		if ( ! empty( $business['name'] ) ) {

			$changes = array(
				'business_name'  => $business['name'],
				'rating'         => $business['rating'],
				'reviews_total'  => $business['reviews_total'],
				'stats_checked'  => time(),
				'last_error'     => '',
				'fail_count'     => 0,
			);

			foreach ( array( 'reviews_link', 'write_review_link', 'address', 'phone', 'website', 'category', 'business_status' ) as $key ) {
				if ( ! empty( $business[ $key ] ) ) {
					$changes[ $key ] = $business[ $key ];
				}
			}

			if ( isset( $business['verified'] ) ) {
				$changes['verified'] = (int) $business['verified'];
			}

			if ( ! empty( $business['per_score'] ) ) {
				$changes['reviews_per_score'] = $business['per_score'];
			}

			sbgr_update_business_data( $pid, $changes );
		}
	}

	// A full pass sees every live review, so it can also bin what has gone.
	if ( $full && $live_ids ) {
		update_option( 'sbgr_full_live_ids', $live_ids, false );
	} else {
		delete_option( 'sbgr_full_live_ids' );
	}

	// Nothing new: finish here rather than starting an empty import.
	if ( ! $reviews ) {

		foreach ( sbgr_businesses() as $b ) {
			sbgr_update_business_data( $b['place_id'], array( 'last_sync' => time() ) );
		}

		sbgr_update_data( array( 'last_sync' => time() ) );
		set_transient( 'sbgr_sync_result_' . get_current_user_id(), array( 'imported' => 0, 'skipped' => 0, 'filtered' => 0, 'calls' => $calls, 'full' => $full ), 300 );
		sbgr_release_lock();
		wp_send_json_success( array( 'total' => 0, 'nothing_new' => true ) );
	}

	$file = trailingslashit( sbgr_queue_dir() ) . 'queue-' . wp_generate_password( 12, false ) . '.json';
	@file_put_contents( $file, wp_json_encode( $reviews ) );

	if ( ! file_exists( $file ) ) {
		sbgr_release_lock();
		sbgr_record_failure( 'Could not write the queue file to the uploads folder.' );
		wp_send_json_error( array( 'message' => 'Could not write the queue file to the uploads folder.' ) );
	}

	sbgr_queue( array(
		'file'      => $file,
		'total'     => count( $reviews ),
		'processed' => 0,
		'imported'  => 0,
		'skipped'   => 0,
		'filtered'  => 0,
		'newest'    => (int) sbgr_data( 'newest_timestamp', 0 ),
		'started'   => time(),
		'calls'     => $calls,
	) );

	wp_send_json_success( array( 'total' => count( $reviews ) ) );
}

// ---------------------------------------------------------------
// Phase two: drain a slice at a time over AJAX
// ---------------------------------------------------------------
add_action( 'wp_ajax_sbgr_process_batch', 'sbgr_ajax_batch' );
function sbgr_ajax_batch() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Not allowed.' ) );
	}

	check_ajax_referer( 'sbgr_batch' );

	$queue = sbgr_queue();

	if ( empty( $queue['file'] ) || ! file_exists( $queue['file'] ) ) {
		sbgr_clear_queue();
		wp_send_json_error( array( 'message' => 'The queue file is missing. Start the sync again.' ) );
	}

	$reviews = json_decode( file_get_contents( $queue['file'] ), true );

	if ( ! is_array( $reviews ) ) {
		sbgr_clear_queue();
		wp_send_json_error( array( 'message' => 'The queue file could not be read.' ) );
	}

	@set_time_limit( 0 );
	wp_defer_term_counting( true );
	wp_suspend_cache_invalidation( true );

	$min    = (int) sbgr_settings( 'min_rating', 1 );
	$start  = (int) $queue['processed'];
	$slice  = array_slice( $reviews, $start, SBGR_BATCH_SIZE );
	$newest = (int) $queue['newest'];

	foreach ( $slice as $r ) {

		if ( (int) $r['rating'] < $min ) {
			$queue['filtered']++;
			continue;
		}

		$exists = $r['review_id']
			? sbgr_existing_id( $r['review_id'] )
			: sbgr_existing_by_author( $r['author'], $r['timestamp'] );

		if ( $exists ) {

			if ( sbgr_update_existing( $exists, $r ) ) {
				$queue['updated'] = isset( $queue['updated'] ) ? $queue['updated'] + 1 : 1;
			} else {
				$queue['skipped']++;
			}

			continue;
		}

		$inserted = sbgr_insert( $r );

		if ( ! is_wp_error( $inserted ) ) {
			$queue['imported']++;
			if ( (int) $r['timestamp'] > $newest ) {
				$newest = (int) $r['timestamp'];
			}
		}
	}

	wp_defer_term_counting( false );
	wp_suspend_cache_invalidation( false );

	$queue['processed'] = $start + count( $slice );
	$queue['newest']    = $newest;

	$done = ( $queue['processed'] >= (int) $queue['total'] ) || ! count( $slice );

	if ( $done ) {

		$finish = array(
			'newest_timestamp' => $newest,
			'last_error'       => '',
			'fail_count'       => 0,
		);

		// A restore is not a sync, so it must not move the last sync time.
		if ( empty( $queue['is_restore'] ) ) {
			$finish['last_sync'] = time();
		}

		sbgr_update_data( $finish );

		// A full sync knows the whole live list, so bin anything Google has dropped.
		$binned = sbgr_bin_missing( get_option( 'sbgr_full_live_ids' ) );
		delete_option( 'sbgr_full_live_ids' );

		// Per business cutoffs, rebuilt from what is actually stored.
		sbgr_refresh_newest();

		$summary = array(
			'imported' => (int) $queue['imported'],
			'skipped'  => (int) $queue['skipped'],
			'filtered' => (int) $queue['filtered'],
			'total'    => (int) $queue['total'],
		);

		// Refresh the backup from what is actually stored, so it covers manual entries too.
		if ( $queue['imported'] ) {
			sbgr_export_backup();
		}

		set_transient( 'sbgr_sync_result_' . get_current_user_id(), array_merge( $summary, array( 'restore' => ! empty( $queue['is_restore'] ), 'calls' => empty( $queue['is_restore'] ) ? ( isset( $queue['calls'] ) ? (int) $queue['calls'] : 1 ) : 0, 'full' => 1, 'binned' => $binned, 'updated' => isset( $queue['updated'] ) ? (int) $queue['updated'] : 0 ) ), 300 );

		sbgr_clear_queue();

		wp_send_json_success( array_merge( $summary, array( 'done' => true, 'processed' => $summary['total'] ) ) );
	}

	sbgr_queue( $queue );

	wp_send_json_success( array(
		'done'      => false,
		'processed' => (int) $queue['processed'],
		'total'     => (int) $queue['total'],
		'imported'  => (int) $queue['imported'],
		'skipped'   => (int) $queue['skipped'],
		'filtered'  => (int) $queue['filtered'],
	) );
}

// Abandon a part-finished queue.
add_action( 'admin_post_sbgr_cancel_queue', 'sbgr_handle_cancel_queue' );
function sbgr_handle_cancel_queue() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	check_admin_referer( 'sbgr_cancel_queue' );
	sbgr_clear_queue();

	wp_safe_redirect( add_query_arg(
		array( 'page' => 'sb-google-reviews-settings' ),
		admin_url( 'admin.php' )
	) );
	exit;
}

// ---------------------------------------------------------------
// Import progress bar
// ---------------------------------------------------------------

// ---------------------------------------------------------------
// Rebuild the library from the last downloaded set
// ---------------------------------------------------------------
function sbgr_backup_file() {
	$file = trailingslashit( sbgr_queue_dir() ) . 'backup-full.json';
	return file_exists( $file ) ? $file : '';
}

add_action( 'admin_post_sbgr_restore', 'sbgr_handle_restore' );
function sbgr_handle_restore() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		wp_die( 'This action must be submitted from the settings page.' );
	}

	check_admin_referer( 'sbgr_restore' );

	$msg    = 'restore_ok';
	$backup = sbgr_backup_file();

	if ( get_transient( 'sbgr_sync_lock' ) ) {
		$msg = 'sync_locked';
	} elseif ( ! $backup ) {
		$msg = 'no_backup';
	} else {

		$payload = json_decode( file_get_contents( $backup ), true );
		$staged  = sbgr_stage_restore( $payload );

		if ( is_wp_error( $staged ) ) {
			$msg = 'no_backup';
		}
	}

	wp_safe_redirect( add_query_arg(
		array( 'page' => 'sb-google-reviews-settings', 'sbgr_msg' => $msg ),
		admin_url( 'admin.php' )
	) );
	exit;
}

// ---------------------------------------------------------------
// Write every stored review out to the backup file
// ---------------------------------------------------------------
function sbgr_export_backup() {

	global $wpdb;

	$ids = $wpdb->get_col(
		"SELECT ID FROM {$wpdb->posts}
		 WHERE post_type = 'sbgr_review' AND post_status = 'publish'
		 ORDER BY post_date DESC"
	);

	if ( ! $ids ) {
		return 0;
	}

	$file   = trailingslashit( sbgr_queue_dir() ) . 'backup-full.json';
	$tmp    = $file . '.tmp';
	$handle = @fopen( $tmp, 'w' );

	if ( ! $handle ) {
		return 0;
	}

	$d = sbgr_data();
	$s = sbgr_settings();

	$envelope = array(
		'format'   => 2,
		'exported' => time(),
		'site'     => home_url(),
		'business' => array(
			'name'     => $s['business_name'],
			'cid'      => $s['cid'],
			'place_id' => $s['place_id'],
		),
		'state'    => array(
			'rating'            => $d['rating'],
			'reviews_total'     => $d['reviews_total'],
			'reviews_link'      => $d['reviews_link'],
			'write_review_link' => $d['write_review_link'],
			'address'           => $d['address'],
			'phone'             => $d['phone'],
			'website'           => $d['website'],
			'last_sync'         => $d['last_sync'],
			'stats_checked'     => $d['stats_checked'],
			'newest_timestamp'  => $d['newest_timestamp'],
			'last_cron'         => $d['last_cron'],
			'last_cron_new'     => $d['last_cron_new'],
		),
	);

	// Written by hand so the reviews can stream rather than sit in memory.
	$head = wp_json_encode( $envelope );
	fwrite( $handle, substr( $head, 0, -1 ) . ',"reviews":[' );

	$written = 0;

	// Work in chunks so a library of thousands does not exhaust memory.
	foreach ( array_chunk( $ids, 200 ) as $chunk ) {

		foreach ( $chunk as $id ) {

			$post = get_post( $id );

			if ( ! $post ) {
				continue;
			}

			$images = get_post_meta( $id, 'sbgr_review_images', true );

			$record = array(
				'review_id'      => (string) get_post_meta( $id, 'sbgr_review_id', true ),
				'author'         => $post->post_title,
				'text'           => $post->post_content,
				'rating'         => (int) get_post_meta( $id, 'sbgr_rating', true ),
				'timestamp'      => (int) get_post_meta( $id, 'sbgr_timestamp', true ),
				'author_image'   => (string) get_post_meta( $id, 'sbgr_author_image', true ),
				'author_url'     => (string) get_post_meta( $id, 'sbgr_author_url', true ),
				'author_reviews' => (int) get_post_meta( $id, 'sbgr_author_reviews', true ),
				'owner_answer'   => (string) get_post_meta( $id, 'sbgr_owner_answer', true ),
				'review_link'    => (string) get_post_meta( $id, 'sbgr_review_link', true ),
				'images'         => $images ? array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', $images ) ) ) : array(),
				'source'         => (string) get_post_meta( $id, 'sbgr_source', true ),
				'place_id'       => (string) get_post_meta( $id, 'sbgr_place_id', true ),
			);

			fwrite( $handle, ( $written ? ',' : '' ) . wp_json_encode( $record ) );
			$written++;
		}

		// Release the object cache between chunks.
		wp_cache_flush();
	}

	fwrite( $handle, ']}' );
	fclose( $handle );

	if ( $written ) {
		@rename( $tmp, $file );
		sbgr_update_data( array(
			'backup_count' => $written,
			'backup_date'  => time(),
		) );
	} else {
		@unlink( $tmp );
	}

	return $written;
}

// Manual backup button.
add_action( 'admin_post_sbgr_backup', 'sbgr_handle_backup' );
function sbgr_handle_backup() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		wp_die( 'This action must be submitted from the settings page.' );
	}

	check_admin_referer( 'sbgr_backup' );

	@set_time_limit( 0 );
	$n = sbgr_export_backup();

	wp_safe_redirect( add_query_arg(
		array( 'page' => 'sb-google-reviews-settings', 'sbgr_msg' => $n ? 'backup_ok' : 'backup_empty' ),
		admin_url( 'admin.php' )
	) );
	exit;
}

// ---------------------------------------------------------------
// Download the backup file
// ---------------------------------------------------------------
add_action( 'admin_post_sbgr_download_backup', 'sbgr_handle_download_backup' );
function sbgr_handle_download_backup() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	check_admin_referer( 'sbgr_download_backup' );

	$file = sbgr_backup_file();

	if ( ! $file ) {
		wp_die( 'There is no backup file to download yet.' );
	}

	$name = sanitize_title( sbgr_settings( 'business_name', 'google' ) ) . '-reviews-' . wp_date( 'Y-m-d' ) . '.json';

	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $name . '"' );
	header( 'Content-Length: ' . filesize( $file ) );

	while ( ob_get_level() ) {
		ob_end_clean();
	}

	readfile( $file );
	exit;
}

// ---------------------------------------------------------------
// Backup panel
// ---------------------------------------------------------------

// ---------------------------------------------------------------
// Downloading panel
// ---------------------------------------------------------------

// Let a stalled download be cleared rather than blocking for the full lock period.
add_action( 'admin_post_sbgr_cancel_fetch', 'sbgr_handle_cancel_fetch' );
function sbgr_handle_cancel_fetch() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	check_admin_referer( 'sbgr_cancel_fetch' );

	delete_option( 'sbgr_pending_fetch' );
	sbgr_release_lock();

	wp_safe_redirect( add_query_arg(
		array( 'page' => 'sb-google-reviews-settings' ),
		admin_url( 'admin.php' )
	) );
	exit;
}

// ---------------------------------------------------------------
/**
 * The business a review belongs to, from its Google link: the link carries the
 * business's CID as hex (0x0:0x446189721278ce35), matched to a connected one.
 */
function sbgr_place_from_link( $link, $fallback = '' ) {

	if ( ! $link || ! preg_match( '/!1s0x[0-9a-f]+:0x([0-9a-f]+)/i', (string) $link, $m ) ) {
		return $fallback;
	}

	$cid = sbgr_hex_to_dec( $m[1] );

	foreach ( sbgr_businesses() as $b ) {
		if ( ! empty( $b['cid'] ) && (string) $b['cid'] === $cid ) {
			return $b['place_id'];
		}
	}

	return $fallback;
}

/** Hex to a decimal string, exact for CIDs too big for a PHP integer. */
function sbgr_hex_to_dec( $hex ) {

	$dec = '0';

	foreach ( str_split( strtolower( ltrim( (string) $hex, '0' ) ) ) as $digit ) {
		$carry = (int) hexdec( $digit );
		$out   = '';

		for ( $i = strlen( $dec ) - 1; $i >= 0; $i-- ) {
			$n     = (int) $dec[ $i ] * 16 + $carry;
			$out   = ( $n % 10 ) . $out;
			$carry = intdiv( $n, 10 );
		}

		$dec = ltrim( ( $carry ? (string) $carry : '' ) . $out, '0' );
		$dec = '' === $dec ? '0' : $dec;
	}

	return $dec;
}

// Turn a decoded backup payload into a restore queue
// ---------------------------------------------------------------
function sbgr_stage_restore( $payload ) {

	// The file must be a backup written by this tool.
	if ( ! is_array( $payload ) || empty( $payload['format'] ) || ! isset( $payload['reviews'] ) || ! is_array( $payload['reviews'] ) ) {
		return new WP_Error( 'sbgr_bad_shape', 'That is not a reviews backup file.' );
	}

	$state   = isset( $payload['state'] ) && is_array( $payload['state'] ) ? $payload['state'] : array();
	$reviews = $payload['reviews'];

	if ( ! is_array( $reviews ) || ! $reviews ) {
		return new WP_Error( 'sbgr_bad_file', 'That file did not contain any reviews.' );
	}

	$first = reset( $reviews );

	if ( ! is_array( $first ) || ( ! isset( $first['author'] ) && ! isset( $first['review_id'] ) ) ) {
		return new WP_Error( 'sbgr_bad_shape', 'That file is not a reviews backup.' );
	}

	// Which business a review belongs to: the file says so (since 17 November 2026),
	// or its Google link names the business, or the file's own business, or the
	// only business connected. Without it a review counts for no business.
	$fallback = '';
	$known    = wp_list_pluck( sbgr_businesses(), 'place_id' );

	if ( ! empty( $payload['business']['place_id'] ) && in_array( $payload['business']['place_id'], $known, true ) ) {
		$fallback = $payload['business']['place_id'];
	} elseif ( 1 === count( $known ) ) {
		$fallback = $known[0];
	}

	$clean = array();

	foreach ( $reviews as $r ) {

		if ( ! is_array( $r ) ) {
			continue;
		}

		$pid = isset( $r['place_id'] ) ? sanitize_text_field( $r['place_id'] ) : '';

		if ( '' === $pid || ! in_array( $pid, $known, true ) ) {
			$pid = sbgr_place_from_link( isset( $r['review_link'] ) ? $r['review_link'] : '', $fallback );
		}

		$clean[] = array(
			'place_id'       => $pid,
			'review_id'      => isset( $r['review_id'] ) ? sanitize_text_field( $r['review_id'] ) : '',
			'author'         => isset( $r['author'] ) ? sanitize_text_field( $r['author'] ) : 'Anonymous',
			'text'           => isset( $r['text'] ) ? wp_kses_post( $r['text'] ) : '',
			'rating'         => isset( $r['rating'] ) ? (int) $r['rating'] : 0,
			'timestamp'      => isset( $r['timestamp'] ) ? (int) $r['timestamp'] : 0,
			'author_image'   => isset( $r['author_image'] ) ? esc_url_raw( $r['author_image'] ) : '',
			'author_url'     => isset( $r['author_url'] ) ? esc_url_raw( $r['author_url'] ) : '',
			'author_reviews' => isset( $r['author_reviews'] ) ? (int) $r['author_reviews'] : 0,
			'owner_answer'   => isset( $r['owner_answer'] ) ? sanitize_textarea_field( $r['owner_answer'] ) : '',
			'review_link'    => isset( $r['review_link'] ) ? esc_url_raw( $r['review_link'] ) : '',
			'images'         => isset( $r['images'] ) ? array_filter( array_map( 'esc_url_raw', (array) $r['images'] ) ) : array(),
			'source'         => isset( $r['source'] ) ? sanitize_key( $r['source'] ) : '',
		);
	}

	if ( ! $clean ) {
		return new WP_Error( 'sbgr_bad_file', 'That file did not contain any usable reviews.' );
	}

	$working = trailingslashit( sbgr_queue_dir() ) . 'queue-' . wp_generate_password( 12, false ) . '.json';

	if ( false === @file_put_contents( $working, wp_json_encode( $clean ) ) ) {
		return new WP_Error( 'sbgr_write', 'Could not write the queue file.' );
	}

	// Bring back the numbers and sync history the file was saved with.
	if ( $state ) {

		$allowed = array(
			'rating', 'reviews_total', 'reviews_link', 'write_review_link',
			'address', 'phone', 'website', 'last_sync', 'stats_checked',
			'newest_timestamp', 'last_cron', 'last_cron_new',
		);

		$changes = array();

		foreach ( $allowed as $key ) {
			if ( isset( $state[ $key ] ) ) {
				$changes[ $key ] = is_numeric( $state[ $key ] ) ? $state[ $key ] + 0 : sanitize_text_field( $state[ $key ] );
			}
		}

		if ( $changes ) {
			sbgr_update_data( $changes );
		}
	}

	set_transient( 'sbgr_sync_lock', time(), 30 * MINUTE_IN_SECONDS );

	sbgr_queue( array(
		'file'       => $working,
		'total'      => count( $clean ),
		'processed'  => 0,
		'imported'   => 0,
		'skipped'    => 0,
		'filtered'   => 0,
		'newest'     => (int) sbgr_data( 'newest_timestamp', 0 ),
		'started'    => time(),
		'is_restore' => 1,
	) );

	return count( $clean );
}

// Restore from an uploaded file.
add_action( 'admin_post_sbgr_restore_upload', 'sbgr_handle_restore_upload' );
function sbgr_handle_restore_upload() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		wp_die( 'This action must be submitted from the settings page.' );
	}

	check_admin_referer( 'sbgr_restore_upload' );

	$msg = 'restore_ok';

	if ( get_transient( 'sbgr_sync_lock' ) ) {
		$msg = 'sync_locked';
	} elseif ( empty( $_FILES['sbgr_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['sbgr_file']['tmp_name'] ) ) {
		set_transient( 'sbgr_upload_error_' . get_current_user_id(), 'No file arrived. It may have been larger than the server allows.', 120 );
		$msg = 'upload_failed';
	} elseif ( (int) $_FILES['sbgr_file']['size'] > 20 * MB_IN_BYTES ) {
		set_transient( 'sbgr_upload_error_' . get_current_user_id(), 'That file is over the 20 MB limit.', 120 );
		$msg = 'upload_failed';
	} else {

		$name = isset( $_FILES['sbgr_file']['name'] ) ? sanitize_file_name( $_FILES['sbgr_file']['name'] ) : '';

		if ( 'json' !== strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
			set_transient( 'sbgr_upload_error_' . get_current_user_id(), 'That file is not a .json file.', 120 );
			wp_safe_redirect( add_query_arg( array( 'page' => 'sb-google-reviews-settings', 'sbgr_msg' => 'upload_failed' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		$raw     = file_get_contents( $_FILES['sbgr_file']['tmp_name'] );
		$decoded = json_decode( $raw, true );
		$staged  = sbgr_stage_restore( $decoded );

		if ( is_wp_error( $staged ) ) {
			set_transient( 'sbgr_upload_error_' . get_current_user_id(), $staged->get_error_message(), 120 );
			$msg = 'upload_failed';
		}
	}

	wp_safe_redirect( add_query_arg(
		array( 'page' => 'sb-google-reviews-settings', 'sbgr_msg' => $msg ),
		admin_url( 'admin.php' )
	) );
	exit;
}

// ---------------------------------------------------------------
// Elementor dynamic tag for the review fields
// ---------------------------------------------------------------
