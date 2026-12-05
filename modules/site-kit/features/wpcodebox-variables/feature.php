<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'id'          => 'wpcodebox-variables',
	'title'       => 'Variables in WPCodeBox',
	'description' => 'Suggests CSS variables as you type in WPCodeBox (after -- or inside var()) and inserts var(--name): on a Bricks site every global variable and palette colour, otherwise the Clamp Calculator\'s, plus Core Framework\'s where it is active.',
	'section'     => 'admin',
	'default'     => true,

	'unavailable' => function () {
		if ( defined( 'WPCODEBOX2_VERSION' ) ) {
			return '';
		}

		return function () {
			return __( 'Needs WPCodeBox 2.', 'sb-tweaks' );
		};
	},

	'boot'        => function ( $module ) {
		require_once $module['path'] . 'class-sb-site-kit-wpcodebox-variables.php';
		SB_Site_Kit_WPCodeBox_Variables::boot();
	},
];
