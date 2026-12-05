<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elementor dynamic tags.
 *
 * Ported from the WPCodeBox snippet SocialBUMP Google Reviews (36 on
 * epoxyflooringco.com.au), November 2026. Loaded by sbgr_Module::load().
 */

function sbgr_field_choices() {

	return array(
		'sbgr_rating'         => 'Star rating (number)',
		'sbgr_timestamp'      => 'Review date (unix time)',
		'sbgr_author_image'   => 'Reviewer avatar URL',
		'sbgr_author_url'     => 'Reviewer profile URL',
		'sbgr_author_reviews' => 'Reviews by this person (number)',
		'sbgr_owner_answer'   => 'Owner reply',
		'sbgr_review_link'    => 'Link to review on Google',
		'sbgr_review_images'  => 'Photos attached to the review',
		'sbgr_source'         => 'Source',
	);
}

add_action( 'elementor/dynamic_tags/register', 'sbgr_register_elementor_tag' );
function sbgr_register_elementor_tag( $dynamic_tags ) {

	if ( ! class_exists( '\\Elementor\\Core\\DynamicTags\\Tag' )
		|| ! class_exists( '\\Elementor\\Modules\\DynamicTags\\Module' )
		|| ! class_exists( '\\Elementor\\Controls_Manager' )
		|| ! is_object( $dynamic_tags )
		|| ! method_exists( $dynamic_tags, 'register' ) ) {
		return;
	}

	if ( ! class_exists( 'sbgr_Review_Field_Tag' ) ) {

		class sbgr_Review_Field_Tag extends \Elementor\Core\DynamicTags\Tag {

			public function get_name() {
				return 'sbgr-review-field';
			}

			public function get_title() {
				return 'Google Review Field';
			}

			public function get_group() {
				return array( 'post' );
			}

			public function get_categories() {
				return array(
					\Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY,
					\Elementor\Modules\DynamicTags\Module::NUMBER_CATEGORY,
					\Elementor\Modules\DynamicTags\Module::URL_CATEGORY,
					\Elementor\Modules\DynamicTags\Module::POST_META_CATEGORY,
				);
			}

			protected function register_controls() {

				$this->add_control(
					'sbgr_key',
					array(
						'label'   => 'Field',
						'type'    => \Elementor\Controls_Manager::SELECT,
						'options' => sbgr_field_choices(),
						'default' => 'sbgr_rating',
					)
				);

				$this->add_control(
					'sbgr_format',
					array(
						'label'   => 'Format',
						'type'    => \Elementor\Controls_Manager::SELECT,
						'options' => array(
							'raw'    => 'As stored',
							'date'   => 'Date (for the review date)',
							'ago'    => 'Time ago (for the review date)',
							'first'  => 'First item only (for photos)',
						),
						'default' => 'raw',
					)
				);

				$this->add_control(
					'sbgr_avatar_size',
					array(
						'label'       => 'Avatar size in pixels',
						'type'        => \Elementor\Controls_Manager::NUMBER,
						'default'     => 96,
						'condition'   => array( 'sbgr_key' => 'sbgr_author_image' ),
					)
				);
			}

			public function render() {

				$key = $this->get_settings( 'sbgr_key' );

				if ( ! $key ) {
					return;
				}

				$value = get_post_meta( get_the_ID(), $key, true );

				if ( '' === $value || null === $value ) {
					return;
				}

				$format = $this->get_settings( 'sbgr_format' );

				if ( 'sbgr_author_image' === $key ) {
					$size  = (int) $this->get_settings( 'sbgr_avatar_size' );
					$value = sbgr_avatar_url( $value, $size ? $size : 96 );
				}

				if ( 'sbgr_timestamp' === $key && 'date' === $format ) {
					$value = wp_date( get_option( 'date_format' ), (int) $value );
				} elseif ( 'sbgr_timestamp' === $key && 'ago' === $format ) {
					$value = human_time_diff( (int) $value ) . ' ago';
				}

				if ( 'sbgr_review_images' === $key && 'first' === $format ) {
					$parts = preg_split( '/[\r\n,]+/', $value );
					$value = $parts ? trim( $parts[0] ) : '';
				}

				if ( 'sbgr_source' === $key ) {
					$value = ( 'outscraper' === $value ) ? 'Google' : 'Manual';
				}

				echo wp_kses_post( $value );
			}
		}
	}

	if ( ! class_exists( 'sbgr_Review_Stat_Tag' ) ) {

		class sbgr_Review_Stat_Tag extends \Elementor\Core\DynamicTags\Tag {

			public function get_name() {
				return 'sbgr-review-stat';
			}

			public function get_title() {
				return 'Google Reviews Stat';
			}

			public function get_group() {
				return array( 'site' );
			}

			public function get_categories() {
				return array(
					\Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY,
					\Elementor\Modules\DynamicTags\Module::NUMBER_CATEGORY,
					\Elementor\Modules\DynamicTags\Module::URL_CATEGORY,
					\Elementor\Modules\DynamicTags\Module::POST_META_CATEGORY,
				);
			}

			protected function register_controls() {

				$this->add_control(
					'sbgr_stat',
					array(
						'label'   => 'Stat',
						'type'    => \Elementor\Controls_Manager::SELECT,
						'options' => array(
							'rating'            => 'Average rating',
							'total'             => 'Total reviews on Google',
							'stored'            => 'Reviews stored on this site',
							'reviews_link'      => 'Link to all reviews on Google',
							'write_review_link' => 'Link to leave a review',
							'last_sync'         => 'Date of last sync',
							'count_5'           => 'Number of 5 star reviews',
							'count_4'           => 'Number of 4 star reviews',
							'count_3'           => 'Number of 3 star reviews',
							'count_2'           => 'Number of 2 star reviews',
							'count_1'           => 'Number of 1 star reviews',
						),
						'default' => 'rating',
					)
				);

				$sbgr_places = array( '' => 'All businesses' );

				foreach ( sbgr_businesses() as $sbgr_b ) {
					$sbgr_places[ $sbgr_b['place_id'] ] = $sbgr_b['business_name'] ? $sbgr_b['business_name'] : $sbgr_b['place_id'];
				}

				$this->add_control(
					'sbgr_place',
					array(
						'label'   => 'Business',
						'type'    => \Elementor\Controls_Manager::SELECT,
						'options' => $sbgr_places,
						'default' => '',
					)
				);

				$this->add_control(
					'sbgr_decimals',
					array(
						'label'     => 'Decimal places',
						'type'      => \Elementor\Controls_Manager::NUMBER,
						'default'   => 1,
						'min'       => 0,
						'max'       => 2,
						'condition' => array( 'sbgr_stat' => 'rating' ),
					)
				);
			}

			public function render() {

				$stat = $this->get_settings( 'sbgr_stat' );

				if ( ! $stat ) {
					return;
				}

				$atts = array( 'option' => $stat );

				$place = $this->get_settings( 'sbgr_place' );

				if ( $place ) {
					$atts['place_id'] = $place;
				}

				if ( 'rating' === $stat ) {
					$dp = $this->get_settings( 'sbgr_decimals' );
					$atts['decimals'] = ( '' === $dp || null === $dp ) ? 1 : (int) $dp;
				}

				echo wp_kses_post( sbgr_shortcode( $atts ) );
			}
		}
	}

	if ( class_exists( '\Elementor\Core\DynamicTags\Data_Tag' ) && ! class_exists( 'sbgr_Review_Avatar_Tag' ) ) {

		class sbgr_Review_Avatar_Tag extends \Elementor\Core\DynamicTags\Data_Tag {

			public function get_name() {
				return 'sbgr-review-avatar';
			}

			public function get_title() {
				return 'Google Review Avatar';
			}

			public function get_group() {
				return array( 'post' );
			}

			public function get_categories() {
				return array( \Elementor\Modules\DynamicTags\Module::IMAGE_CATEGORY );
			}

			protected function register_controls() {

				$this->add_control(
					'sbgr_avatar_size',
					array(
						'label'   => 'Avatar size in pixels',
						'type'    => \Elementor\Controls_Manager::NUMBER,
						'default' => 128,
					)
				);
			}

			public function get_value( array $options = array() ) {

				$url = get_post_meta( get_the_ID(), 'sbgr_author_image', true );

				if ( ! $url ) {
					return array( 'id' => 0, 'url' => '' );
				}

				$size = (int) $this->get_settings( 'sbgr_avatar_size' );

				return array(
					'id'  => 0,
					'url' => sbgr_avatar_url( $url, $size ? $size : 128 ),
				);
			}
		}
	}

	$dynamic_tags->register( new sbgr_Review_Field_Tag() );
	$dynamic_tags->register( new sbgr_Review_Stat_Tag() );

	if ( class_exists( 'sbgr_Review_Avatar_Tag' ) ) {
		$dynamic_tags->register( new sbgr_Review_Avatar_Tag() );
	}
}

// Outscraper hands back a reviews link carrying q=* which filters the page down to nothing.
function sbgr_clean_reviews_link( $url ) {

	if ( ! $url ) {
		return '';
	}

	$parts = wp_parse_url( $url );

	if ( empty( $parts['query'] ) ) {
		return $url;
	}

	parse_str( $parts['query'], $args );

	unset( $args['q'], $args['authuser'] );

	$base = ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' . $parts['host'] . ( isset( $parts['path'] ) ? $parts['path'] : '' );

	return $args ? add_query_arg( $args, $base ) : $base;
}

// Resize a Google avatar URL by rewriting its size parameter.
function sbgr_avatar_url( $url, $size = 96 ) {

	if ( ! $url ) {
		return '';
	}

	$size = max( 16, min( 512, (int) $size ) );

	return preg_replace( '/=s\d+/', '=s' . $size, $url );
}

// ---------------------------------------------------------------
// [sb-reviews] shortcode
// ---------------------------------------------------------------
