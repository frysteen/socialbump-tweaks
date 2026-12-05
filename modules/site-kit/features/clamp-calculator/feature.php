<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clamp Calculator (Sam, 5 December 2026). The only feature in its group, so
 * the group page is this page. Saving is an admin-post action, registered
 * here so it answers whatever the page shows.
 */
if ( ! function_exists( 'sb_site_kit_clamp_register' ) ) {
	function sb_site_kit_clamp_register() {
		require_once __DIR__ . '/class-sb-site-kit-clamp.php';
		SB_Site_Kit_Clamp::register();
	}

	add_action( 'admin_init', 'sb_site_kit_clamp_register' );
}

return [
	'id'          => 'clamp-calculator',
	'title'       => 'Clamp Calculator',
	'description' => 'Fluid size variables: a name and two sizes each, worked out as clamp() in rem. Saved into Bricks in a SocialBUMP category, or added to the site\'s CSS without Bricks.',
	'section'     => 'tools',
	'default'     => true,

	'admin_page'  => [
		'title'  => 'Clamp Calculator',
		'render' => function ( $module ) {
			require_once $module['path'] . 'class-sb-site-kit-clamp.php';

			SB_Site_Kit_Clamp::render_page( $module );
		},
	],

	// Without Bricks, prints the variables on the site.
	'boot'        => function ( $module ) {
		require_once $module['path'] . 'class-sb-site-kit-clamp.php';
		SB_Site_Kit_Clamp::boot();
	},
];
