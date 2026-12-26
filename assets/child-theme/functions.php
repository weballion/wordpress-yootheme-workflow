<?php
/**
 * Child theme of the project: appearance only.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Site styles, versioned by file time. css/custom.css of YOOtheme is not used: it is versioned by the theme
 * version, and browsers keep the old copy after an edit.
 */
add_action( 'wp_enqueue_scripts', function () {
	foreach ( [ 'site' ] as $name ) {
		$file = "/css/$name.css";
		wp_enqueue_style( "site-project-$name", get_stylesheet_directory_uri() . $file, [], filemtime( get_stylesheet_directory() . $file ) );
	}
}, 20 );

/**
 * Contact Form 7: spacing comes from the form markup, without automatic paragraphs.
 */
add_filter( 'wpcf7_autop_or_not', '__return_false' );
