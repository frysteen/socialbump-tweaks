<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'id'          => 'css-calc-wrap',
	'title'       => 'Auto calc() in CSS',
	'description' => 'In the builder\'s CSS editors (Bricks\' Custom CSS and Advanced Themer\'s), maths such as var(--space-m) * 1.1 is wrapped in calc() when you type ; or leave the line. Ctrl or Cmd+Z takes the wrap off.',
	'type'        => 'tweak',
	'section'     => 'builder',
	'default'     => true,

	'boot'        => function ( $module ) {
		require_once $module['path'] . 'class-sb-bricks-calc-wrap.php';
		SB_Bricks_Calc_Wrap::boot();
	},
];
