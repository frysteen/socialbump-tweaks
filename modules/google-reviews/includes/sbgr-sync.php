<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Syncing in the progress window (Sam, 17 November 2026): every Sync button
 * asks first, then the window runs the sync one Google request at a time
 * over admin-ajax, so it can show where it is up to, the time it is taking,
 * and a report at the end.
 *
 *   sbgr_sync_start  works out what to fetch and keeps it as the job
 *   sbgr_sync_step   one request: a batch of reviews (Most reviews per
 *                    request on Settings) for the business in hand, saved
 *                    straight away
 *   sbgr_sync_stop   Stop in the window: keeps what was saved
 *
 * Two kinds: new (anything newer than the newest review held for each
 * business) and all (every review, then anything Google no longer has goes
 * to the bin). Either for every business, or one from its card.
 *
 * A business's newest review is only moved on once all of it has been read,
 * so a sync that is stopped part way picks up the rest next time.
 */

if ( ! defined( 'SBGR_SYNC_JOB' ) ) {
	define( 'SBGR_SYNC_JOB', 'sbgr_sync_job' );
}

function sbgr_sync_fail( $message ) {
	wp_send_json_error( array( 'message' => $message ) );
}

function sbgr_sync_guard() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'You do not have permission to do that.' ), 403 );
	}

	check_ajax_referer( 'sbgr_sync_job' );
}

/** The batch size: Most reviews per request on Settings. */
function sbgr_sync_size() {
	return max( 10, min( 100, (int) sbgr_settings( 'sync_depth', 20 ) ) );
}

add_action( 'wp_ajax_sbgr_sync_start', 'sbgr_ajax_sync_start' );
function sbgr_ajax_sync_start() {
	sbgr_sync_guard();

	if ( '' === sbgr_Key::get() ) {
		sbgr_sync_fail( 'No Outscraper API key is saved. Add it on the Settings page.' );
	}

	$mode  = ( isset( $_POST['mode'] ) && 'all' === $_POST['mode'] ) ? 'all' : 'new';
	$place = isset( $_POST['place_id'] ) ? sanitize_text_field( wp_unslash( $_POST['place_id'] ) ) : '';
	$queue = sbgr_queue();

	if ( get_transient( 'sbgr_sync_lock' ) || ! empty( $queue['file'] ) || get_option( 'sbgr_pending_fetch' ) ) {
		sbgr_sync_fail( 'A sync is already running. Wait for it to finish before starting another.' );
	}

	// A job left behind by a window that was closed: its lock has run out, so start again.
	delete_option( SBGR_SYNC_JOB );

	$items = array();
	$total = 0;

	foreach ( sbgr_businesses() as $b ) {
		if ( '' !== $place && $b['place_id'] !== $place ) {
			continue;
		}

		$bd        = sbgr_business_data( $b['place_id'] );
		$on_google = isset( $bd['reviews_total'] ) ? (int) $bd['reviews_total'] : 0;
		$held      = sbgr_count_for_place( $b['place_id'] );

		// What to expect, for the bar: everything, or what Google has beyond what is held.
		$expect = 'all' === $mode ? $on_google : max( 0, $on_google - $held );

		$items[] = array(
			'pid'      => $b['place_id'],
			'name'     => $b['business_name'] ? $b['business_name'] : $b['place_id'],
			'cutoff'   => 'all' === $mode ? 0 : ( isset( $bd['newest_timestamp'] ) ? (int) $bd['newest_timestamp'] : 0 ),
			'target'   => $on_google,
			'expect'   => $expect,
			'cursor'   => '',
			'pages'    => 0,
			'read'     => 0,
			'imported' => 0,
			'updated'  => 0,
			'skipped'  => 0,
			'filtered' => 0,
			'business' => array(),
			'error'    => '',
			'done'     => false,
		);

		$total += $expect;
	}

	if ( ! $items ) {
		sbgr_sync_fail( '' !== $place ? 'That business is no longer connected.' : 'No business is connected yet. Add one on Businesses.' );
	}

	update_option(
		SBGR_SYNC_JOB,
		array(
			'mode'    => $mode,
			'size'    => sbgr_sync_size(),
			'items'   => $items,
			'index'   => 0,
			'seen'    => array(),
			'live'    => array(),
			'calls'   => 0,
			'started' => time(),
		),
		false
	);

	set_transient( 'sbgr_sync_lock', time(), 15 * MINUTE_IN_SECONDS );

	wp_send_json_success( array(
		'total'      => $total,
		'size'       => sbgr_sync_size(),
		'businesses' => wp_list_pluck( $items, 'name' ),
	) );
}

add_action( 'wp_ajax_sbgr_sync_step', 'sbgr_ajax_sync_step' );
function sbgr_ajax_sync_step() {
	sbgr_sync_guard();

	$job = get_option( SBGR_SYNC_JOB );

	if ( ! is_array( $job ) || empty( $job['items'] ) ) {
		sbgr_sync_fail( 'No sync is running. Start it again.' );
	}

	@set_time_limit( 0 );
	set_transient( 'sbgr_sync_lock', time(), 15 * MINUTE_IN_SECONDS );

	$i    = (int) $job['index'];
	$item = $job['items'][ $i ];
	$size = (int) $job['size'];

	$batch = sbgr_fetch_reviews( $size, (int) $item['cutoff'], (string) $item['cursor'], $item['pid'] );
	$job['calls']++;
	$item['pages']++;

	if ( is_wp_error( $batch ) ) {
		// Note it and move on to the next business, keeping what was saved.
		$item['error'] = $batch->get_error_message();
		$item['done']  = true;
	} else {
		$min   = (int) sbgr_settings( 'min_rating', 1 );
		$added = 0;

		wp_defer_term_counting( true );
		wp_suspend_cache_invalidation( true );

		foreach ( $batch['reviews'] as $r ) {
			$key = $r['review_id'] ? $r['review_id'] : $r['author'] . '|' . $r['timestamp'];

			if ( isset( $job['seen'][ $key ] ) ) {
				continue;
			}

			$job['seen'][ $key ] = 1;
			$added++;
			$item['read']++;

			if ( 'all' === $job['mode'] && ! empty( $r['review_id'] ) ) {
				$job['live'][ $item['pid'] ][ $r['review_id'] ] = 1;
			}

			if ( (int) $r['rating'] < $min ) {
				$item['filtered']++;
				continue;
			}

			// Set before the check too, so a held review missing its business gets it back.
			$r['place_id'] = $item['pid'];

			$exists = $r['review_id'] ? sbgr_existing_id( $r['review_id'] ) : sbgr_existing_by_author( $r['author'], $r['timestamp'] );

			if ( $exists ) {
				if ( sbgr_update_existing( $exists, $r ) ) {
					$item['updated']++;
				} else {
					$item['skipped']++;
				}

				continue;
			}

			if ( ! is_wp_error( sbgr_insert( $r ) ) ) {
				$item['imported']++;
			}
		}

		wp_defer_term_counting( false );
		wp_suspend_cache_invalidation( false );

		if ( ! empty( $batch['business']['name'] ) ) {
			$item['business'] = $batch['business'];
		}

		// This business is done when a batch comes back short or empty, there is
		// no next page, or a full read has everything Google says it has.
		$item['done'] = (int) $batch['returned'] < $size
			|| ! $added
			|| empty( $batch['cursor'] )
			|| ( 'all' === $job['mode'] && $item['target'] && $item['read'] >= $item['target'] );

		if ( ! $item['done'] ) {
			$item['cursor'] = $batch['cursor'];
		}
	}

	if ( $item['done'] ) {
		sbgr_sync_finish_business( $item );
		$job['index']++;
	}

	$job['items'][ $i ] = $item;

	if ( $job['index'] >= count( $job['items'] ) ) {
		wp_send_json_success( sbgr_sync_report( $job, false ) );
	}

	update_option( SBGR_SYNC_JOB, $job, false );

	$processed = 0;
	$total     = 0;

	// The bar: reviews read against what was expected, which grows if Google sends more.
	foreach ( $job['items'] as $one ) {
		$processed += (int) $one['read'];
		$total     += max( (int) $one['expect'], (int) $one['read'] );
	}

	$now = $job['items'][ $job['index'] ];

	wp_send_json_success( array(
		'done'      => false,
		'processed' => $processed,
		'total'     => $total,
		'business'  => $item['done'] ? $now['name'] : $item['name'],
		'page'      => $item['done'] ? 0 : (int) $item['pages'],
		'read'      => $item['done'] ? 0 : (int) $item['read'],
		'imported'  => array_sum( wp_list_pluck( $job['items'], 'imported' ) ),
		'skipped'   => array_sum( wp_list_pluck( $job['items'], 'skipped' ) ) + array_sum( wp_list_pluck( $job['items'], 'updated' ) ),
	) );
}

add_action( 'wp_ajax_sbgr_sync_stop', 'sbgr_ajax_sync_stop' );
function sbgr_ajax_sync_stop() {
	sbgr_sync_guard();

	$job = get_option( SBGR_SYNC_JOB );

	if ( ! is_array( $job ) ) {
		sbgr_release_lock();
		wp_send_json_success( array( 'done' => true, 'lines' => array(), 'stopped' => true ) );
	}

	wp_send_json_success( sbgr_sync_report( $job, true ) );
}

/** A business read to the end: its headline numbers and when it was synced. */
function sbgr_sync_finish_business( $item ) {
	$changes = array( 'last_sync' => time() );
	$b       = $item['business'];

	if ( '' !== $item['error'] ) {
		$changes = array( 'last_error' => $item['error'] );
	} elseif ( ! empty( $b['name'] ) ) {
		$changes = array_merge(
			$changes,
			array(
				'business_name' => $b['name'],
				'rating'        => $b['rating'],
				'reviews_total' => $b['reviews_total'],
				'stats_checked' => time(),
				'last_error'    => '',
				'fail_count'    => 0,
			)
		);

		foreach ( array( 'reviews_link', 'write_review_link', 'address', 'phone', 'website', 'category', 'business_status' ) as $key ) {
			if ( ! empty( $b[ $key ] ) ) {
				$changes[ $key ] = $b[ $key ];
			}
		}

		if ( isset( $b['verified'] ) ) {
			$changes['verified'] = (int) $b['verified'];
		}

		if ( ! empty( $b['per_score'] ) ) {
			$changes['reviews_per_score'] = $b['per_score'];
		}
	}

	sbgr_update_business_data( $item['pid'], $changes );
}

/**
 * The end of a job, finished or stopped: bin what Google has dropped (a full
 * read only), move each finished business's newest review on, refresh the
 * backup, let go of the lock, and the report for the window.
 */
function sbgr_sync_report( $job, $stopped ) {
	$binned = array();

	if ( ! $stopped && 'all' === $job['mode'] ) {
		$live = array();

		foreach ( $job['items'] as $item ) {
			// Only a business read cleanly and nearly in full, so a short read never bins good reviews.
			if ( $item['done'] && '' === $item['error'] && $item['read'] && $item['read'] >= 0.9 * $item['target'] && ! empty( $job['live'][ $item['pid'] ] ) ) {
				$live[ $item['pid'] ] = $job['live'][ $item['pid'] ];
			}
		}

		$binned = sbgr_bin_missing( $live );
	}

	// Newest review held, from what is stored, for the businesses read to the end.
	$finished = wp_list_pluck( array_filter( $job['items'], function ( $item ) {
		return $item['done'] && '' === $item['error'];
	} ), 'pid' );

	if ( $finished ) {
		$before = array();

		foreach ( $job['items'] as $item ) {
			if ( ! in_array( $item['pid'], $finished, true ) ) {
				$before[ $item['pid'] ] = sbgr_business_data( $item['pid'] );
			}
		}

		sbgr_refresh_newest();

		// A business stopped part way keeps its old marker, so the rest is fetched next time.
		foreach ( $before as $pid => $bd ) {
			sbgr_update_business_data( $pid, array( 'newest_timestamp' => isset( $bd['newest_timestamp'] ) ? (int) $bd['newest_timestamp'] : 0 ) );
		}
	}

	$imported = array_sum( wp_list_pluck( $job['items'], 'imported' ) );

	if ( $imported ) {
		sbgr_export_backup();
	}

	if ( ! $stopped ) {
		sbgr_update_data( array( 'last_sync' => time() ) );
	}

	delete_option( SBGR_SYNC_JOB );
	sbgr_release_lock();

	$lines = array();
	$many  = count( $job['items'] ) > 1;

	foreach ( $job['items'] as $item ) {
		if ( ! $item['pages'] ) {
			continue;
		}

		if ( '' !== $item['error'] ) {
			$lines[] = array( $item['name'], 'stopped: ' . $item['error'], true );
			continue;
		}

		// A new-only sync that found nothing newer: say so plainly rather than 0 read, 0 new.
		if ( 'new' === $job['mode'] && ! $item['read'] && $item['done'] ) {
			$lines[] = array( $many ? $item['name'] : 'Reviews', $item['cutoff'] ? 'nothing on Google newer than ' . wp_date( 'j M Y', (int) $item['cutoff'] ) : 'none on Google', false );
			continue;
		}

		$bits = array( $item['read'] . ' read', $item['imported'] . ' new' );

		if ( $item['updated'] ) {
			$bits[] = $item['updated'] . ' updated';
		}

		$bits[] = $item['skipped'] . ' already held';

		if ( $item['filtered'] ) {
			$bits[] = $item['filtered'] . ' below the lowest rating';
		}

		if ( ! $item['done'] ) {
			$bits[] = 'not finished';
		}

		$lines[] = array( $many ? $item['name'] : 'Reviews', implode( ', ', $bits ), false );
	}

	foreach ( $binned as $gone ) {
		$lines[] = array( 'Moved to the bin', $gone . ', gone from Google', false );
	}

	$lines[] = array( 'Google requests', (string) (int) $job['calls'], false );

	return array(
		'done'     => true,
		'stopped'  => $stopped,
		'imported' => $imported,
		'updated'  => array_sum( wp_list_pluck( $job['items'], 'updated' ) ),
		'binned'   => count( $binned ),
		'lines'    => $lines,
	);
}
