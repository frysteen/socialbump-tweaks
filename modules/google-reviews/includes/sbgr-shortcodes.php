<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The [sb-reviews] shortcode and the Shortcodes page.
 *
 * Ported from the WPCodeBox snippet SocialBUMP Google Reviews (36 on
 * epoxyflooringco.com.au), November 2026. Loaded by sbgr_Module::load().
 */

add_shortcode( 'sb-reviews', 'sbgr_shortcode' );
function sbgr_shortcode( $atts ) {

	$atts = shortcode_atts( array(
		'option' => '',
		'value'  => '',
		'format' => '',
		'size'   => 96,
		'id'     => 0,
		'decimals' => '',
		'place_id' => '',
		'business' => '',
	), $atts, 'sb-reviews' );

	// business="" takes a short name or a Place ID (Sam, 18 November 2026); place_id="" still works.
	if ( '' !== $atts['business'] ) {
		$atts['place_id'] = $atts['business'];
	}

	if ( $atts['option'] ) {
		return sbgr_shortcode_option( $atts );
	}

	if ( $atts['value'] ) {
		return sbgr_shortcode_value( $atts );
	}

	return '';
}

// Turn a business or place_id attribute (short names, Place IDs or CIDs, comma separated) into known Place IDs.
function sbgr_parse_places( $raw ) {

	$raw = trim( (string) $raw );

	if ( '' === $raw ) {
		return array();
	}

	$out = array();

	foreach ( preg_split( '/[\s,]+/', $raw ) as $one ) {

		$pid = sbgr_place_ref( sanitize_text_field( $one ) );

		if ( '' !== $pid ) {
			$out[] = $pid;
		}
	}

	return array_values( array_unique( $out ) );
}

// Combined figures for a chosen set of businesses, or all of them.
function sbgr_scoped_data( $places = array() ) {

	if ( ! $places ) {
		return sbgr_data();
	}

	$total    = 0;
	$weighted = 0;
	$out      = array();

	foreach ( $places as $pid ) {

		$b = sbgr_business_data( $pid );

		if ( ! $out ) {
			$out = $b;
		}

		$n = isset( $b['reviews_total'] ) ? (int) $b['reviews_total'] : 0;
		$v = isset( $b['rating'] ) ? (float) $b['rating'] : 0;

		if ( $n > 0 && $v > 0 ) {
			$total    += $n;
			$weighted += $v * $n;
		}
	}

	$out['reviews_total'] = $total;
	$out['rating']        = $total ? round( $weighted / $total, 1 ) : 0;

	return $out;
}

function sbgr_shortcode_option( $atts ) {

	$places = sbgr_parse_places( isset( $atts['place_id'] ) ? $atts['place_id'] : '' );

	// A business that isn't connected (a typo, or one removed) shows nothing, not every business's figures.
	if ( '' !== trim( (string) $atts['place_id'] ) && ! $places ) {
		return '';
	}
	$d      = sbgr_scoped_data( $places );
	$key    = sanitize_key( $atts['option'] );

	switch ( $key ) {

		case 'rating':
			$dp = ( '' === $atts['decimals'] ) ? 1 : (int) $atts['decimals'];
			return esc_html( number_format_i18n( (float) $d['rating'], $dp ) );

		case 'total':
		case 'reviews_total':
			return esc_html( number_format_i18n( (int) $d['reviews_total'] ) );

		case 'stored':
			if ( $places ) {
				$n = 0;
				foreach ( $places as $pid ) {
					$n += sbgr_count_for_place( $pid );
				}
				return esc_html( number_format_i18n( $n ) );
			}

			return esc_html( number_format_i18n( (int) wp_count_posts( 'sbgr_review' )->publish ) );

		case 'business_name':
			return esc_html( $d['business_name'] );

		case 'address':
			return esc_html( $d['address'] );

		case 'phone':
			return esc_html( $d['phone'] );

		case 'website':
			return esc_url( $d['website'] );

		case 'reviews_link':
			return esc_url( sbgr_read_reviews_url( $places ? $places[0] : '' ) );

		case 'write_review_link':
			return esc_url( sbgr_write_review_url( $places ? $places[0] : '' ) );

		case 'last_sync':
			return $d['last_sync'] ? esc_html( wp_date( get_option( 'date_format' ), (int) $d['last_sync'] ) ) : '';
	}

	// Star breakdown, for example option="count_5".
	if ( preg_match( '/^count_([1-5])$/', $key, $m ) ) {
		return esc_html( number_format_i18n( sbgr_count_by_rating( (int) $m[1], $places ) ) );
	}

	return '';
}

function sbgr_shortcode_value( $atts ) {

	$post_id = (int) $atts['id'] ? (int) $atts['id'] : get_the_ID();

	if ( ! $post_id ) {
		return '';
	}

	$key = sanitize_key( $atts['value'] );

	if ( 'author' === $key ) {
		return esc_html( get_the_title( $post_id ) );
	}

	if ( 'text' === $key ) {
		$post = get_post( $post_id );
		return $post ? wp_kses_post( $post->post_content ) : '';
	}

	if ( 'initial' === $key ) {
		$name = get_the_title( $post_id );
		return $name ? esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ) : '';
	}

	$meta_key = ( 0 === strpos( $key, 'sbgr_' ) ) ? $key : 'sbgr_' . $key;
	$value    = get_post_meta( $post_id, $meta_key, true );

	if ( '' === $value || null === $value ) {
		return '';
	}

	if ( 'sbgr_author_image' === $meta_key ) {
		return esc_url( sbgr_avatar_url( $value, (int) $atts['size'] ) );
	}

	if ( 'sbgr_timestamp' === $meta_key ) {
		if ( 'ago' === $atts['format'] ) {
			return esc_html( human_time_diff( (int) $value ) . ' ago' );
		}
		$fmt = $atts['format'] ? $atts['format'] : get_option( 'date_format' );
		return esc_html( wp_date( $fmt, (int) $value ) );
	}

	if ( 'sbgr_review_images' === $meta_key && 'first' === $atts['format'] ) {
		$parts = preg_split( '/[\r\n,]+/', $value );
		return $parts ? esc_url( trim( $parts[0] ) ) : '';
	}

	if ( 'sbgr_source' === $meta_key ) {
		return ( 'outscraper' === $value ) ? 'Google' : 'Manual';
	}

	if ( 'sbgr_rating' === $meta_key && 'stars' === $atts['format'] ) {
		$r = (int) $value;
		return str_repeat( '&#9733;', $r ) . str_repeat( '&#9734;', 5 - $r );
	}

	return esc_html( $value );
}

// ---------------------------------------------------------------
// Shortcodes reference page
// ---------------------------------------------------------------

function sbgr_shortcode_rows() {

	$list = sbgr_businesses();

	$rows = array(
		'Business stats' => array(
			array( 'Star rating', 'option="rating"' ),
			array( 'Star rating, no decimals', 'option="rating" decimals="0"' ),
			array( 'Total reviews on Google', 'option="total"' ),
			array( 'Reviews stored on this site', 'option="stored"' ),
			array( 'Link to all reviews on Google', 'option="reviews_link"' ),
			array( 'Link to leave a review', 'option="write_review_link"' ),
			array( 'Date of last sync', 'option="last_sync"' ),
			array( 'Number of 5 star reviews', 'option="count_5"' ),
			array( 'Number of 1 star reviews', 'option="count_1"' ),
		),
		'Inside a review loop' => array(
			array( 'Reviewer name', 'value="author"' ),
			array( 'Reviewer initial', 'value="initial"' ),
			array( 'Review text', 'value="text"' ),
			array( 'Star rating as a number', 'value="rating"' ),
			array( 'Star rating as stars', 'value="rating" format="stars"' ),
			array( 'Avatar URL', 'value="author_image"' ),
			array( 'Avatar URL at 128px', 'value="author_image" size="128"' ),
			array( 'Reviewer profile URL', 'value="author_url"' ),
			array( 'Reviews by this person', 'value="author_reviews"' ),
			array( 'Review date', 'value="timestamp"' ),
			array( 'Review date as time ago', 'value="timestamp" format="ago"' ),
			array( 'Owner reply', 'value="owner_answer"' ),
			array( 'Link to this review on Google', 'value="review_link"' ),
			array( 'First attached photo', 'value="review_images" format="first"' ),
			array( 'Source', 'value="source"' ),
			array( 'Which business it came from', 'value="place_id"' ),
		),
	);

	// Scoping examples, built from the businesses actually connected.
	if ( count( $list ) > 1 ) {

		$scoped = array();

		foreach ( $list as $b ) {
			$name = $b['business_name'] ? $b['business_name'] : $b['place_id'];
			$scoped[] = array( $name . ': star rating', 'option="rating" business="' . $b['slug'] . '"' );
			$scoped[] = array( $name . ': total reviews', 'option="total" business="' . $b['slug'] . '"' );
			$scoped[] = array( $name . ': link to leave a review', 'option="write_review_link" business="' . $b['slug'] . '"' );
			$scoped[] = array( $name . ': star rating, by Place ID', 'option="rating" business="' . $b['place_id'] . '"' );
		}

		$ids = array();

		foreach ( $list as $b ) {
			$ids[] = $b['slug'];
		}

		$scoped[] = array( 'Two or more businesses together', 'option="total" business="' . implode( ',', $ids ) . '"' );

		$rows['One business only'] = $scoped;
	}

	return $rows;
}


// ---------------------------------------------------------------
// How many stored reviews carry a given rating
// ---------------------------------------------------------------
function sbgr_count_by_rating( $rating, $places = array() ) {

	$rating = (int) $rating;

	if ( $rating < 1 || $rating > 5 ) {
		return 0;
	}

	if ( $places ) {

		global $wpdb;

		$in = implode( "','", array_map( 'esc_sql', $places ) );

		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} r ON r.post_id = p.ID AND r.meta_key = 'sbgr_rating' AND r.meta_value = %d
			 INNER JOIN {$wpdb->postmeta} pl ON pl.post_id = p.ID AND pl.meta_key = 'sbgr_place_id' AND pl.meta_value IN ('" . $in . "')
			 WHERE p.post_type = 'sbgr_review' AND p.post_status = 'publish'",
			$rating
		) );
	}

	$counts = get_transient( 'sbgr_rating_counts' );

	if ( ! is_array( $counts ) ) {

		global $wpdb;

		$rows = $wpdb->get_results(
			"SELECT m.meta_value AS rating, COUNT(*) AS total
			 FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'sbgr_rating'
			 WHERE p.post_type = 'sbgr_review' AND p.post_status = 'publish'
			 GROUP BY m.meta_value",
			ARRAY_A
		);

		$counts = array( 1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0 );

		foreach ( (array) $rows as $row ) {
			$key = (int) $row['rating'];
			if ( isset( $counts[ $key ] ) ) {
				$counts[ $key ] = (int) $row['total'];
			}
		}

		set_transient( 'sbgr_rating_counts', $counts, DAY_IN_SECONDS );
	}

	return isset( $counts[ $rating ] ) ? (int) $counts[ $rating ] : 0;
}

// Clear the cache whenever a review changes.
add_action( 'save_post_sbgr_review', 'sbgr_flush_counts' );
add_action( 'deleted_post', 'sbgr_flush_counts' );
function sbgr_flush_counts() {
	delete_transient( 'sbgr_rating_counts' );
}
