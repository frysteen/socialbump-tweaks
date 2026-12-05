<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Businesses and Settings pages, deletion checks, and the actions they post to.
 *
 * Ported from the WPCodeBox snippet SocialBUMP Google Reviews (36 on
 * epoxyflooringco.com.au), November 2026. Loaded by sbgr_Module::load().
 */

// ---------------------------------------------------------------
// Settings submenu
// ---------------------------------------------------------------

// ---------------------------------------------------------------
// Save handler
// ---------------------------------------------------------------
add_action( 'admin_post_sbgr_save_settings', 'sbgr_save_settings' );
function sbgr_save_settings() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to change these settings.' );
	}

	check_admin_referer( 'sbgr_save_settings' );

	$existing = sbgr_settings();

	$settings = array_merge( $existing, array(
		'frequency'    => isset( $_POST['frequency'] ) ? sanitize_text_field( wp_unslash( $_POST['frequency'] ) ) : 'daily',
		'ignore_empty' => isset( $_POST['ignore_empty'] ) ? 1 : 0,
		'min_rating'   => isset( $_POST['min_rating'] ) ? max( 1, min( 5, (int) $_POST['min_rating'] ) ) : 1,
		'display_rating' => isset( $_POST['display_rating'] ) ? max( 1, min( 5, (int) $_POST['display_rating'] ) ) : 5,
		'sync_depth'   => isset( $_POST['sync_depth'] ) ? max( 10, min( 500, (int) $_POST['sync_depth'] ) ) : 20,
	) );

	update_option( 'sbgr_settings', $settings, false );

	wp_safe_redirect( add_query_arg(
		array( 'page' => 'sb-google-reviews-settings', 'sbgr_msg' => 'saved' ),
		admin_url( 'admin.php' )
	) );
	exit;
}

// ---------------------------------------------------------------
// Settings page
// ---------------------------------------------------------------
// A shared confirmation dialog for anything that spends API calls.

// Which admin page an action should return to.
function sbgr_return_page() {

	$where = isset( $_POST['sbgr_return'] ) ? sanitize_key( wp_unslash( $_POST['sbgr_return'] ) ) : '';

	if ( ! $where && isset( $_GET['sbgr_return'] ) ) {
		$where = sanitize_key( wp_unslash( $_GET['sbgr_return'] ) );
	}

	return ( 'businesses' === $where ) ? 'sb-google-reviews-businesses' : 'sb-google-reviews-settings';
}

// The Business Information screen.

// Business Information, one box per connected Google business.


// ---------------------------------------------------------------
// Checking for reviews Google has removed
// ---------------------------------------------------------------

// Pull the live review ids for a business. $max_rating limits it to the low star bands.
function sbgr_live_ids( $place_id, $max_rating = 0 ) {

	$id = sbgr_identifier( $place_id );

	if ( ! $id ) {
		return new WP_Error( 'sbgr_no_business', 'That business is not connected.' );
	}

	$ids    = array();
	$calls  = 0;
	$cursor = '';

	$args = array(
		'query'        => $id,
		'limit'        => '1',
		'language'     => 'en',
		'region'       => 'AU',
		'async'        => 'false',
	);

	if ( $max_rating ) {
		$args['sort']         = 'lowest_rating';
		$args['cutoffRating'] = (string) $max_rating;
		$args['reviewsLimit'] = '100';
	} else {
		$args['reviewsLimit'] = '100';
	}

	for ( $page = 0; $page < 60; $page++ ) {

		$call = $args;

		if ( $cursor ) {
			$call['lastPaginationId'] = $cursor;
		}

		$body = sbgr_api_get( 'maps/reviews-v3', $call, 120 );
		$calls++;

		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$group = isset( $body['data'][0] ) ? $body['data'][0] : array();
		$place = ( isset( $group[0] ) && is_array( $group[0] ) ) ? $group[0] : $group;
		$rows  = isset( $place['reviews_data'] ) ? $place['reviews_data'] : array();
		$last  = '';

		foreach ( $rows as $r ) {

			if ( ! empty( $r['review_id'] ) ) {
				$ids[ $r['review_id'] ] = 1;
			}

			if ( ! empty( $r['review_pagination_id'] ) ) {
				$last = $r['review_pagination_id'];
			}
		}

		if ( count( $rows ) < 100 || ! $last ) {
			break;
		}

		$cursor = $last;
	}

	return array( 'ids' => $ids, 'calls' => $calls );
}

// Compare what we hold against what is live, and bin the ones that have gone.
function sbgr_reconcile( $place_id, $max_rating = 0, $trash = true ) {

	global $wpdb;

	$live = sbgr_live_ids( $place_id, $max_rating );

	if ( is_wp_error( $live ) ) {
		return $live;
	}

	$ids = $live['ids'];

	// A pull that came back empty is almost certainly a failure, not an empty business.
	if ( ! $ids ) {
		return new WP_Error( 'sbgr_empty', 'Google returned nothing, so nothing was binned.' );
	}

	$sql = "SELECT p.ID, p.post_title, rid.meta_value AS rid, rat.meta_value AS rating FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->postmeta} pl ON pl.post_id = p.ID AND pl.meta_key = 'sbgr_place_id' AND pl.meta_value = %s
		 INNER JOIN {$wpdb->postmeta} rid ON rid.post_id = p.ID AND rid.meta_key = 'sbgr_review_id' AND rid.meta_value <> ''
		 INNER JOIN {$wpdb->postmeta} rat ON rat.post_id = p.ID AND rat.meta_key = 'sbgr_rating'
		 WHERE p.post_type = 'sbgr_review' AND p.post_status = 'publish'";

	$params = array( $place_id );

	if ( $max_rating ) {
		$sql     .= ' AND CAST( rat.meta_value AS UNSIGNED ) <= %d';
		$params[] = (int) $max_rating;
	}

	$held = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

	$gone = array();

	foreach ( $held as $h ) {

		if ( isset( $ids[ $h['rid'] ] ) ) {
			continue;
		}

		$gone[] = array(
			'id'     => (int) $h['ID'],
			'author' => $h['post_title'],
			'rating' => (int) $h['rating'],
		);

		if ( $trash ) {
			wp_trash_post( (int) $h['ID'] );
		}
	}

	if ( $gone && $trash ) {
		sbgr_refresh_newest();
	}

	return array(
		'checked' => count( $held ),
		'live'    => count( $ids ),
		'gone'    => $gone,
		'calls'   => $live['calls'],
	);
}

// Bin held reviews that are missing from a full live list, keyed by place id.
function sbgr_bin_missing( $live_ids ) {

	global $wpdb;

	if ( ! is_array( $live_ids ) || ! $live_ids ) {
		return array();
	}

	$gone = array();

	foreach ( $live_ids as $pid => $ids ) {

		if ( ! is_array( $ids ) || ! $ids ) {
			continue;
		}

		$held = $wpdb->get_results( $wpdb->prepare(
			"SELECT p.ID, p.post_title, rid.meta_value AS rid, rat.meta_value AS rating FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} pl ON pl.post_id = p.ID AND pl.meta_key = 'sbgr_place_id' AND pl.meta_value = %s
			 INNER JOIN {$wpdb->postmeta} rid ON rid.post_id = p.ID AND rid.meta_key = 'sbgr_review_id' AND rid.meta_value <> ''
			 INNER JOIN {$wpdb->postmeta} rat ON rat.post_id = p.ID AND rat.meta_key = 'sbgr_rating'
			 WHERE p.post_type = 'sbgr_review' AND p.post_status = 'publish'",
			$pid
		), ARRAY_A );

		foreach ( $held as $h ) {

			if ( isset( $ids[ $h['rid'] ] ) ) {
				continue;
			}

			wp_trash_post( (int) $h['ID'] );

			$gone[] = $h['post_title'] . ' (' . (int) $h['rating'] . ' star)';
		}
	}

	return $gone;
}

// One page of a deletion check, called over and over by the browser.
add_action( 'wp_ajax_sbgr_check_step', 'sbgr_ajax_check_step' );
function sbgr_ajax_check_step() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Not allowed.' ) );
	}

	check_ajax_referer( 'sbgr_check_step' );

	$pid    = isset( $_POST['place_id'] ) ? sanitize_text_field( wp_unslash( $_POST['place_id'] ) ) : '';
	$scope  = isset( $_POST['scope'] ) ? sanitize_key( $_POST['scope'] ) : 'low';
	$cursor = isset( $_POST['cursor'] ) ? sanitize_text_field( wp_unslash( $_POST['cursor'] ) ) : '';
	$seen   = isset( $_POST['seen'] ) ? (int) $_POST['seen'] : 0;

	$key = 'sbgr_check_ids_' . get_current_user_id();

	if ( ! $cursor ) {
		delete_transient( $key );
	}

	$id = sbgr_identifier( $pid );

	if ( ! $id ) {
		wp_send_json_error( array( 'message' => 'That business is not connected.' ) );
	}

	$args = array(
		'query'        => $id,
		'limit'        => '1',
		'reviewsLimit' => '100',
		'language'     => 'en',
		'region'       => 'AU',
		'async'        => 'false',
	);

	if ( 'full' !== $scope ) {
		$args['sort']         = 'lowest_rating';
		$args['cutoffRating'] = '2';
	}

	if ( $cursor ) {
		$args['lastPaginationId'] = $cursor;
	}

	$body = sbgr_api_get( 'maps/reviews-v3', $args, 120 );

	if ( is_wp_error( $body ) ) {
		wp_send_json_error( array( 'message' => $body->get_error_message() ) );
	}

	$group = isset( $body['data'][0] ) ? $body['data'][0] : array();
	$place = ( isset( $group[0] ) && is_array( $group[0] ) ) ? $group[0] : $group;
	$rows  = isset( $place['reviews_data'] ) ? $place['reviews_data'] : array();
	$total = isset( $place['reviews'] ) ? (int) $place['reviews'] : 0;

	$ids  = get_transient( $key );
	$ids  = is_array( $ids ) ? $ids : array();
	$last = '';

	foreach ( $rows as $r ) {

		if ( ! empty( $r['review_id'] ) ) {
			$ids[ $r['review_id'] ] = 1;
		}

		if ( ! empty( $r['review_pagination_id'] ) ) {
			$last = $r['review_pagination_id'];
		}
	}

	set_transient( $key, $ids, HOUR_IN_SECONDS );

	$seen += count( $rows );
	$done = ( count( $rows ) < 100 || ! $last );

	if ( ! $done ) {

		wp_send_json_success( array(
			'done'   => false,
			'cursor' => $last,
			'seen'   => $seen,
			'total'  => ( 'full' === $scope ) ? $total : $seen,
			'stage'  => 'Reading reviews from Google',
		) );
	}

	// Everything is in, so compare and bin.
	if ( ! $ids ) {
		delete_transient( $key );
		wp_send_json_error( array( 'message' => 'Google returned nothing, so nothing was binned.' ) );
	}

	global $wpdb;

	$sql = "SELECT p.ID, p.post_title, rid.meta_value AS rid, rat.meta_value AS rating FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->postmeta} pl ON pl.post_id = p.ID AND pl.meta_key = 'sbgr_place_id' AND pl.meta_value = %s
		 INNER JOIN {$wpdb->postmeta} rid ON rid.post_id = p.ID AND rid.meta_key = 'sbgr_review_id' AND rid.meta_value <> ''
		 INNER JOIN {$wpdb->postmeta} rat ON rat.post_id = p.ID AND rat.meta_key = 'sbgr_rating'
		 WHERE p.post_type = 'sbgr_review' AND p.post_status = 'publish'";

	$params = array( $pid );

	if ( 'full' !== $scope ) {
		$sql     .= ' AND CAST( rat.meta_value AS UNSIGNED ) <= %d';
		$params[] = 2;
	}

	$held = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
	$gone = array();

	foreach ( $held as $h ) {

		if ( isset( $ids[ $h['rid'] ] ) ) {
			continue;
		}

		wp_trash_post( (int) $h['ID'] );

		$gone[] = $h['post_title'] . ' (' . (int) $h['rating'] . ' star)';
	}

	delete_transient( $key );

	if ( $gone ) {
		sbgr_refresh_newest();
	}

	wp_send_json_success( array(
		'done'    => true,
		'seen'    => $seen,
		'total'   => $seen,
		'checked' => count( $held ),
		'gone'    => $gone,
		'stage'   => 'Finished',
	) );
}

add_action( 'admin_post_sbgr_check_deleted', 'sbgr_handle_check_deleted' );
function sbgr_handle_check_deleted() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		wp_die( 'This action must be submitted from the settings page.' );
	}

	check_admin_referer( 'sbgr_check_deleted' );

	$pid  = isset( $_POST['place_id'] ) ? sanitize_text_field( wp_unslash( $_POST['place_id'] ) ) : '';
	$scope = isset( $_POST['scope'] ) ? sanitize_key( $_POST['scope'] ) : 'low';
	$max   = ( 'full' === $scope ) ? 0 : 2;

	$res = sbgr_reconcile( $pid, $max, true );

	if ( is_wp_error( $res ) ) {
		$msg = 'check_failed';
	} else {
		$msg = 'check_ok';
		set_transient( 'sbgr_check_result_' . get_current_user_id(), array(
			'checked' => (int) $res['checked'],
			'calls'   => (int) $res['calls'],
			'scope'   => $scope,
			'gone'    => $res['gone'],
		), 300 );
	}

	wp_safe_redirect( add_query_arg(
		array( 'page' => 'sb-google-reviews-businesses', 'sbgr_msg' => $msg ),
		admin_url( 'admin.php' )
	) );
	exit;
}

// Sync one business on its own.
add_action( 'admin_post_sbgr_sync_one', 'sbgr_handle_sync_one' );
function sbgr_handle_sync_one() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		wp_die( 'This action must be submitted from the settings page.' );
	}

	check_admin_referer( 'sbgr_sync_one' );

	$pid = isset( $_POST['place_id'] ) ? sanitize_text_field( wp_unslash( $_POST['place_id'] ) ) : '';

	$result = sbgr_run_sync( false, $pid );

	if ( is_wp_error( $result ) ) {
		$msg = ( 'sbgr_locked' === $result->get_error_code() ) ? 'sync_locked' : 'sync_failed';
	} else {
		$msg = 'sync_ok';
		sbgr_refresh_newest();
		set_transient( 'sbgr_sync_result_' . get_current_user_id(), array(
			'imported' => (int) $result['imported'],
			'skipped'  => (int) $result['skipped'],
			'filtered' => (int) $result['filtered'],
			'calls'    => (int) $result['calls'],
			'full'     => 0,
		), 300 );
	}

	wp_safe_redirect( add_query_arg(
		array( 'page' => 'sb-google-reviews-businesses', 'sbgr_msg' => $msg ),
		admin_url( 'admin.php' )
	) );
	exit;
}

