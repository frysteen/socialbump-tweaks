<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Settings page. The Outscraper key, current status, syncing every business, sync settings, the backup file, the preview and the danger zone. On whenever the module is.
 */
return [
	'id'          => 'reviews-settings',
	'title'       => 'Settings',
	'description' => 'The Outscraper key, current status, syncing every business, sync settings, the backup file, the preview and the danger zone.',
	'section'     => 'settings',
	'always'      => true,

	'admin_page'  => [
		'title'  => 'Settings',
		'render' => function ( $feature ) {
			sbgr_Module::render( 'sbgr_screen_settings' );
		},
	],
];
