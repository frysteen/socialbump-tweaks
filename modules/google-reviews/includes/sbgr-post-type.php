<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sbgr_review post type, the Star Ratings taxonomy, the review fields, the admin list (columns, sorting, filters) and the Review Details box.
 *
 * Ported from the WPCodeBox snippet SocialBUMP Google Reviews (36 on
 * epoxyflooringco.com.au), November 2026. Loaded by sbgr_Module::load().
 */

add_action( 'init', 'sbgr_register_post_type' );
function sbgr_register_post_type() {

	register_post_type( 'sbgr_review', array(
		'labels' => array(
			'name'               => 'Google Reviews',
			'singular_name'      => 'Google Review',
			'menu_name'          => 'Google Reviews',
			'all_items'          => 'All Reviews',
			'add_new'            => 'Add review',
			'add_new_item'       => 'Add Review',
			'new_item'           => 'New Review',
			'edit_item'          => 'Edit Review',
			'view_item'          => 'View Review',
			'search_items'       => 'Search Reviews',
			'not_found'          => 'No reviews found',
			'not_found_in_trash' => 'No reviews in trash',
		),
		'public'              => true,
		'publicly_queryable'  => false,
		'exclude_from_search' => true,
		'has_archive'         => false,
		'rewrite'             => false,
		'show_ui'             => true,
		'show_in_menu'        => sbgr_Module::SLUG,
		'show_in_rest'        => true,
		'supports'            => array( 'title', 'editor', 'custom-fields' ),
		'capability_type'     => 'post',
		'map_meta_cap'        => true,
	) );
}

// ---------------------------------------------------------------
// Rating taxonomy, used for builder query loops
// ---------------------------------------------------------------
add_action( 'init', 'sbgr_register_rating_taxonomy' );
function sbgr_register_rating_taxonomy() {

	register_taxonomy( 'sbgr_rating', array( 'sbgr_review' ), array(
		'labels' => array(
			'name'          => 'Star Ratings',
			'singular_name' => 'Star Rating',
			'menu_name'     => 'Star Ratings',
		),
		'public'             => false,
		'publicly_queryable' => false,
		'show_ui'            => true,
		'show_admin_column'  => false,
		'show_in_rest'       => true,
		'hierarchical'       => true,
		'rewrite'            => false,
	) );
}

// ---------------------------------------------------------------
// Seed the five rating terms once
// ---------------------------------------------------------------
add_action( 'init', 'sbgr_seed_rating_terms', 20 );
function sbgr_seed_rating_terms() {

	if ( get_option( 'sbgr_rating_terms_seeded' ) ) {
		return;
	}

	$terms = array(
		'1' => '1 Star',
		'2' => '2 Stars',
		'3' => '3 Stars',
		'4' => '4 Stars',
		'5' => '5 Stars',
	);

	foreach ( $terms as $slug => $name ) {
		if ( ! term_exists( $slug, 'sbgr_rating' ) ) {
			wp_insert_term( $name, 'sbgr_rating', array( 'slug' => $slug ) );
		}
	}

	update_option( 'sbgr_rating_terms_seeded', 1, false );
}

// ---------------------------------------------------------------
// Meta fields
// ---------------------------------------------------------------
add_action( 'init', 'sbgr_register_meta' );
function sbgr_register_meta() {

	$fields = array(
		'sbgr_review_id'      => 'string',  // Outscraper review_id, dedupe key
		'sbgr_rating'         => 'integer', // 1-5
		'sbgr_timestamp'      => 'integer', // unix, from review_timestamp
		'sbgr_author_image'   => 'string',  // googleusercontent avatar URL
		'sbgr_author_url'     => 'string',  // reviewer profile on Google
		'sbgr_author_reviews' => 'integer', // how many reviews they have left
		'sbgr_owner_answer'   => 'string',  // business reply text
		'sbgr_review_link'    => 'string',  // deep link to the review
		'sbgr_review_images'  => 'string',  // comma separated URLs
	);

	foreach ( $fields as $key => $type ) {
		register_post_meta( 'sbgr_review', $key, array(
			'type'          => $type,
			'single'        => true,
			'show_in_rest'  => true,
			'auth_callback' => function() {
				return current_user_can( 'edit_posts' );
			},
		) );
	}
}

// ---------------------------------------------------------------
// Classic editor for reviews, not Gutenberg
// ---------------------------------------------------------------
add_filter( 'use_block_editor_for_post_type', 'sbgr_review_classic_editor', 10, 2 );
function sbgr_review_classic_editor( $use_block_editor, $post_type ) {
	return ( 'sbgr_review' === $post_type ) ? false : $use_block_editor;
}

// ---------------------------------------------------------------
// Admin list columns
// ---------------------------------------------------------------
add_filter( 'manage_sbgr_review_posts_columns', 'sbgr_review_admin_columns' );
function sbgr_review_admin_columns( $columns ) {

	$new = array();

	foreach ( $columns as $key => $label ) {

		// Avatar sits ahead of the reviewer name.
		if ( 'title' === $key ) {
			$new['sbgr_avatar'] = '';
			$new['title']       = 'Reviewer';
			continue;
		}

		if ( 'date' === $key ) {
			$new['sbgr_stars']   = 'Rating';
			$new['sbgr_excerpt'] = 'Review';
			$new['sbgr_reply']   = 'Reply';
			$new['sbgr_source']  = 'Source';
			$new['sbgr_business'] = 'Business';

			$new['sbgr_date']    = 'Reviewed';
			continue;
		}

		$new[ $key ] = $label;
	}

	return $new;
}

add_action( 'manage_sbgr_review_posts_custom_column', 'sbgr_review_admin_column_content', 10, 2 );
function sbgr_review_admin_column_content( $column, $post_id ) {

	switch ( $column ) {

		case 'sbgr_avatar':
			$img     = get_post_meta( $post_id, 'sbgr_author_image', true );
			$name    = get_the_title( $post_id );
			$initial = $name ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) : '?';

			if ( $img ) {
				echo '<img src="' . esc_url( $img ) . '" alt="" class="sbgr-avatar-col" referrerpolicy="no-referrer" loading="lazy">';
			} else {
				echo '<span class="sbgr-initial">' . esc_html( $initial ) . '</span>';
			}
			break;

		case 'sbgr_stars':
			$rating = (int) get_post_meta( $post_id, 'sbgr_rating', true );

			if ( $rating > 0 && $rating <= 5 ) {
				echo '<span class="sbgr-stars">';
				echo str_repeat( '&#9733;', $rating );
				echo '<span class="sbgr-stars-off">' . str_repeat( '&#9733;', 5 - $rating ) . '</span>';
				echo '</span>';
			} else {
				echo '&mdash;';
			}
			break;

		case 'sbgr_excerpt':
			$post = get_post( $post_id );
			$text = $post ? trim( $post->post_content ) : '';

			if ( '' === $text ) {
				echo '<em class="sbgr-muted">Rating only, no words</em>';
			} else {
				echo esc_html( wp_trim_words( $text, 18 ) );
			}

			break;

		case 'sbgr_reply':
			$reply = trim( (string) get_post_meta( $post_id, 'sbgr_owner_answer', true ) );

			if ( '' === $reply ) {
				echo '<span class="sbgr-muted">&mdash;</span>';
			} else {
				echo esc_html( wp_trim_words( $reply, 14 ) );
			}
			break;

		case 'sbgr_source':
			$source = get_post_meta( $post_id, 'sbgr_source', true );
			echo 'outscraper' === $source ? 'Google' : 'Manual';
			break;

		case 'sbgr_business':
			$pid = get_post_meta( $post_id, 'sbgr_place_id', true );
			echo $pid ? esc_html( sbgr_business_name( $pid ) ) : '<span class="sbgr-muted">&mdash;</span>';
			break;

		case 'sbgr_date':
			$ts = (int) get_post_meta( $post_id, 'sbgr_timestamp', true );
			echo $ts ? esc_html( wp_date( 'j M Y', $ts ) ) : '&mdash;';
			break;
	}
}
// Other plugins add columns to every post type. Not on this screen.
add_filter( 'manage_posts_columns', 'sbgr_review_strip_foreign_columns', 999, 2 );
function sbgr_review_strip_foreign_columns( $columns, $post_type = '' ) {

	if ( 'sbgr_review' !== $post_type ) {
		return $columns;
	}

	$keep = array(
		'cb',
		'sbgr_avatar',
		'title',
		'sbgr_stars',
		'sbgr_excerpt',
		'sbgr_reply',
		'sbgr_source',
		'sbgr_date',
		'date',
	);

	return array_intersect_key( $columns, array_flip( $keep ) );
}

// Sorting on rating and review date.
add_filter( 'manage_edit-sbgr_review_sortable_columns', 'sbgr_review_sortable_columns' );
function sbgr_review_sortable_columns( $columns ) {
	$columns['sbgr_stars'] = 'sbgr_stars';
	$columns['sbgr_date']  = 'sbgr_date';
	$columns['sbgr_source'] = 'sbgr_source';
	$columns['sbgr_business'] = 'sbgr_business';
	return $columns;
}

add_action( 'pre_get_posts', 'sbgr_review_sort_query' );
function sbgr_review_sort_query( $query ) {

	if ( ! is_admin() || ! $query->is_main_query() ) {
		return;
	}

	if ( 'sbgr_review' !== $query->get( 'post_type' ) ) {
		return;
	}

	$orderby = $query->get( 'orderby' );

	if ( 'sbgr_stars' === $orderby ) {
		$query->set( 'meta_key', 'sbgr_rating' );
		$query->set( 'orderby', 'meta_value_num' );
	}

	if ( 'sbgr_date' === $orderby ) {
		$query->set( 'meta_key', 'sbgr_timestamp' );
		$query->set( 'orderby', 'meta_value_num' );
	}

	if ( 'sbgr_source' === $orderby ) {
		$query->set( 'meta_key', 'sbgr_source' );
		$query->set( 'orderby', 'meta_value' );
	}

	if ( 'sbgr_business' === $orderby ) {
		$query->set( 'meta_key', 'sbgr_place_id' );
		$query->set( 'orderby', 'meta_value' );
	}

	// Filters.
	$meta = array();

	$rating = isset( $_GET['sbgr_filter_rating'] ) ? (int) $_GET['sbgr_filter_rating'] : 0;

	if ( $rating >= 1 && $rating <= 5 ) {
		$meta[] = array(
			'key'     => 'sbgr_rating',
			'value'   => $rating,
			'type'    => 'NUMERIC',
			'compare' => '=',
		);
	}

	$source = isset( $_GET['sbgr_filter_source'] ) ? sanitize_key( $_GET['sbgr_filter_source'] ) : '';

	if ( 'outscraper' === $source ) {
		$meta[] = array(
			'key'     => 'sbgr_source',
			'value'   => 'outscraper',
			'compare' => '=',
		);
	} elseif ( 'manual' === $source ) {
		$meta[] = array(
			'relation' => 'OR',
			array(
				'key'     => 'sbgr_source',
				'value'   => 'outscraper',
				'compare' => '!=',
			),
			array(
				'key'     => 'sbgr_source',
				'compare' => 'NOT EXISTS',
			),
		);
	}

	$place_f = isset( $_GET['sbgr_filter_place'] ) ? sanitize_text_field( wp_unslash( $_GET['sbgr_filter_place'] ) ) : '';

	if ( $place_f ) {
		$meta[] = array(
			'key'     => 'sbgr_place_id',
			'value'   => $place_f,
			'compare' => '=',
		);
	}

	$reply = isset( $_GET['sbgr_filter_reply'] ) ? sanitize_key( $_GET['sbgr_filter_reply'] ) : '';

	if ( 'yes' === $reply ) {
		$meta[] = array(
			'key'     => 'sbgr_owner_answer',
			'value'   => '',
			'compare' => '!=',
		);
	} elseif ( 'no' === $reply ) {
		$meta[] = array(
			'key'     => 'sbgr_owner_answer',
			'compare' => 'NOT EXISTS',
		);
	}

	$text = isset( $_GET['sbgr_filter_text'] ) ? sanitize_key( $_GET['sbgr_filter_text'] ) : '';

	if ( 'has' === $text || 'none' === $text ) {
		$GLOBALS['sbgr_text_filter'] = $text;
		add_filter( 'posts_where', 'sbgr_review_text_where', 10, 2 );
	}

	if ( $meta ) {
		if ( count( $meta ) > 1 ) {
			$meta['relation'] = 'AND';
		}
		$query->set( 'meta_query', $meta );
	}
}

function sbgr_review_text_where( $where, $query ) {

	if ( 'sbgr_review' !== $query->get( 'post_type' ) ) {
		return $where;
	}

	global $wpdb;

	$mode = isset( $GLOBALS['sbgr_text_filter'] ) ? $GLOBALS['sbgr_text_filter'] : '';

	if ( 'has' === $mode ) {
		$where .= " AND TRIM({$wpdb->posts}.post_content) != '' ";
	} elseif ( 'none' === $mode ) {
		$where .= " AND TRIM({$wpdb->posts}.post_content) = '' ";
	}

	remove_filter( 'posts_where', 'sbgr_review_text_where', 10 );
	unset( $GLOBALS['sbgr_text_filter'] );

	return $where;
}

// Filter dropdowns above the list.
add_action( 'restrict_manage_posts', 'sbgr_review_admin_filters' );
function sbgr_review_admin_filters( $post_type ) {

	if ( 'sbgr_review' !== $post_type ) {
		return;
	}

	$rating = isset( $_GET['sbgr_filter_rating'] ) ? (int) $_GET['sbgr_filter_rating'] : 0;
	$source = isset( $_GET['sbgr_filter_source'] ) ? sanitize_key( $_GET['sbgr_filter_source'] ) : '';

	echo '<select name="sbgr_filter_rating">';
	echo '<option value="">All ratings</option>';

	for ( $i = 5; $i >= 1; $i-- ) {
		echo '<option value="' . $i . '"' . selected( $rating, $i, false ) . '>' . $i . ( 1 === $i ? ' star' : ' stars' ) . '</option>';
	}

	echo '</select>';

	$text = isset( $_GET['sbgr_filter_text'] ) ? sanitize_key( $_GET['sbgr_filter_text'] ) : '';

	echo '<select name="sbgr_filter_text">';
	echo '<option value="">With and without text</option>';
	echo '<option value="has"' . selected( $text, 'has', false ) . '>Has review text</option>';
	echo '<option value="none"' . selected( $text, 'none', false ) . '>No review text</option>';
	echo '</select>';

	$reply = isset( $_GET['sbgr_filter_reply'] ) ? sanitize_key( $_GET['sbgr_filter_reply'] ) : '';

	echo '<select name="sbgr_filter_reply">';
	echo '<option value="">Replied and not</option>';
	echo '<option value="yes"' . selected( $reply, 'yes', false ) . '>Has a reply</option>';
	echo '<option value="no"' . selected( $reply, 'no', false ) . '>No reply</option>';
	echo '</select>';
	$places = sbgr_businesses();
	$place  = isset( $_GET['sbgr_filter_place'] ) ? sanitize_text_field( wp_unslash( $_GET['sbgr_filter_place'] ) ) : '';

	echo '<select name="sbgr_filter_place">';
	echo '<option value="">All businesses</option>';

	foreach ( $places as $b ) {
		echo '<option value="' . esc_attr( $b['place_id'] ) . '"' . selected( $place, $b['place_id'], false ) . '>' . esc_html( $b['business_name'] ? $b['business_name'] : $b['place_id'] ) . '</option>';
	}

	echo '</select>';

	echo '<select name="sbgr_filter_source">';
	echo '<option value="">All sources</option>';
	echo '<option value="outscraper"' . selected( $source, 'outscraper', false ) . '>Google</option>';
	echo '<option value="manual"' . selected( $source, 'manual', false ) . '>Manual</option>';
	echo '</select>';
}
// Column styling.
add_action( 'admin_footer', 'sbgr_review_admin_column_css', 999 );
function sbgr_review_admin_column_css() {

	$screen = get_current_screen();

	if ( ! $screen || 'edit-sbgr_review' !== $screen->id ) {
		return;
	}
	?>
	<?php

	$active = array_filter( array(
		isset( $_GET['sbgr_filter_rating'] ) ? $_GET['sbgr_filter_rating'] : '',
		isset( $_GET['sbgr_filter_source'] ) ? $_GET['sbgr_filter_source'] : '',
		isset( $_GET['sbgr_filter_text'] ) ? $_GET['sbgr_filter_text'] : '',
		isset( $_GET['sbgr_filter_reply'] ) ? $_GET['sbgr_filter_reply'] : '',
		isset( $_GET['m'] ) && '0' !== $_GET['m'] ? $_GET['m'] : '',
		isset( $_GET['s'] ) ? $_GET['s'] : '',
		isset( $_GET['orderby'] ) ? $_GET['orderby'] : '',
	) );

	if ( ! $active ) {
		return;
	}

	$reset = admin_url( 'edit.php?post_type=sbgr_review' );
	?>
	<script>
	( function () {
		var submit = document.getElementById( 'post-query-submit' );

		if ( ! submit || document.getElementById( 'sbgr-reset-filters' ) ) {
			return;
		}

		var link = document.createElement( 'a' );
		link.id        = 'sbgr-reset-filters';
		link.className = 'button';
		link.href      = <?php echo wp_json_encode( $reset ); ?>;
		link.textContent = 'Reset Filters';
		link.style.marginLeft = '4px';

		submit.parentNode.insertBefore( link, submit.nextSibling );
	} )();
	</script>
	<?php
}
// ---------------------------------------------------------------
// Review details meta box
// ---------------------------------------------------------------
add_action( 'add_meta_boxes', 'sbgr_review_add_meta_box' );
function sbgr_review_add_meta_box() {
	add_meta_box(
		'sbgr_review_details',
		'Review Details',
		'sbgr_review_meta_box_html',
		'sbgr_review',
		'normal',
		'high'
	);
}

function sbgr_review_meta_box_html( $post ) {

	wp_nonce_field( 'sbgr_save_review', 'sbgr_review_nonce' );

	$rating    = (int) get_post_meta( $post->ID, 'sbgr_rating', true );
	$review_id = get_post_meta( $post->ID, 'sbgr_review_id', true );
	$ts        = (int) get_post_meta( $post->ID, 'sbgr_timestamp', true );
	$img       = get_post_meta( $post->ID, 'sbgr_author_image', true );
	$author_u  = get_post_meta( $post->ID, 'sbgr_author_url', true );
	$author_n  = get_post_meta( $post->ID, 'sbgr_author_reviews', true );
	$answer    = get_post_meta( $post->ID, 'sbgr_owner_answer', true );
	$link      = get_post_meta( $post->ID, 'sbgr_review_link', true );
	$images    = get_post_meta( $post->ID, 'sbgr_review_images', true );
	$source    = get_post_meta( $post->ID, 'sbgr_source', true );

	if ( ! $source ) {
		$source = $review_id ? 'outscraper' : 'manual';
	}

	$dt = $ts ? wp_date( 'Y-m-d\TH:i', $ts ) : '';
	?>

	<div class="sbgr-grid">

		<div>
			<label for="sbgr_rating">Star rating</label>
			<select name="sbgr_rating" id="sbgr_rating">
				<option value="">Select a rating</option>
				<?php for ( $i = 5; $i >= 1; $i-- ) : ?>
					<option value="<?php echo $i; ?>" <?php selected( $rating, $i ); ?>>
						<?php echo $i; ?> star<?php echo ( 1 === $i ) ? '' : 's'; ?>
					</option>
				<?php endfor; ?>
			</select>
			<p class="description">Also sets the Star Ratings term automatically.</p>
		</div>

		<div>
			<label for="sbgr_timestamp">Review date</label>
			<input type="datetime-local" name="sbgr_timestamp" id="sbgr_timestamp" value="<?php echo esc_attr( $dt ); ?>">
			<p class="description">Sets the post date, which controls ordering.</p>
		</div>

		<div>
			<label for="sbgr_author_url">Reviewer profile URL</label>
			<input type="url" name="sbgr_author_url" id="sbgr_author_url" value="<?php echo esc_attr( $author_u ); ?>">
		</div>

		<div>
			<label for="sbgr_author_reviews">Reviews by this person</label>
			<input type="number" name="sbgr_author_reviews" id="sbgr_author_reviews" value="<?php echo esc_attr( $author_n ); ?>" min="0">
		</div>

		<div class="sbgr-full">
			<label for="sbgr_author_image">Reviewer avatar URL
				<?php if ( $img ) : ?>
					<img src="<?php echo esc_url( $img ); ?>" class="sbgr-avatar" alt="" referrerpolicy="no-referrer">
				<?php endif; ?>
			</label>
			<input type="url" name="sbgr_author_image" id="sbgr_author_image" value="<?php echo esc_attr( $img ); ?>">
			<p class="description">Leave blank to fall back to an initial in the layout.</p>
		</div>

		<div class="sbgr-full">
			<label for="sbgr_owner_answer">Owner reply</label>
			<textarea name="sbgr_owner_answer" id="sbgr_owner_answer" rows="3"><?php echo esc_textarea( $answer ); ?></textarea>
		</div>

		<div>
			<label for="sbgr_review_link">Link to review on Google</label>
			<input type="url" name="sbgr_review_link" id="sbgr_review_link" value="<?php echo esc_attr( $link ); ?>">
		</div>

		<div>
			<label for="sbgr_source">Source</label>
			<select name="sbgr_source" id="sbgr_source">
				<option value="manual" <?php selected( $source, 'manual' ); ?>>Added manually</option>
				<option value="outscraper" <?php selected( $source, 'outscraper' ); ?>>Imported from Google</option>
			</select>
		</div>

		<div class="sbgr-full">
			<label for="sbgr_review_images">Photos attached to the review</label>
			<textarea name="sbgr_review_images" id="sbgr_review_images" rows="2"><?php echo esc_textarea( $images ); ?></textarea>
			<p class="description">One URL per line, or comma separated. Stored but not displayed yet.</p>
		</div>

		<?php $sbgr_place = get_post_meta( $post->ID, 'sbgr_place_id', true ); $sbgr_list = sbgr_businesses(); $sbgr_known = false; ?>
		<div>
			<label for="sbgr_place_id">Business</label>
			<select name="sbgr_place_id" id="sbgr_place_id">
				<option value="">Not set</option>
				<?php foreach ( $sbgr_list as $sbgr_b ) : ?>
					<?php if ( $sbgr_b['place_id'] === $sbgr_place ) { $sbgr_known = true; } ?>
					<option value="<?php echo esc_attr( $sbgr_b['place_id'] ); ?>" <?php selected( $sbgr_place, $sbgr_b['place_id'] ); ?>><?php echo esc_html( $sbgr_b['business_name'] ? $sbgr_b['business_name'] : $sbgr_b['place_id'] ); ?></option>
				<?php endforeach; ?>
				<?php if ( $sbgr_place && ! $sbgr_known ) : ?>
					<option value="<?php echo esc_attr( $sbgr_place ); ?>" selected><?php echo esc_html( $sbgr_place ); ?> (not configured)</option>
				<?php endif; ?>
			</select>
		</div>

		<div class="sbgr-full">
			<label for="sbgr_review_id">Google review ID</label>
			<input type="text" name="sbgr_review_id" id="sbgr_review_id" value="<?php echo esc_attr( $review_id ); ?>">
			<p class="description">Used to avoid importing the same review twice. Leave blank for reviews you add by hand.</p>
		</div>

	</div>
	<?php
}

// ---------------------------------------------------------------
// Save the meta box
// ---------------------------------------------------------------
add_action( 'save_post_sbgr_review', 'sbgr_review_save_meta_box', 10, 2 );
function sbgr_review_save_meta_box( $post_id, $post ) {

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( ! isset( $_POST['sbgr_review_nonce'] ) || ! wp_verify_nonce( $_POST['sbgr_review_nonce'], 'sbgr_save_review' ) ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	// Plain text fields.
	$text_fields = array(
		'sbgr_review_id'      => 'sanitize_text_field',
		'sbgr_author_image'   => 'esc_url_raw',
		'sbgr_author_url'     => 'esc_url_raw',
		'sbgr_review_link'    => 'esc_url_raw',
		'sbgr_source'         => 'sanitize_text_field',
		'sbgr_place_id'       => 'sanitize_text_field',
	);

	foreach ( $text_fields as $key => $sanitiser ) {
		if ( isset( $_POST[ $key ] ) ) {
			$value = call_user_func( $sanitiser, wp_unslash( $_POST[ $key ] ) );
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}
	}

	// Multi line fields.
	foreach ( array( 'sbgr_owner_answer', 'sbgr_review_images' ) as $key ) {
		if ( isset( $_POST[ $key ] ) ) {
			$value = sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) );
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}
	}

	// Reviews by this person.
	if ( isset( $_POST['sbgr_author_reviews'] ) ) {
		$n = (int) $_POST['sbgr_author_reviews'];
		if ( $n > 0 ) {
			update_post_meta( $post_id, 'sbgr_author_reviews', $n );
		} else {
			delete_post_meta( $post_id, 'sbgr_author_reviews' );
		}
	}

	// Rating, kept in sync with the taxonomy term.
	if ( isset( $_POST['sbgr_rating'] ) ) {
		$rating = (int) $_POST['sbgr_rating'];

		if ( $rating >= 1 && $rating <= 5 ) {
			update_post_meta( $post_id, 'sbgr_rating', $rating );
			wp_set_object_terms( $post_id, (string) $rating, 'sbgr_rating', false );
		} else {
			delete_post_meta( $post_id, 'sbgr_rating' );
			wp_set_object_terms( $post_id, array(), 'sbgr_rating', false );
		}
	}

	// Review date drives both the meta and the post date.
	if ( isset( $_POST['sbgr_timestamp'] ) && '' !== $_POST['sbgr_timestamp'] ) {

		$ts = strtotime( sanitize_text_field( wp_unslash( $_POST['sbgr_timestamp'] ) ) . ' ' . wp_timezone_string() );

		if ( $ts ) {
			update_post_meta( $post_id, 'sbgr_timestamp', $ts );

			// Direct write avoids recursion into save_post.
			global $wpdb;
			$wpdb->update(
				$wpdb->posts,
				array(
					'post_date'     => wp_date( 'Y-m-d H:i:s', $ts ),
					'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $ts ),
				),
				array( 'ID' => $post_id )
			);
			clean_post_cache( $post_id );
		}
	}
}

// Register the source field alongside the others.
add_action( 'init', 'sbgr_register_source_meta' );
function sbgr_register_source_meta() {
	register_post_meta( 'sbgr_review', 'sbgr_source', array(
		'type'          => 'string',
		'single'        => true,
		'show_in_rest'  => true,
		'auth_callback' => function() {
			return current_user_can( 'edit_posts' );
		},
	) );
}
