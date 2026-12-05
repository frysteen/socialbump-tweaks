<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Auto calc() in the builder's CSS editors (Sam, 5 December 2026).
 *
 * Advanced Themer wraps maths in calc() in the panel's input fields when you
 * leave them, but not in a code editor. Bricks' Custom CSS box and AT's own
 * CSS editors are all CodeMirror 5 (Bricks bundles its own copy, AT ships
 * another), and CodeMirror 5 leaves each editor on its wrapper element
 * (.CodeMirror's CodeMirror property), so one script handles them all: it
 * watches the page for editors and listens to each one's inputRead.
 *
 * When ; is typed at the end of a declaration in a CSS, SCSS, Sass or Less
 * editor, and the value is one maths expression (operands joined by * or /,
 * or + and - with a space either side, each operand a number, a length,
 * var() or another function), the value is wrapped in calc(). Left alone:
 * values already in calc(), clamp(), min() or max(); shorthands such as
 * 0 var(--x) * 2; and properties where / or spaces are their own syntax
 * (font, grid-*, aspect-ratio, border radii, background, mask, border-image,
 * src, content, inset, transition, animation). !important stays outside.
 * The wrap is its own undo step (origin sbcalc).
 */
class SB_Bricks_Calc_Wrap {

	public static function boot() {
		add_action( 'wp_footer', [ __CLASS__, 'script' ] );
	}

	/** In the builder's main window only, for people who can edit. */
	public static function script() {
		if ( ! function_exists( 'bricks_is_builder_main' ) || ! bricks_is_builder_main() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$file = __DIR__ . '/calc-wrap.js';

		if ( is_readable( $file ) ) {
			echo '<script>' . file_get_contents( $file ) . '</script>' . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput, WordPress.WP.AlternativeFunctions -- our own script file.
		}
	}
}
