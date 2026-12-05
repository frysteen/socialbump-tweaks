<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin Columns Pro: the review fields as column types of their own, so they
 * can be sorted, exported and filtered with ACP's Add Filter (a rating of 3
 * or more, say). The list's built in columns come from WordPress hooks,
 * which ACP can show but never filter, so its Add Filter only offered
 * Reviewer (Sam, 17 November 2026).
 *
 * They sit in a Google Reviews group in ACP's column list, on the review list
 * only. The column classes extend ACP's own, so they are only read in once ACP
 * asks for its column types; without ACP 7 none of this runs.
 */

add_action( 'ac/column/groups', 'sbgr_acp_group' );
function sbgr_acp_group( $groups ) {
	if ( class_exists( 'AC\Type\Group' ) && is_object( $groups ) && method_exists( $groups, 'add' ) ) {
		$groups->add( new AC\Type\Group( 'sbgr', 'Google Reviews', 15 ) );
	}
}

add_filter( 'ac/column/types', 'sbgr_acp_types', 10, 2 );
function sbgr_acp_types( $types, $table_screen = null ) {
	if ( ! class_exists( 'ACP\Column\AdvancedColumnFactory' ) || ! is_object( $table_screen ) || ! method_exists( $table_screen, 'get_post_type' ) ) {
		return $types;
	}

	if ( sbgr_Module::CPT !== (string) $table_screen->get_post_type() ) {
		return $types;
	}

	require_once SBGR_DIR . 'includes/sbgr-acp-columns.php';

	foreach ( sbgr_acp_column_classes() as $class ) {
		$types[] = $class;
	}

	return $types;
}
