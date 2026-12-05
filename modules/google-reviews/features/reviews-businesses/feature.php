<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Businesses page. The Google businesses this site pulls reviews from: details, links, syncing one business, checking for reviews Google has removed, and adding another. On whenever the module is.
 */
return [
	'id'          => 'reviews-businesses',
	'title'       => 'Businesses',
	'description' => 'The Google businesses this site pulls reviews from: details, links, syncing one business, checking for reviews Google has removed, and adding another.',
	'section'     => 'businesses',
	'always'      => true,

	'admin_page'  => [
		'title'  => 'Businesses',
		'render' => function ( $feature ) {
			sbgr_Module::render( 'sbgr_screen_businesses' );
		},
	],
];
