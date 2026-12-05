<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings and cached data helpers: sbgr_settings, sbgr_data and the per business figures.
 *
 * Ported from the WPCodeBox snippet SocialBUMP Google Reviews (36 on
 * epoxyflooringco.com.au), November 2026. Loaded by sbgr_Module::load().
 */

// ---------------------------------------------------------------
// Settings and cached data helpers
// ---------------------------------------------------------------
function sbgr_settings( $key = null, $fallback = '' ) {

	$defaults = array(
		'place_id'      => '',
		'cid'           => '',
		'business_name' => '',
		'frequency'     => 'daily',
		'ignore_empty'  => 0,
		'min_rating'    => 1,
		'display_rating' => 5,
		'check_low_on_cron' => 1,
		'sync_depth'    => 20,
	);

	$settings = wp_parse_args( (array) get_option( 'sbgr_settings', array() ), $defaults );

	if ( null === $key ) {
		return $settings;
	}

	return isset( $settings[ $key ] ) && '' !== $settings[ $key ] ? $settings[ $key ] : $fallback;
}

function sbgr_data( $key = null, $fallback = '' ) {

	$defaults = array(
		'rating'            => 0,
		'reviews_total'     => 0,
		'reviews_per_score' => array(),
		'reviews_link'      => '',
		'write_review_link' => '',
		'business_name'     => '',
		'address'           => '',
		'phone'             => '',
		'website'           => '',
		'last_sync'         => 0,
		'newest_timestamp'  => 0,
		'imported_count'    => 0,
		'last_error'        => '',
		'fail_count'        => 0,
		'stats_checked'     => 0,
		'backup_count'      => 0,
		'backup_date'       => 0,
		'last_cron'         => 0,
		'last_cron_new'     => 0,
		'category'          => '',
		'verified'          => 0,
		'business_status'   => '',
	);

	$data = wp_parse_args( (array) get_option( 'sbgr_data', array() ), $defaults );

	if ( null === $key ) {
		return $data;
	}

	return isset( $data[ $key ] ) ? $data[ $key ] : $fallback;
}

function sbgr_update_data( $changes ) {
	$data = wp_parse_args( $changes, sbgr_data() );
	update_option( 'sbgr_data', $data, false );
	return $data;
}

// Configured Google businesses, always as a clean indexed list.
function sbgr_businesses() {

	$s    = sbgr_settings();
	$list = array();

	if ( ! empty( $s['businesses'] ) && is_array( $s['businesses'] ) ) {
		foreach ( $s['businesses'] as $b ) {
			if ( empty( $b['place_id'] ) ) {
				continue;
			}
			$list[] = array(
				'place_id'      => $b['place_id'],
				'cid'           => isset( $b['cid'] ) ? $b['cid'] : '',
				'business_name' => isset( $b['business_name'] ) ? $b['business_name'] : '',
				'slug'          => isset( $b['slug'] ) ? sanitize_title( $b['slug'] ) : '',
			);
		}
	}

	// Fall back to the original single business fields.
	if ( ! $list && ! empty( $s['place_id'] ) ) {
		$list[] = array(
			'place_id'      => $s['place_id'],
			'cid'           => isset( $s['cid'] ) ? $s['cid'] : '',
			'business_name' => isset( $s['business_name'] ) ? $s['business_name'] : '',
			'slug'          => '',
		);
	}

	/*
	 * Short names (Sam, 18 November 2026): pick a business in shortcodes and
	 * Bricks tags by this or its Place ID. One without a short name gets one
	 * from its name, saved so it never changes by itself.
	 */
	$taken = array();
	$made  = array();

	foreach ( $list as $b ) {
		if ( '' !== $b['slug'] ) {
			$taken[ $b['slug'] ] = true;
		}
	}

	foreach ( $list as $i => $b ) {
		if ( '' === $b['slug'] ) {
			$list[ $i ]['slug']           = sbgr_unique_slug( $b['business_name'] ? $b['business_name'] : 'business', $taken );
			$taken[ $list[ $i ]['slug'] ] = true;
			$made[ $b['place_id'] ]       = $list[ $i ]['slug'];
		}
	}

	if ( $made && ! empty( $s['businesses'] ) && is_array( $s['businesses'] ) ) {
		$raw = (array) get_option( 'sbgr_settings', array() );

		foreach ( (array) ( $raw['businesses'] ?? array() ) as $k => $rb ) {
			if ( isset( $rb['place_id'], $made[ $rb['place_id'] ] ) && empty( $rb['slug'] ) ) {
				$raw['businesses'][ $k ]['slug'] = $made[ $rb['place_id'] ];
			}
		}

		update_option( 'sbgr_settings', $raw, false );
	}

	return $list;
}

/** A short name from $name that isn't in $taken: lowercase letters, numbers and hyphens. */
function sbgr_unique_slug( $name, $taken ) {

	$base = sanitize_title( $name );
	$base = '' === $base ? 'business' : $base;
	$slug = $base;
	$n    = 2;

	while ( isset( $taken[ $slug ] ) ) {
		$slug = $base . '-' . $n++;
	}

	return $slug;
}

/**
 * The Place ID for a business named by its short name, Place ID or Google
 * CID, or '' when it isn't connected.
 */
function sbgr_place_ref( $ref ) {

	$ref = trim( (string) $ref );

	if ( '' === $ref ) {
		return '';
	}

	foreach ( sbgr_businesses() as $b ) {
		if ( $b['place_id'] === $ref || strtolower( $ref ) === $b['slug'] || ( '' !== (string) $b['cid'] && (string) $b['cid'] === $ref ) ) {
			return $b['place_id'];
		}
	}

	return '';
}

// Readable name for a place ID, falling back to the ID itself.
function sbgr_business_name( $place_id ) {

	if ( ! $place_id ) {
		return '';
	}

	foreach ( sbgr_businesses() as $b ) {
		if ( $b['place_id'] === $place_id ) {
			return $b['business_name'] ? $b['business_name'] : $b['place_id'];
		}
	}

	return $place_id;
}

// Write stats for one business, then refresh the combined totals.
function sbgr_update_business_data( $place_id, $changes ) {

	$data = sbgr_data();
	$all  = isset( $data['businesses'] ) && is_array( $data['businesses'] ) ? $data['businesses'] : array();
	$one  = isset( $all[ $place_id ] ) ? (array) $all[ $place_id ] : array();

	$all[ $place_id ] = array_merge( $one, (array) $changes );
	$data['businesses'] = $all;

	update_option( 'sbgr_data', $data, false );

	return sbgr_recalc_totals();
}

// Roll every business up into the top level keys the shortcodes read.
function sbgr_recalc_totals() {

	$data = sbgr_data();
	$all  = isset( $data['businesses'] ) && is_array( $data['businesses'] ) ? $data['businesses'] : array();

	if ( ! $all ) {
		return $data;
	}

	$list  = sbgr_businesses();
	$first = $list ? $list[0]['place_id'] : '';

	$total   = 0;
	$weighted = 0;
	$scores  = array();
	$newest  = 0;
	$synced  = 0;
	$checked = 0;

	foreach ( $all as $pid => $b ) {

		$n = isset( $b['reviews_total'] ) ? (int) $b['reviews_total'] : 0;
		$r = isset( $b['rating'] ) ? (float) $b['rating'] : 0;

		if ( $n > 0 && $r > 0 ) {
			$total    += $n;
			$weighted += $r * $n;
		}

		if ( ! empty( $b['reviews_per_score'] ) && is_array( $b['reviews_per_score'] ) ) {
			foreach ( $b['reviews_per_score'] as $score => $count ) {
				$scores[ $score ] = ( isset( $scores[ $score ] ) ? $scores[ $score ] : 0 ) + (int) $count;
			}
		}

		if ( ! empty( $b['newest_timestamp'] ) && $b['newest_timestamp'] > $newest ) { $newest = (int) $b['newest_timestamp']; }
		if ( ! empty( $b['last_sync'] ) && $b['last_sync'] > $synced ) { $synced = (int) $b['last_sync']; }
		if ( ! empty( $b['stats_checked'] ) && $b['stats_checked'] > $checked ) { $checked = (int) $b['stats_checked']; }
	}

	$data['rating']            = $total ? round( $weighted / $total, 1 ) : 0;
	$data['reviews_total']     = $total;
	$data['reviews_per_score'] = $scores;
	$data['newest_timestamp']  = $newest;
	$data['last_sync']         = $synced;
	$data['stats_checked']     = $checked;

	// Single value fields follow the first business in the list.
	if ( $first && isset( $all[ $first ] ) ) {
		foreach ( array( 'business_name', 'address', 'phone', 'website', 'category', 'verified', 'business_status', 'reviews_link', 'write_review_link' ) as $k ) {
			if ( isset( $all[ $first ][ $k ] ) ) {
				$data[ $k ] = $all[ $first ][ $k ];
			}
		}
	}

	update_option( 'sbgr_data', $data, false );

	return $data;
}

// Recompute the newest held review per business, straight from the database.
function sbgr_refresh_newest() {

	global $wpdb;

	$data = sbgr_data();
	$all  = isset( $data['businesses'] ) && is_array( $data['businesses'] ) ? $data['businesses'] : array();

	foreach ( sbgr_businesses() as $b ) {

		$pid = $b['place_id'];

		$newest = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT MAX( CAST( ts.meta_value AS UNSIGNED ) ) FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} pl ON pl.post_id = p.ID AND pl.meta_key = 'sbgr_place_id' AND pl.meta_value = %s
			 INNER JOIN {$wpdb->postmeta} ts ON ts.post_id = p.ID AND ts.meta_key = 'sbgr_timestamp'
			 WHERE p.post_type = 'sbgr_review' AND p.post_status = 'publish'",
			$pid
		) );

		if ( ! isset( $all[ $pid ] ) ) {
			$all[ $pid ] = array();
		}

		$all[ $pid ]['newest_timestamp'] = $newest;
	}

	$data['businesses'] = $all;
	update_option( 'sbgr_data', $data, false );

	return sbgr_recalc_totals();
}

// How many low star reviews are held for one business.
function sbgr_count_low_for_place( $place_id ) {

	global $wpdb;

	return (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->postmeta} pl ON pl.post_id = p.ID AND pl.meta_key = 'sbgr_place_id' AND pl.meta_value = %s
		 INNER JOIN {$wpdb->postmeta} rat ON rat.post_id = p.ID AND rat.meta_key = 'sbgr_rating' AND CAST( rat.meta_value AS UNSIGNED ) <= 2
		 WHERE p.post_type = 'sbgr_review' AND p.post_status = 'publish'",
		$place_id
	) );
}

// How many reviews are held here for one business.
/** Reviews held for a business that came from Google (not added by hand). */
function sbgr_count_google_for_place( $place_id ) {

	global $wpdb;

	return (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'sbgr_place_id' AND m.meta_value = %s
		 INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = 'sbgr_source' AND s.meta_value = 'outscraper'
		 WHERE p.post_type = 'sbgr_review' AND p.post_status = 'publish'",
		$place_id
	) );
}

function sbgr_count_for_place( $place_id ) {

	global $wpdb;

	return (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'sbgr_place_id' WHERE p.post_type = 'sbgr_review' AND p.post_status = 'publish' AND m.meta_value = %s",
		$place_id
	) );
}

// Stored stats for one business.
function sbgr_business_data( $place_id, $key = null, $fallback = '' ) {

	$all = sbgr_data( 'businesses', array() );
	$one = ( is_array( $all ) && isset( $all[ $place_id ] ) ) ? (array) $all[ $place_id ] : array();

	if ( null === $key ) {
		return $one;
	}

	return isset( $one[ $key ] ) ? $one[ $key ] : $fallback;
}
