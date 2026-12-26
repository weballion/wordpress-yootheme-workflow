<?php
/**
 * Empty alt of a featured image is the title of its post. Output only: the media library is not changed,
 * and an alt filled there wins.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'post_thumbnail_id', 'site_project_alt_remember', 10, 2 );
add_filter( 'get_post_metadata', 'site_project_alt', 10, 3 );

/**
 * Titles of the posts whose featured images were requested: [ image ID => title ].
 */
function site_project_alt_titles( int $image = 0, string $title = '' ): array {
	static $titles = [];
	if ( $image ) {
		$titles[ $image ] = $title;
	}
	return $titles;
}

/**
 * Remember the post of a featured image.
 */
function site_project_alt_remember( $image, $post ) {
	if ( $image && ! is_admin() ) {
		site_project_alt_titles( (int) $image, wp_strip_all_tags( get_the_title( $post ) ) );
	}
	return $image;
}

/**
 * The title instead of an empty alt.
 */
function site_project_alt( $value, $image, $key ) {
	$title = '_wp_attachment_image_alt' === $key ? ( site_project_alt_titles()[ $image ] ?? '' ) : '';
	if ( '' === $title || '' !== trim( get_post_meta( $image )[ $key ][0] ?? '' ) ) {
		return $value;
	}
	return [ $title ];
}
