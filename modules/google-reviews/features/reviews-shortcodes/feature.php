<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Shortcodes page. Every shortcode the module offers, with its output on this site, ready to copy. On whenever the module is.
 */
return [
	'id'          => 'reviews-shortcodes',
	'title'       => 'Shortcodes',
	'description' => 'Every shortcode the module offers, with its output on this site, ready to copy.',
	'section'     => 'shortcodes',
	'always'      => true,

	'admin_page'  => [
		'title'  => 'Shortcodes',
		'render' => function ( $feature ) {
			sbgr_Module::render( 'sbgr_screen_shortcodes' );
		},
	],
];
