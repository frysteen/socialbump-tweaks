<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bricks: dynamic data tags and a Google Reviews query loop (Sam, 18 November 2026).
 *
 * Tags sit in their own Google Reviews group in the dynamic data picker, so
 * they don't lengthen the main list. Business tags work anywhere and take an
 * optional business after a colon: a short name or a Place ID, several
 * comma separated ({sbgr_rating:gold-coast}). Without one they use every
 * business together, as the shortcodes do. Review tags work inside a Google
 * Reviews query loop, a Posts loop over Google Reviews, or on a review.
 *
 * Query loop: Query type Google Reviews, then Business, Lowest rating, Only
 * reviews with words, How many and Order appear under it. Each review is the
 * loop's post, so Bricks' own post tags work inside it too.
 *
 * Written against Bricks 2.4.5. Every hook here is a Bricks filter, so
 * nothing runs on a site without Bricks.
 */

/** The tags: name => [ label, kind ]. Kind is business or review. */
function sbgr_bricks_tags() {
	return array(
		'sbgr_rating'          => array( 'Rating', 'business' ),
		'sbgr_count'           => array( 'Reviews on Google', 'business' ),
		'sbgr_stars'           => array( 'Rating as stars', 'business' ),
		'sbgr_business'        => array( 'Business name', 'business' ),
		'sbgr_read_link'       => array( 'Read reviews link', 'business' ),
		'sbgr_write_link'      => array( 'Leave a review link', 'business' ),
		'sbgr_reviewer'        => array( 'Review: reviewer', 'review' ),
		'sbgr_reviewer_photo'  => array( 'Review: reviewer photo', 'review' ),
		'sbgr_review_stars'    => array( 'Review: stars', 'review' ),
		'sbgr_review_rating'   => array( 'Review: rating', 'review' ),
		'sbgr_review_text'     => array( 'Review: text', 'review' ),
		'sbgr_review_date'     => array( 'Review: date', 'review' ),
		'sbgr_review_reply'    => array( 'Review: owner reply', 'review' ),
		'sbgr_review_link'     => array( 'Review: link on Google', 'review' ),
	);
}

add_filter( 'bricks/dynamic_tags_list', 'sbgr_bricks_tags_list' );
function sbgr_bricks_tags_list( $tags ) {
	foreach ( sbgr_bricks_tags() as $name => $tag ) {
		$tags[] = array(
			'name'  => '{' . $name . '}',
			'label' => $tag[0],
			'group' => 'Google Reviews',
		);
	}

	return $tags;
}

/** Split a tag as Bricks passes it (name:arg:arg, maybe in braces, maybe with @ modifiers) into name and arguments. */
function sbgr_bricks_parse( $tag ) {
	if ( ! is_string( $tag ) ) {
		return array( '', array() );
	}

	$tag = trim( $tag );

	if ( '{' === substr( $tag, 0, 1 ) && '}' === substr( $tag, -1 ) ) {
		$tag = substr( $tag, 1, -1 );
	}

	// Key-value modifiers such as @fallback are Bricks' own, not arguments.
	$tag   = preg_replace( '/\s+@.*$/s', '', $tag );
	$parts = explode( ':', $tag );
	$name  = array_shift( $parts );

	return array( $name, $parts );
}

add_filter( 'bricks/dynamic_data/render_tag', 'sbgr_bricks_render_tag', 20, 3 );
function sbgr_bricks_render_tag( $tag, $post = null, $context = 'text' ) {
	list( $name, $args ) = sbgr_bricks_parse( $tag );

	$tags = sbgr_bricks_tags();

	if ( ! isset( $tags[ $name ] ) ) {
		return $tag;
	}

	return sbgr_bricks_value( $name, $args, $post, $context );
}

add_filter( 'bricks/dynamic_data/render_content', 'sbgr_bricks_render_content', 20, 3 );
add_filter( 'bricks/frontend/render_data', 'sbgr_bricks_render_content', 20, 2 );
function sbgr_bricks_render_content( $content, $post = null, $context = 'text' ) {
	if ( ! is_string( $content ) || false === strpos( $content, '{sbgr_' ) ) {
		return $content;
	}

	$tags = sbgr_bricks_tags();

	return preg_replace_callback(
		'/\{(sbgr_[a-z_]+)((?::[^{}@]*)?)(\s+@[^{}]*)?\}/',
		function ( $m ) use ( $tags, $post, $context ) {
			if ( ! isset( $tags[ $m[1] ] ) ) {
				return $m[0];
			}

			$args  = '' === $m[2] ? array() : explode( ':', substr( $m[2], 1 ) );
			$value = sbgr_bricks_value( $m[1], $args, $post, 'image' === $context ? 'text' : $context );

			return is_array( $value ) ? (string) reset( $value ) : (string) $value;
		},
		$content
	);
}

/** The review a review tag is about: the loop's review, else the post being rendered. */
function sbgr_bricks_review( $post ) {
	if ( class_exists( '\Bricks\Query' ) && \Bricks\Query::is_looping() ) {
		$object = \Bricks\Query::get_loop_object();

		if ( $object instanceof WP_Post && 'sbgr_review' === $object->post_type ) {
			return $object;
		}
	}

	$post = $post ? get_post( $post ) : get_post();

	return ( $post instanceof WP_Post && 'sbgr_review' === $post->post_type ) ? $post : null;
}

function sbgr_bricks_stars( $rating ) {
	$r = max( 0, min( 5, (int) round( (float) $rating ) ) );

	return str_repeat( '&#9733;', $r ) . str_repeat( '&#9734;', 5 - $r );
}

/** One tag's value. Links come back as a URL, photos as a list for image fields, the rest as escaped HTML. */
function sbgr_bricks_value( $name, $args, $post, $context ) {
	$tags = sbgr_bricks_tags();

	if ( 'business' === $tags[ $name ][1] ) {
		$ref    = isset( $args[0] ) ? trim( $args[0] ) : '';
		$places = '' === $ref ? array() : sbgr_parse_places( $ref );

		// A business that isn't connected shows nothing, rather than every business.
		if ( '' !== $ref && ! $places ) {
			return 'image' === $context ? array() : '';
		}

		$d = sbgr_scoped_data( $places );

		switch ( $name ) {
			case 'sbgr_rating':
				return (float) $d['rating'] ? esc_html( number_format_i18n( (float) $d['rating'], 1 ) ) : '';

			case 'sbgr_count':
				return esc_html( number_format_i18n( (int) $d['reviews_total'] ) );

			case 'sbgr_stars':
				return (float) $d['rating'] ? sbgr_bricks_stars( $d['rating'] ) : '';

			case 'sbgr_business':
				return esc_html( 1 === count( $places ) ? sbgr_business_name( $places[0] ) : ( $places ? implode( ', ', array_map( 'sbgr_business_name', $places ) ) : $d['business_name'] ) );

			case 'sbgr_read_link':
				return esc_url( sbgr_read_reviews_url( $places ? $places[0] : '' ) );

			case 'sbgr_write_link':
				return esc_url( sbgr_write_review_url( $places ? $places[0] : '' ) );
		}

		return '';
	}

	$review = sbgr_bricks_review( $post );

	if ( ! $review ) {
		return 'image' === $context ? array() : '';
	}

	$id = $review->ID;

	switch ( $name ) {
		case 'sbgr_reviewer':
			return esc_html( get_the_title( $id ) );

		case 'sbgr_reviewer_photo':
			$size = isset( $args[0] ) && (int) $args[0] ? (int) $args[0] : 96;
			$url  = (string) get_post_meta( $id, 'sbgr_author_image', true );
			$url  = '' !== $url ? sbgr_avatar_url( $url, $size ) : '';

			if ( 'image' === $context ) {
				return '' !== $url ? array( esc_url_raw( $url ) ) : array();
			}

			return esc_url( $url );

		case 'sbgr_review_stars':
			return sbgr_bricks_stars( get_post_meta( $id, 'sbgr_rating', true ) );

		case 'sbgr_review_rating':
			return esc_html( (string) (int) get_post_meta( $id, 'sbgr_rating', true ) );

		case 'sbgr_review_text':
			return nl2br( esc_html( $review->post_content ) );

		case 'sbgr_review_date':
			$time   = (int) get_post_meta( $id, 'sbgr_timestamp', true );
			$time   = $time ? $time : (int) get_post_time( 'U', true, $id );
			$format = implode( ':', $args );

			if ( ! $time ) {
				return '';
			}

			if ( 'ago' === $format ) {
				return esc_html( sprintf( '%s ago', human_time_diff( $time ) ) );
			}

			return esc_html( wp_date( '' !== $format ? $format : get_option( 'date_format' ), $time ) );

		case 'sbgr_review_reply':
			return nl2br( esc_html( (string) get_post_meta( $id, 'sbgr_owner_answer', true ) ) );

		case 'sbgr_review_link':
			return esc_url( (string) get_post_meta( $id, 'sbgr_review_link', true ) );
	}

	return '';
}

/* ------------------------------------------------------------------ */
/* Query loop                                                          */
/* ------------------------------------------------------------------ */

add_filter( 'bricks/setup/control_options', 'sbgr_bricks_query_type' );
function sbgr_bricks_query_type( $options ) {
	$options['queryTypes']['sbgr_reviews'] = 'Google Reviews';

	return $options;
}

foreach ( array( 'container', 'block', 'div', 'section' ) as $sbgr_element ) {
	add_filter( "bricks/elements/{$sbgr_element}/controls", 'sbgr_bricks_query_controls' );
}

/** The loop's settings, shown under Query when its type is Google Reviews. */
function sbgr_bricks_query_controls( $controls ) {
	if ( ! isset( $controls['query'] ) ) {
		return $controls;
	}

	$when       = array( array( 'hasLoop', '!=', '' ), array( 'query.objectType', '=', 'sbgr_reviews' ) );
	$businesses = array();

	foreach ( sbgr_businesses() as $b ) {
		$businesses[ $b['place_id'] ] = $b['business_name'] ? $b['business_name'] : $b['slug'];
	}

	$ours = array(
		'sbgrBusiness'   => array(
			'tab'         => 'content',
			'label'       => 'Business',
			'type'        => 'select',
			'options'     => $businesses,
			'multiple'    => true,
			'placeholder' => 'Every business',
			'required'    => $when,
		),
		'sbgrMinRating'  => array(
			'tab'         => 'content',
			'label'       => 'Lowest rating',
			'type'        => 'select',
			'options'     => array(
				'5' => '5 stars only',
				'4' => '4 stars and up',
				'3' => '3 stars and up',
				'2' => '2 stars and up',
				'1' => 'Every rating',
			),
			'placeholder' => sprintf( 'As on Settings (%s)', 5 === (int) sbgr_settings( 'display_rating', 5 ) ? '5 stars only' : (int) sbgr_settings( 'display_rating', 5 ) . ' stars and up' ),
			'required'    => $when,
		),
		'sbgrTextOnly'   => array(
			'tab'      => 'content',
			'label'    => 'Only reviews with words',
			'type'     => 'checkbox',
			'required' => $when,
		),
		'sbgrCount'      => array(
			'tab'         => 'content',
			'label'       => 'How many',
			'type'        => 'number',
			'min'         => 1,
			'max'         => 100,
			'placeholder' => '10',
			'required'    => $when,
		),
		'sbgrOrder'      => array(
			'tab'         => 'content',
			'label'       => 'Order',
			'type'        => 'select',
			'options'     => array(
				'newest'  => 'Newest first',
				'oldest'  => 'Oldest first',
				'highest' => 'Highest rated first',
				'lowest'  => 'Lowest rated first',
				'random'  => 'Random',
			),
			'placeholder' => 'Newest first',
			'required'    => $when,
		),
	);

	// Straight after Query, so they read as part of it.
	$out = array();

	foreach ( $controls as $key => $control ) {
		$out[ $key ] = $control;

		if ( 'query' === $key ) {
			$out = array_merge( $out, $ours );
		}
	}

	return $out;
}

/** WP_Query arguments for a Google Reviews loop, from its settings. */
function sbgr_reviews_query_args( $settings ) {
	$min    = isset( $settings['sbgrMinRating'] ) && '' !== $settings['sbgrMinRating'] ? (int) $settings['sbgrMinRating'] : (int) sbgr_settings( 'display_rating', 5 );
	$min    = max( 1, min( 5, $min ) );
	$count  = isset( $settings['sbgrCount'] ) && (int) $settings['sbgrCount'] ? max( 1, min( 100, (int) $settings['sbgrCount'] ) ) : 10;
	$order  = isset( $settings['sbgrOrder'] ) ? (string) $settings['sbgrOrder'] : 'newest';
	$places = array();

	foreach ( (array) ( $settings['sbgrBusiness'] ?? array() ) as $ref ) {
		$pid = sbgr_place_ref( $ref );

		if ( '' !== $pid ) {
			$places[] = $pid;
		}
	}

	$args = array(
		'post_type'           => 'sbgr_review',
		'post_status'         => 'publish',
		'posts_per_page'      => $count,
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
		'meta_query'          => array(
			'sbgr_rating' => array( 'key' => 'sbgr_rating', 'value' => $min, 'compare' => '>=', 'type' => 'NUMERIC' ),
		),
	);

	if ( $places ) {
		$args['meta_query']['sbgr_place'] = array( 'key' => 'sbgr_place_id', 'value' => $places, 'compare' => 'IN' );
	}

	if ( ! empty( $settings['sbgrTextOnly'] ) ) {
		$args['sbgr_require_text'] = true;
	}

	// The post date is the review's date (imported and hand-added reviews alike).
	switch ( $order ) {
		case 'oldest':
			$args['orderby'] = array( 'date' => 'ASC' );
			break;
		case 'highest':
			$args['orderby'] = array( 'sbgr_rating' => 'DESC', 'date' => 'DESC' );
			break;
		case 'lowest':
			$args['orderby'] = array( 'sbgr_rating' => 'ASC', 'date' => 'DESC' );
			break;
		case 'random':
			$args['orderby'] = 'rand';
			break;
		default:
			$args['orderby'] = array( 'date' => 'DESC' );
	}

	return $args;
}

add_filter( 'bricks/query/run', 'sbgr_bricks_query_run', 10, 2 );
function sbgr_bricks_query_run( $results, $query ) {
	if ( 'sbgr_reviews' !== $query->object_type ) {
		return $results;
	}

	$found = new WP_Query( sbgr_reviews_query_args( (array) $query->settings ) );

	return $found->posts;
}

// Each review is the loop's post, as Bricks does for its WooCommerce cart loop; Bricks puts the page's post back after.
add_filter( 'bricks/query/loop_object', 'sbgr_bricks_loop_object', 10, 3 );
function sbgr_bricks_loop_object( $loop_object, $loop_key, $query ) {
	if ( 'sbgr_reviews' === $query->object_type && $loop_object instanceof WP_Post ) {
		global $post;

		$post = $loop_object; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $post );
	}

	return $loop_object;
}
