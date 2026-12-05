<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Outscraper: the HTTP helper, business lookup, stats, fetching, inserting and syncing reviews.
 *
 * Ported from the WPCodeBox snippet SocialBUMP Google Reviews (36 on
 * epoxyflooringco.com.au), November 2026. Loaded by sbgr_Module::load().
 */

// ---------------------------------------------------------------
// Outscraper HTTP helper
// ---------------------------------------------------------------
function sbgr_api_get( $endpoint, $args = array(), $timeout = 60 ) {

	$key = sbgr_Key::get();

	if ( '' === $key ) {
		return new WP_Error( 'sbgr_no_key', 'No Outscraper API key is saved. Add it on the Settings page.' );
	}

	$url = add_query_arg( array_map( 'rawurlencode', $args ), 'https://api.outscraper.cloud/' . ltrim( $endpoint, '/' ) );

	$response = wp_remote_get( $url, array(
		'timeout' => (int) $timeout,
		'headers' => array(
			'X-API-KEY' => $key,
			'Accept'    => 'application/json',
		),
	) );

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$status = wp_remote_retrieve_response_code( $response );
	$body   = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( 401 === $status || 403 === $status ) {
		return new WP_Error( 'sbgr_auth', 'The API key was rejected.' );
	}

	if ( 402 === $status ) {
		return new WP_Error( 'sbgr_billing', 'The review service reports a billing or quota problem on the account.' );
	}

	if ( $status < 200 || $status >= 300 ) {
		$message = is_array( $body ) && ! empty( $body['message'] ) ? $body['message'] : 'HTTP ' . $status;
		return new WP_Error( 'sbgr_http', 'The review service returned an error: ' . $message );
	}

	if ( ! is_array( $body ) ) {
		return new WP_Error( 'sbgr_parse', 'Could not read the response from the review service.' );
	}

	return $body;
}

// ---------------------------------------------------------------
// Business lookup
// ---------------------------------------------------------------
function sbgr_lookup_business( $query ) {

	$body = sbgr_api_get( 'maps/search-v3', array(
		'query'    => $query,
		'limit'    => '5',
		'language' => 'en',
		'region'   => 'AU',
		'async'    => 'false',
	) );

	if ( is_wp_error( $body ) ) {
		return $body;
	}

	$rows = array();

	if ( ! empty( $body['data'] ) && is_array( $body['data'] ) ) {
		foreach ( $body['data'] as $group ) {
			// search-v3 nests one array of places per query.
			$places = ( isset( $group[0] ) && is_array( $group[0] ) ) ? $group : array( $group );
			foreach ( $places as $place ) {
				if ( ! empty( $place['name'] ) ) {
					$rows[] = $place;
				}
			}
		}
	}

	return $rows;
}

// ---------------------------------------------------------------
// Add business: search Google in the popup, then add the ticked ones
// ---------------------------------------------------------------

/**
 * What a search result says about a business, in the shape the stored
 * business data uses. A search and a stats refresh call the same endpoint,
 * so both store the same fields.
 */
function sbgr_place_changes( $place ) {
	$changes = array(
		'business_name'     => isset( $place['name'] ) ? (string) $place['name'] : '',
		'rating'            => isset( $place['rating'] ) ? (float) $place['rating'] : 0,
		'reviews_total'     => isset( $place['reviews'] ) ? (int) $place['reviews'] : 0,
		'reviews_link'      => isset( $place['reviews_link'] ) ? sbgr_clean_reviews_link( $place['reviews_link'] ) : '',
		'write_review_link' => isset( $place['location_reviews_link'] ) ? (string) $place['location_reviews_link'] : '',
		'address'           => isset( $place['address'] ) ? (string) $place['address'] : '',
		'phone'             => isset( $place['phone'] ) ? (string) $place['phone'] : '',
		'website'           => isset( $place['website'] ) ? (string) $place['website'] : '',
		'category'          => isset( $place['category'] ) ? (string) $place['category'] : ( isset( $place['type'] ) ? (string) $place['type'] : '' ),
		'verified'          => ! empty( $place['verified'] ) ? 1 : 0,
		'business_status'   => isset( $place['business_status'] ) ? (string) $place['business_status'] : '',
		'last_error'        => '',
		'fail_count'        => 0,
		'stats_checked'     => time(),
	);

	// Only overwrite the star breakdown when Google actually sends one.
	if ( ! empty( $place['reviews_per_score'] ) && is_array( $place['reviews_per_score'] ) ) {
		$changes['reviews_per_score'] = array_map( 'intval', $place['reviews_per_score'] );
	}

	return $changes;
}

/**
 * The popup's search (admin-ajax). The results are kept for this user for
 * ten minutes, so adding takes only the ticked Place IDs and reads the rest
 * from what Google sent, not from the browser.
 */
add_action( 'wp_ajax_sbgr_lookup', 'sbgr_ajax_lookup' );
function sbgr_ajax_lookup() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'You do not have permission to do that.' ), 403 );
	}

	check_ajax_referer( 'sbgr_lookup' );

	$query = isset( $_POST['query'] ) ? sanitize_text_field( wp_unslash( $_POST['query'] ) ) : '';

	if ( '' === $query ) {
		wp_send_json_error( array( 'message' => 'Type a business name and suburb.' ) );
	}

	$results = sbgr_lookup_business( $query );

	if ( is_wp_error( $results ) ) {
		wp_send_json_error( array( 'message' => $results->get_error_message() ) );
	}

	$held = wp_list_pluck( sbgr_businesses(), 'place_id' );
	$keep = array();
	$out  = array();

	foreach ( $results as $place ) {
		$pid = isset( $place['place_id'] ) ? (string) $place['place_id'] : '';

		if ( '' === $pid || isset( $keep[ $pid ] ) ) {
			continue;
		}

		$keep[ $pid ] = $place;
		$out[]        = array(
			'place_id' => $pid,
			'name'     => (string) $place['name'],
			'address'  => isset( $place['address'] ) ? (string) $place['address'] : '',
			'category' => isset( $place['category'] ) ? (string) $place['category'] : ( isset( $place['type'] ) ? (string) $place['type'] : '' ),
			'rating'   => isset( $place['rating'] ) ? (float) $place['rating'] : 0,
			'reviews'  => isset( $place['reviews'] ) ? (int) $place['reviews'] : 0,
			'website'  => isset( $place['website'] ) ? preg_replace( '#^https?://#', '', untrailingslashit( (string) $place['website'] ) ) : '',
			'verified' => ! empty( $place['verified'] ),
			'added'    => in_array( $pid, $held, true ),
		);
	}

	set_transient( 'sbgr_lookup_results_' . get_current_user_id(), $keep, 10 * MINUTE_IN_SECONDS );

	wp_send_json_success( array( 'results' => $out ) );
}

/** Add one business from a search result, or update it if it is already here. */
function sbgr_add_business( $place ) {

	$pid  = isset( $place['place_id'] ) ? sanitize_text_field( (string) $place['place_id'] ) : '';
	$cid  = isset( $place['cid'] ) ? sanitize_text_field( (string) $place['cid'] ) : '';
	$name = isset( $place['name'] ) ? sanitize_text_field( (string) $place['name'] ) : '';

	if ( '' === $pid ) {
		return false;
	}

	$list  = sbgr_businesses();
	$found = false;

	foreach ( $list as $i => $b ) {
		if ( $b['place_id'] === $pid ) {
			$list[ $i ] = array( 'place_id' => $pid, 'cid' => $cid, 'business_name' => $name, 'slug' => $b['slug'] );
			$found      = true;
			break;
		}
	}

	if ( ! $found ) {
		$list[] = array( 'place_id' => $pid, 'cid' => $cid, 'business_name' => $name );
	}

	$settings               = sbgr_settings();
	$settings['businesses'] = $list;

	// Keep the original single business fields pointing at the first entry.
	$settings['place_id']      = $list[0]['place_id'];
	$settings['cid']           = $list[0]['cid'];
	$settings['business_name'] = $list[0]['business_name'];

	update_option( 'sbgr_settings', $settings, false );

	// What the search already told us, so the card is filled in straight away.
	sbgr_update_business_data( $pid, sbgr_place_changes( $place ) );

	return true;
}

/** The popup's Add button: the ticked Place IDs, read from the kept search results. */
add_action( 'admin_post_sbgr_add_businesses', 'sbgr_handle_add_businesses' );
function sbgr_handle_add_businesses() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	check_admin_referer( 'sbgr_add_businesses' );

	$key     = 'sbgr_lookup_results_' . get_current_user_id();
	$results = get_transient( $key );
	$picked  = isset( $_POST['place_ids'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['place_ids'] ) ) : array();
	$added   = 0;

	if ( is_array( $results ) ) {
		foreach ( $picked as $pid ) {
			if ( isset( $results[ $pid ] ) && sbgr_add_business( $results[ $pid ] ) ) {
				$added++;
			}
		}
	}

	delete_transient( $key );

	wp_safe_redirect( add_query_arg(
		array(
			'page'     => 'sb-google-reviews-businesses',
			'sbgr_msg' => $added ? 'added' : 'add_expired',
			'sbgr_n'   => $added,
		),
		admin_url( 'admin.php' )
	) );
	exit;
}

// ---------------------------------------------------------------
// Disconnect the current business
// ---------------------------------------------------------------
add_action( 'admin_post_sbgr_reset_business', 'sbgr_reset_business' );
function sbgr_reset_business() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	check_admin_referer( 'sbgr_reset_business' );

	$target = isset( $_POST['place_id'] ) ? sanitize_text_field( wp_unslash( $_POST['place_id'] ) ) : '';

	if ( ! $target && isset( $_GET['place_id'] ) ) {
		$target = sanitize_text_field( rawurldecode( wp_unslash( $_GET['place_id'] ) ) );
	}

	$wipe    = ! empty( $_POST['delete_reviews'] );
	$backed  = false;
	$deleted = 0;
	$name    = $target ? sbgr_business_name( $target ) : '';

	// The modal recommends a backup first, ticked by default.
	if ( $target && ! empty( $_POST['backup'] ) ) {
		$backed = sbgr_export_backup() > 0;
	}

	if ( $target && $wipe ) {

		global $wpdb;

		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'sbgr_place_id' WHERE p.post_type = 'sbgr_review' AND m.meta_value = %s",
			$target
		) );

		foreach ( $ids as $id ) {
			if ( wp_delete_post( (int) $id, true ) ) {
				$deleted++;
			}
		}
	}

	$list = sbgr_businesses();
	$keep = array();

	foreach ( $list as $b ) {
		if ( $target && $b['place_id'] !== $target ) {
			$keep[] = $b;
		}
	}

	$settings               = sbgr_settings();
	$settings['businesses'] = $keep;

	if ( $keep ) {
		$settings['place_id']      = $keep[0]['place_id'];
		$settings['cid']           = $keep[0]['cid'];
		$settings['business_name'] = $keep[0]['business_name'];
	} else {
		$settings['place_id']      = '';
		$settings['cid']           = '';
		$settings['business_name'] = '';
	}

	update_option( 'sbgr_settings', $settings, false );

	// Drop the stored stats for the business that was removed. Reviews stay.
	$data = sbgr_data();

	if ( $target && isset( $data['businesses'][ $target ] ) ) {
		unset( $data['businesses'][ $target ] );
		update_option( 'sbgr_data', $data, false );
	}

	if ( $keep ) {
		sbgr_recalc_totals();
	} else {
		sbgr_update_data( array(
			'business_name'     => '',
			'rating'            => 0,
			'reviews_total'     => 0,
			'reviews_per_score' => array(),
			'reviews_link'      => '',
			'address'           => '',
			'last_error'        => '',
		) );
	}

	delete_transient( 'sbgr_lookup_results_' . get_current_user_id() );
	delete_transient( 'sbgr_lookup_query_' . get_current_user_id() );

	wp_safe_redirect( add_query_arg(
		array( 'page' => 'sb-google-reviews-businesses', 'sbgr_msg' => 'biz_removed', 'sbgr_n' => $deleted, 'sbgr_b' => $backed ? 1 : 0, 'sbgr_name' => rawurlencode( $name ) ),
		admin_url( 'admin.php' )
	) );
	exit;
}

/** Change a business's short name, from its card. */
add_action( 'admin_post_sbgr_business_slug', 'sbgr_save_business_slug' );
function sbgr_save_business_slug() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	check_admin_referer( 'sbgr_business_slug' );

	$target = isset( $_POST['place_id'] ) ? sanitize_text_field( wp_unslash( $_POST['place_id'] ) ) : '';
	$slug   = isset( $_POST['slug'] ) ? sanitize_title( wp_unslash( $_POST['slug'] ) ) : '';
	$list   = sbgr_businesses();
	$msg    = 'slug_saved';

	if ( '' === $slug ) {
		$msg = 'slug_empty';
	}

	foreach ( $list as $b ) {
		if ( 'slug_saved' === $msg && $b['place_id'] !== $target && ( $b['slug'] === $slug || strtolower( $b['place_id'] ) === $slug ) ) {
			$msg = 'slug_taken';
		}
	}

	if ( 'slug_saved' === $msg ) {
		$settings = (array) get_option( 'sbgr_settings', array() );

		foreach ( (array) ( $settings['businesses'] ?? array() ) as $k => $rb ) {
			if ( isset( $rb['place_id'] ) && $rb['place_id'] === $target ) {
				$settings['businesses'][ $k ]['slug'] = $slug;
			}
		}

		update_option( 'sbgr_settings', $settings, false );
	}

	wp_safe_redirect( add_query_arg(
		array( 'page' => 'sb-google-reviews-businesses', 'sbgr_msg' => $msg ),
		admin_url( 'admin.php' )
	) );
	exit;
}

/**
 * Delete all reviews for one business (its card's Actions), keeping the
 * business connected. Backs up every review first when the box is ticked.
 */
add_action( 'admin_post_sbgr_delete_reviews', 'sbgr_delete_business_reviews' );
function sbgr_delete_business_reviews() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	check_admin_referer( 'sbgr_delete_reviews' );

	global $wpdb;

	$target  = isset( $_POST['place_id'] ) ? sanitize_text_field( wp_unslash( $_POST['place_id'] ) ) : '';
	$backed  = false;
	$deleted = 0;

	if ( $target && ! empty( $_POST['backup'] ) ) {
		$backed = sbgr_export_backup() > 0;
	}

	if ( $target ) {
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'sbgr_place_id' WHERE p.post_type = 'sbgr_review' AND m.meta_value = %s",
			$target
		) );

		foreach ( $ids as $id ) {
			if ( wp_delete_post( (int) $id, true ) ) {
				$deleted++;
			}
		}

		// Its newest review is gone too, so the next Sync reviews reads them all again.
		sbgr_refresh_newest();
	}

	wp_safe_redirect( add_query_arg(
		array( 'page' => 'sb-google-reviews-businesses', 'sbgr_msg' => 'reviews_deleted', 'sbgr_n' => $deleted, 'sbgr_b' => $backed ? 1 : 0, 'sbgr_name' => rawurlencode( sbgr_business_name( $target ) ) ),
		admin_url( 'admin.php' )
	) );
	exit;
}

// ---------------------------------------------------------------
// Which identifier to query with
// ---------------------------------------------------------------
function sbgr_identifier( $place_id = '' ) {

	if ( $place_id ) {
		foreach ( sbgr_businesses() as $b ) {
			if ( $b['place_id'] === $place_id ) {
				return $b['cid'] ? $b['cid'] : $b['place_id'];
			}
		}
		return $place_id;
	}

	$s = sbgr_settings();
	if ( ! empty( $s['cid'] ) ) { return $s['cid']; }
	if ( ! empty( $s['place_id'] ) ) { return $s['place_id']; }
	return '';
}

// ---------------------------------------------------------------
// Refresh the headline numbers only
// ---------------------------------------------------------------
function sbgr_fetch_stats( $place_id = '' ) {

	if ( ! $place_id ) {
		$first    = sbgr_businesses();
		$place_id = $first ? $first[0]['place_id'] : '';
	}

	$id = sbgr_identifier( $place_id );

	if ( ! $id ) {
		return new WP_Error( 'sbgr_no_business', 'No business is connected yet.' );
	}

	$body = sbgr_api_get( 'maps/search-v3', array(
		'query'    => $id,
		'limit'    => '1',
		'language' => 'en',
		'region'   => 'AU',
		'async'    => 'false',
	) );

	if ( is_wp_error( $body ) ) {
		sbgr_record_failure( $body->get_error_message() );
		return $body;
	}

	$place = null;
	if ( ! empty( $body['data'][0] ) ) {
		$group = $body['data'][0];
		$place = ( isset( $group[0] ) && is_array( $group[0] ) ) ? $group[0] : $group;
	}

	if ( empty( $place['name'] ) ) {
		$msg = 'Google returned nothing for that business. It may have been removed or merged.';
		sbgr_record_failure( $msg );
		return new WP_Error( 'sbgr_no_place', $msg );
	}

	$changes = sbgr_place_changes( $place );

	if ( $place_id ) {
		sbgr_update_business_data( $place_id, $changes );
	} else {
		sbgr_update_data( $changes );
	}

	return $changes;
}

// ---------------------------------------------------------------
// Record a failure so it surfaces in the admin
// ---------------------------------------------------------------
function sbgr_record_failure( $message ) {
	$data = sbgr_data();
	sbgr_update_data( array(
		'last_error' => $message,
		'fail_count' => (int) $data['fail_count'] + 1,
	) );
}

// ---------------------------------------------------------------
// Refresh stats button
// ---------------------------------------------------------------
add_action( 'admin_post_sbgr_refresh_stats', 'sbgr_handle_refresh_stats' );
function sbgr_handle_refresh_stats() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		wp_die( 'This action must be submitted from the settings page.' );
	}

	check_admin_referer( 'sbgr_refresh_stats' );

	$one = isset( $_POST['place_id'] ) ? sanitize_text_field( wp_unslash( $_POST['place_id'] ) ) : '';
	$failed = 0;
	$ran    = 0;

	foreach ( sbgr_businesses() as $b ) {

		if ( $one && $b['place_id'] !== $one ) {
			continue;
		}

		$ran++;

		if ( is_wp_error( sbgr_fetch_stats( $b['place_id'] ) ) ) {
			$failed++;
		}
	}

	$msg = ( $ran && $failed === $ran ) ? 'stats_failed' : 'stats_ok';

	wp_safe_redirect( add_query_arg(
		array( 'page' => sbgr_return_page(), 'sbgr_msg' => $msg ),
		admin_url( 'admin.php' )
	) );
	exit;
}

// ---------------------------------------------------------------
// Turn one raw Outscraper review into our shape
// ---------------------------------------------------------------
function sbgr_normalise( $raw ) {

	$text = isset( $raw['review_text'] ) ? (string) $raw['review_text'] : '';

	// Google sends literal <br> tags and HTML entities.
	$text = str_ireplace( array( '<br>', '<br/>', '<br />' ), "\n", $text );
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = trim( wp_strip_all_tags( $text ) );

	$answer = isset( $raw['owner_answer'] ) ? (string) $raw['owner_answer'] : '';
	$answer = html_entity_decode( $answer, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$answer = trim( wp_strip_all_tags( $answer ) );

	// Photos attached to the review can arrive as one URL or a list.
	$images = array();
	if ( ! empty( $raw['review_img_urls'] ) ) {
		$images = (array) $raw['review_img_urls'];
	} elseif ( ! empty( $raw['review_img_url'] ) ) {
		$images = array( $raw['review_img_url'] );
	}
	$images = array_filter( array_map( 'esc_url_raw', $images ) );

	return array(
		'review_id'      => isset( $raw['review_id'] ) ? sanitize_text_field( $raw['review_id'] ) : '',
		'author'         => isset( $raw['author_title'] ) ? sanitize_text_field( $raw['author_title'] ) : 'Anonymous',
		'text'           => $text,
		'rating'         => isset( $raw['review_rating'] ) ? (int) $raw['review_rating'] : 0,
		'timestamp'      => isset( $raw['review_timestamp'] ) ? (int) $raw['review_timestamp'] : 0,
		'author_image'   => isset( $raw['author_image'] ) ? esc_url_raw( $raw['author_image'] ) : '',
		'author_url'     => isset( $raw['author_link'] ) ? esc_url_raw( $raw['author_link'] ) : '',
		'author_reviews' => isset( $raw['author_reviews_count'] ) ? (int) $raw['author_reviews_count'] : 0,
		'owner_answer'   => $answer,
		'review_link'    => isset( $raw['review_link'] ) ? esc_url_raw( $raw['review_link'] ) : '',
		'images'         => $images,
	);
}

// ---------------------------------------------------------------
// Fetch a batch of reviews, newest first
// ---------------------------------------------------------------
function sbgr_fetch_reviews( $limit = null, $cutoff = 0, $cursor = '', $place_id = '' ) {

	$s  = sbgr_settings();
	$id = sbgr_identifier( $place_id );

	if ( ! $id ) {
		return new WP_Error( 'sbgr_no_business', 'No business is connected yet.' );
	}

	$limit = $limit ? (int) $limit : (int) $s['sync_depth'];

	$args = array(
		'query'        => $id,
		'reviewsLimit' => (string) $limit,
		'limit'        => '1',
		'sort'         => 'newest',
		'language'     => 'en',
		'region'       => 'AU',
		'async'        => 'false',
	);

	if ( $cutoff > 0 ) {
		$args['cutoff'] = (string) $cutoff;
	}

	// Cursor from the previous page, so Google carries on where it left off.
	if ( $cursor ) {
		$args['lastPaginationId'] = $cursor;
	}

	if ( ! empty( $s['ignore_empty'] ) ) {
		$args['ignoreEmpty'] = 'true';
	}

	// Bigger pulls take longer, so give the request room.
	$timeout = min( 280, max( 60, 45 + (int) ( $limit * 0.6 ) ) );

	$body = sbgr_api_get( 'maps/reviews-v3', $args, $timeout );

	if ( is_wp_error( $body ) ) {
		sbgr_record_failure( $body->get_error_message() );
		return $body;
	}

	$place = null;
	if ( ! empty( $body['data'][0] ) ) {
		$group = $body['data'][0];
		$place = ( isset( $group[0] ) && is_array( $group[0] ) ) ? $group[0] : $group;
	}

	if ( ! is_array( $place ) ) {
		$msg = 'No data came back for that business.';
		sbgr_record_failure( $msg );
		return new WP_Error( 'sbgr_no_place', $msg );
	}

	$reviews = array();
	$next_cursor = '';

	if ( ! empty( $place['reviews_data'] ) && is_array( $place['reviews_data'] ) ) {
		foreach ( $place['reviews_data'] as $raw ) {
			$reviews[] = sbgr_normalise( $raw );

			if ( ! empty( $raw['review_pagination_id'] ) ) {
				$next_cursor = $raw['review_pagination_id'];
			}
		}
	}

	return array(
		'reviews'   => $reviews,
		'requested' => $limit,
		'cursor'    => $next_cursor,
		'returned'  => count( $reviews ),
		'business'  => array(
			'name'              => isset( $place['name'] ) ? $place['name'] : '',
			'rating'            => isset( $place['rating'] ) ? (float) $place['rating'] : 0,
			'reviews_total'     => isset( $place['reviews'] ) ? (int) $place['reviews'] : 0,
			'per_score'         => ( ! empty( $place['reviews_per_score'] ) && is_array( $place['reviews_per_score'] ) ) ? array_map( 'intval', $place['reviews_per_score'] ) : array(),
			'reviews_link'      => isset( $place['reviews_link'] ) ? sbgr_clean_reviews_link( $place['reviews_link'] ) : '',
			'write_review_link' => isset( $place['location_reviews_link'] ) ? $place['location_reviews_link'] : '',
			'address'           => isset( $place['address'] ) ? $place['address'] : '',
			'phone'             => isset( $place['phone'] ) ? $place['phone'] : '',
			'website'           => isset( $place['website'] ) ? $place['website'] : '',
			'category'          => isset( $place['category'] ) ? $place['category'] : '',
			'verified'          => ! empty( $place['verified'] ) ? 1 : 0,
			'business_status'   => isset( $place['business_status'] ) ? $place['business_status'] : '',
		),
	);
}

// ---------------------------------------------------------------
// Is this review already stored?
// ---------------------------------------------------------------
// Refresh a review we already hold. Returns true when something actually changed.
function sbgr_update_existing( $post_id, $r ) {

	$post_id = (int) $post_id;
	$changed = false;

	$post = get_post( $post_id );

	if ( ! $post ) {
		return false;
	}

	$fields = array();

	if ( isset( $r['text'] ) && $r['text'] !== $post->post_content ) {
		$fields['post_content'] = $r['text'];
	}

	if ( ! empty( $r['author'] ) && $r['author'] !== $post->post_title ) {
		$fields['post_title'] = $r['author'];
	}

	if ( $fields ) {
		$fields['ID'] = $post_id;
		wp_update_post( $fields );
		$changed = true;
	}

	$meta = array(
		'sbgr_rating'         => isset( $r['rating'] ) ? $r['rating'] : '',
		'sbgr_author_image'   => isset( $r['author_image'] ) ? $r['author_image'] : '',
		'sbgr_author_url'     => isset( $r['author_url'] ) ? $r['author_url'] : '',
		'sbgr_author_reviews' => isset( $r['author_reviews'] ) ? $r['author_reviews'] : '',
		'sbgr_owner_answer'   => isset( $r['owner_answer'] ) ? $r['owner_answer'] : '',
		'sbgr_review_link'    => isset( $r['review_link'] ) ? $r['review_link'] : '',
		'sbgr_review_images'  => isset( $r['images'] ) ? implode( "\n", (array) $r['images'] ) : '',
	);

	if ( ! empty( $r['place_id'] ) ) {
		$meta['sbgr_place_id'] = $r['place_id'];
	}

	foreach ( $meta as $key => $value ) {

		$current = get_post_meta( $post_id, $key, true );

		// Nothing stored and 0 or nothing from Google are the same, so an
		// unchanged review isn't rewritten (and counted as updated) every sync.
		if ( (string) $current === (string) $value || ( '' === (string) $current && in_array( (string) $value, array( '', '0' ), true ) ) ) {
			continue;
		}

		update_post_meta( $post_id, $key, $value );
		$changed = true;
	}

	if ( isset( $r['rating'] ) ) {
		wp_set_object_terms( $post_id, (string) (int) $r['rating'], 'sbgr_rating', false );
	}

	return $changed;
}

function sbgr_existing_id( $review_id ) {

	if ( ! $review_id ) {
		return 0;
	}

	global $wpdb;

	return (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT p.ID FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'sbgr_review_id'
		 WHERE p.post_type = 'sbgr_review' AND p.post_status != 'trash' AND m.meta_value = %s
		 LIMIT 1",
		$review_id
	) );
}

// ---------------------------------------------------------------
// Preview button
// ---------------------------------------------------------------
add_action( 'admin_post_sbgr_preview', 'sbgr_handle_preview' );
function sbgr_handle_preview() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		wp_die( 'This action must be submitted from the settings page.' );
	}

	check_admin_referer( 'sbgr_preview' );

	$count = isset( $_POST['sbgr_count'] ) ? (int) $_POST['sbgr_count'] : 10;
	$count = max( 1, min( 100, $count ) );

	update_option( 'sbgr_preview_count', $count, false );

	$result = sbgr_fetch_reviews( $count );
	$uid    = get_current_user_id();

	if ( is_wp_error( $result ) ) {
		set_transient( 'sbgr_preview_error_' . $uid, $result->get_error_message(), 300 );
	} else {
		set_transient( 'sbgr_preview_' . $uid, $result, 900 );
	}

	wp_safe_redirect( add_query_arg(
		array( 'page' => 'sb-google-reviews-settings' ),
		admin_url( 'admin.php' )
	) . '#sbgr-preview' );
	exit;
}

/**
 * Test fetch from the progress window (admin.js): the same fetch as the form
 * above, kept for the results table the same way, answered with a summary
 * for the window's report.
 */
add_action( 'wp_ajax_sbgr_preview', 'sbgr_ajax_preview' );
function sbgr_ajax_preview() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'You do not have permission to do that.' ), 403 );
	}

	check_ajax_referer( 'sbgr_preview' );

	$count = isset( $_POST['sbgr_count'] ) ? (int) $_POST['sbgr_count'] : 10;
	$count = max( 1, min( 100, $count ) );

	update_option( 'sbgr_preview_count', $count, false );

	$uid    = get_current_user_id();
	$result = sbgr_fetch_reviews( $count );

	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}

	set_transient( 'sbgr_preview_' . $uid, $result, 900 );
	delete_transient( 'sbgr_preview_error_' . $uid );

	$reviews = isset( $result['reviews'] ) && is_array( $result['reviews'] ) ? $result['reviews'] : array();
	$new     = 0;
	$reply   = 0;
	$words   = 0;
	$stars   = array( '5' => 0, '4' => 0, '3' => 0, '2' => 0, '1' => 0 );

	foreach ( $reviews as $r ) {
		if ( ! sbgr_existing_id( $r['review_id'] ) ) {
			$new++;
		}

		if ( ! empty( $r['owner_answer'] ) ) {
			$reply++;
		}

		if ( '' !== trim( (string) $r['text'] ) ) {
			$words++;
		}

		$n = (string) (int) $r['rating'];

		if ( isset( $stars[ $n ] ) ) {
			$stars[ $n ]++;
		}
	}

	wp_send_json_success( array(
		'requested'   => isset( $result['requested'] ) ? (int) $result['requested'] : $count,
		'returned'    => isset( $result['returned'] ) ? (int) $result['returned'] : count( $reviews ),
		'new'         => $new,
		'held'        => count( $reviews ) - $new,
		'reply'       => $reply,
		'rating_only' => count( $reviews ) - $words,
		'stars'       => $stars,
	) );
}

add_action( 'admin_post_sbgr_clear_preview', 'sbgr_clear_preview' );
function sbgr_clear_preview() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		wp_die( 'This action must be submitted from the settings page.' );
	}

	check_admin_referer( 'sbgr_clear_preview' );
	delete_transient( 'sbgr_preview_' . get_current_user_id() );

	wp_safe_redirect( add_query_arg(
		array( 'page' => 'sb-google-reviews-settings' ),
		admin_url( 'admin.php' )
	) );
	exit;
}

// ---------------------------------------------------------------
// Preview panel
// ---------------------------------------------------------------

// ---------------------------------------------------------------
// Save one normalised review as a post
// ---------------------------------------------------------------
function sbgr_insert( $r ) {

	$post_id = wp_insert_post( array(
		'post_type'     => 'sbgr_review',
		'post_status'   => 'publish',
		'post_title'    => $r['author'],
		'post_content'  => $r['text'],
		'post_date'     => $r['timestamp'] ? wp_date( 'Y-m-d H:i:s', $r['timestamp'] ) : current_time( 'mysql' ),
		'post_date_gmt' => $r['timestamp'] ? gmdate( 'Y-m-d H:i:s', $r['timestamp'] ) : current_time( 'mysql', 1 ),
	), true );

	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	$meta = array(
		'sbgr_review_id'      => $r['review_id'],
		'sbgr_rating'         => $r['rating'],
		'sbgr_timestamp'      => $r['timestamp'],
		'sbgr_author_image'   => $r['author_image'],
		'sbgr_author_url'     => $r['author_url'],
		'sbgr_author_reviews' => $r['author_reviews'],
		'sbgr_owner_answer'   => $r['owner_answer'],
		'sbgr_review_link'    => $r['review_link'],
		'sbgr_review_images'  => implode( "\n", $r['images'] ),
		'sbgr_source'         => ! empty( $r['source'] ) ? $r['source'] : 'outscraper',
		'sbgr_place_id'       => ! empty( $r['place_id'] ) ? $r['place_id'] : '',
	);

	foreach ( $meta as $key => $value ) {
		if ( '' !== $value && 0 !== $value ) {
			update_post_meta( $post_id, $key, $value );
		}
	}

	if ( $r['rating'] >= 1 && $r['rating'] <= 5 ) {
		wp_set_object_terms( $post_id, (string) $r['rating'], 'sbgr_rating', false );
	}

	return $post_id;
}

// ---------------------------------------------------------------
// The sync itself
// ---------------------------------------------------------------
function sbgr_run_sync( $full = false, $place_id = '' ) {

	// Only one sync at a time. Guards against double submissions and prefetching.
	if ( get_transient( 'sbgr_sync_lock' ) ) {
		return new WP_Error( 'sbgr_locked', 'A sync is already running. Wait for it to finish before starting another.' );
	}

	set_transient( 'sbgr_sync_lock', time(), 15 * MINUTE_IN_SECONDS );

	// Bulk inserts are much faster without per-post cache churn.
	wp_defer_term_counting( true );
	wp_suspend_cache_invalidation( true );

	$s = sbgr_settings();

	if ( ! $place_id ) {
		$first    = sbgr_businesses();
		$place_id = $first ? $first[0]['place_id'] : '';
	}

	$data  = $place_id ? sbgr_business_data( $place_id ) : sbgr_data();
	$limit = (int) $s['sync_depth'];

	$imported = 0;
	$skipped  = 0;
	$filtered = 0;
	$calls    = 0;
	$newest   = isset( $data['newest_timestamp'] ) ? (int) $data['newest_timestamp'] : 0;
	$business = array();
	$seen     = array();
	$live_total = 0;

	$page_size = $full ? 100 : max( 10, (int) $s['sync_depth'] );
	$cutoff    = $full ? 0 : $newest;
	$cursor    = '';

	if ( $full ) {

		$stats = sbgr_fetch_stats( $place_id );
		$calls++;

		if ( ! is_wp_error( $stats ) && ! empty( $stats['reviews_total'] ) ) {
			$live_total = (int) $stats['reviews_total'];
		}
	}

	// Walk pages with the cursor until one comes back short.
	for ( $page = 0; $page < 60; $page++ ) {

		$batch = sbgr_fetch_reviews( $page_size, $cutoff, $cursor, $place_id );
		$calls++;

		if ( is_wp_error( $batch ) ) {

			if ( $imported ) {
				break; // keep what we already saved
			}

			sbgr_release_lock();
			return $batch;
		}

		$business = $batch['business'];
		$added    = 0;

		foreach ( $batch['reviews'] as $r ) {

			$key = $r['review_id'] ? $r['review_id'] : $r['author'] . '|' . $r['timestamp'];

			if ( isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = 1;
			$added++;

			if ( $r['rating'] < (int) $s['min_rating'] ) {
				$filtered++;
				continue;
			}

			$exists = $r['review_id']
				? sbgr_existing_id( $r['review_id'] )
				: sbgr_existing_by_author( $r['author'], $r['timestamp'] );

			if ( $exists ) {
				$skipped++;
				continue;
			}

			$r['place_id'] = $place_id;

			$inserted = sbgr_insert( $r );

			if ( ! is_wp_error( $inserted ) ) {
				$imported++;

				if ( $r['timestamp'] > $newest ) {
					$newest = $r['timestamp'];
				}
			}
		}

		if ( (int) $batch['returned'] < $page_size || ! $added ) {
			break;
		}

		if ( $live_total && count( $seen ) >= $live_total ) {
			break;
		}

		if ( empty( $batch['cursor'] ) ) {
			break;
		}

		$cursor = $batch['cursor'];
	}
	$changes = array(
		'last_sync'        => time(),
		'newest_timestamp' => $newest,
		'last_error'       => '',
		'fail_count'       => 0,
		'stats_checked'    => time(),
	);

	if ( ! empty( $business['name'] ) ) {
		$changes['business_name'] = $business['name'];
		$changes['rating']        = $business['rating'];
		$changes['reviews_total'] = $business['reviews_total'];
		if ( ! empty( $business['per_score'] ) ) {
			$changes['reviews_per_score'] = $business['per_score'];
		}
		if ( ! empty( $business['reviews_link'] ) ) {
			$changes['reviews_link'] = sbgr_clean_reviews_link( $business['reviews_link'] );
		}
	}

	if ( $place_id ) {
		sbgr_update_business_data( $place_id, $changes );
	} else {
		sbgr_update_data( $changes );
	}

	if ( $imported ) {
		sbgr_export_backup();
	}

	sbgr_release_lock();

	return array(
		'imported' => $imported,
		'skipped'  => $skipped,
		'filtered' => $filtered,
		'calls'    => $calls,
		'full'     => $full,
		'asked'    => $limit,
		'total'    => $live_total,
	);
}

// ---------------------------------------------------------------
// Sync handlers
// ---------------------------------------------------------------
add_action( 'admin_post_sbgr_sync', 'sbgr_handle_sync' );
function sbgr_handle_sync() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You do not have permission to do that.' );
	}

	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		wp_die( 'This action must be submitted from the settings page.' );
	}

	check_admin_referer( 'sbgr_sync' );

	$msg = 'fetching';

	if ( get_transient( 'sbgr_sync_lock' ) ) {
		$msg = 'sync_locked';
	} else {
		set_transient( 'sbgr_sync_lock', time(), 30 * MINUTE_IN_SECONDS );
		update_option( 'sbgr_pending_fetch', 'incremental', false );
	}

	wp_safe_redirect( add_query_arg(
		array( 'page' => 'sb-google-reviews-settings', 'sbgr_msg' => $msg ),
		admin_url( 'admin.php' )
	) );
	exit;
}

// ---------------------------------------------------------------
// Release the sync lock and restore normal caching
// ---------------------------------------------------------------
function sbgr_release_lock() {
	wp_defer_term_counting( false );
	wp_suspend_cache_invalidation( false );
	delete_transient( 'sbgr_sync_lock' );
}

// ---------------------------------------------------------------
// Staged full sync: fetch once to a file, then drain in batches
// ---------------------------------------------------------------
