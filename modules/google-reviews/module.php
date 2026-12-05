<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Google Reviews: Google reviews pulled from Outscraper into the sbgr_review
 * post type, with business details, scheduled syncs, a backup file, the
 * [sb-reviews] shortcode and Elementor dynamic tags.
 *
 * Ported from the WPCodeBox snippet SocialBUMP Google Reviews (36 on
 * epoxyflooringco.com.au), November 2026. Every name saved on a site keeps
 * the snippet's: the post type sbgr_review, the taxonomy sbgr_rating, the
 * sbgr_* fields and options, the sbgr_scheduled_sync event, the shortcode
 * sb-reviews, the Elementor tags sbgr-review-* and the Elementor query IDs
 * five_star_reviews and five_star_reviews_all. So a site moves from the
 * snippet by switching it off and this module on. Code names are sbgr_ (Sam).
 */
if ( ! defined( 'SBGR_DIR' ) ) {
	define( 'SBGR_DIR', plugin_dir_path( __FILE__ ) );
	define( 'SBGR_URL', SB_TWEAKS_URL . 'modules/google-reviews/' );
}

require_once SBGR_DIR . 'includes/class-sbgr-module.php';

return [
	'id'          => 'google_reviews',
	'title'       => 'Google Reviews',
	'description' => 'Google reviews pulled into the site from Outscraper, kept up to date on a schedule, with business details, a shortcode and Elementor tags.',
	'heading'     => 'Google Reviews',

	// Its pages use the SocialBUMP UI tokens, so dark mode is on.
	'ui_ready'    => true,

	'groups'      => [
		'businesses' => [
			'title'       => 'Businesses',
			'description' => 'The Google businesses this site pulls reviews from.',
		],
		'settings'   => [
			'title'       => 'Settings',
			'description' => 'The Outscraper key, syncing, the backup file and resets.',
		],
		'shortcodes' => [
			'title'       => 'Shortcodes',
			'description' => 'Every shortcode, ready to copy.',
		],
	],

	// The reviews list first, so the menu opens on it.
	'nav'         => [
		'edit.php?post_type=sbgr_review' => 'Reviews',
	],

	'menu'        => [
		'slug'       => sbgr_Module::SLUG,
		'label'      => 'SB Google Reviews',
		'page_title' => 'SocialBUMP Google Reviews',
		'features'   => false,
	],

	'bar'         => [
		'id'    => 'google-reviews',
		'label' => 'Google Reviews',
	],

	'prompt'      => 'You are picking up work on the Google Reviews module of SocialBUMP Tweaks, a WordPress plugin. Everything is developed on the hub, plugins.socialbump.com.au, which you reach through its Novamira MCP connector. Before changing anything, read wp-content/plugins/socialbump-tweaks/modules/google-reviews/docs/context.md for this module, and wp-content/plugins/socialbump-tweaks/docs/context.md for the framework it runs on. Keep the module notes current: when you change how something works or learn something the hard way, write it there in the same session. Tell me what you have read before you start, and before you finish, bring the notes up to date and tell me exactly what you added or corrected.',

	'boot'        => function ( $context ) {
		sbgr_Module::boot( $context );
	},
];
