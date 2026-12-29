<?php
/**
 * Images of the media library that are not used on the site. Search only: nothing is changed or deleted.
 * In doubt an image counts as used.
 */

defined( 'ABSPATH' ) || exit;

if ( is_admin() ) {
	require SITE_PROJECT_DIR . '/includes/unused-images-card.php';
}

/**
 * IDs of the images found nowhere: neither by ID nor by file name.
 */
function site_project_unused_images(): array {
	$values = site_project_image_places();
	$text   = site_project_plain_paths( implode( "\n", $values ) );
	$used   = site_project_used_ids( $values );
	$images = get_posts( [ 'post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => -1, 'fields' => 'ids' ] );
	return array_values( array_filter( $images, fn( $id ) => ! isset( $used[ $id ] ) && ! site_project_file_in_text( $id, $text ) ) );
}

/**
 * Everything an image can be used in: texts and builder layouts, descriptions of categories, comments, covers of video,
 * fields, settings, files of the child theme.
 */
function site_project_image_places(): array {
	global $wpdb;
	$files = array_merge( ...array_values( array_map(
		fn( $type ) => array_values( wp_get_theme()->get_files( $type, -1 ) ),
		[ 'php', 'css', 'less', 'js', 'json', 'html' ]
	) ) );
	return array_merge(
		$wpdb->get_col( "SELECT CONCAT( post_content, '\n', post_excerpt ) FROM $wpdb->posts WHERE post_type <> 'revision'" ),
		$wpdb->get_col( "SELECT description FROM $wpdb->term_taxonomy WHERE description <> ''" ),
		$wpdb->get_col( "SELECT comment_content FROM $wpdb->comments" ),
		$wpdb->get_col( "SELECT meta_value FROM $wpdb->commentmeta WHERE meta_value <> ''" ),
		$wpdb->get_col( "SELECT meta_value FROM $wpdb->postmeta WHERE meta_key = '_thumbnail_id'" ),
		$wpdb->get_col( "SELECT meta_value FROM $wpdb->postmeta JOIN $wpdb->posts ON ID = post_id WHERE post_type NOT IN ( 'attachment', 'revision' ) AND meta_value <> ''" ),
		$wpdb->get_col( "SELECT meta_value FROM $wpdb->termmeta WHERE meta_value <> ''" ),
		$wpdb->get_col( "SELECT meta_value FROM $wpdb->usermeta WHERE meta_value <> ''" ),
		$wpdb->get_col( "SELECT option_value FROM $wpdb->options WHERE option_name NOT LIKE '%\_transient\_%' AND option_value <> ''" ),
		array_map( 'file_get_contents', $files )
	);
}

/**
 * Text with file names as they are on disk: without JSON and URL escaping.
 */
function site_project_plain_paths( string $text ): string {
	$text = preg_replace_callback( '/\\\\u([0-9a-f]{4})/i', fn( $m ) => mb_chr( hexdec( $m[1] ), 'UTF-8' ) ?: '', $text );
	return rawurldecode( str_replace( '\\/', '/', $text ) );
}

/**
 * IDs in fields and settings (a number, a list "1,2,3", an array) and in texts (wp-image-1, ids="1,2", "id":1).
 */
function site_project_used_ids( array $values ): array {
	$ids = [];
	foreach ( $values as $value ) {
		$data = is_serialized( $value ) ? [ unserialize( $value, [ 'allowed_classes' => false ] ) ] : [ $value ];
		array_walk_recursive( $data, function ( $item ) use ( &$ids ) {
			if ( is_scalar( $item ) && preg_match( '/^\d+(\s*,\s*\d+)*$/', (string) $item ) ) {
				array_push( $ids, ...wp_parse_id_list( (string) $item ) );
			}
		} );
		preg_match_all( '/(?:wp-image-|attachment_id=|\bids?\\\\?["\']?\s*[:=]\s*\\\\?["\']?\[?)([\d,\s]+)/i', $value, $found );
		array_push( $ids, ...wp_parse_id_list( implode( ',', $found[1] ) ) );
	}
	return array_flip( $ids );
}

/**
 * Whether the text has the file of the image, its original, a thumbnail or the file from before editing in the library.
 */
function site_project_file_in_text( int $id, string $text ): bool {
	$file  = (string) get_post_meta( $id, '_wp_attached_file', true );
	$names = [ preg_replace( '/(-scaled|-rotated|-e\d{10,})*\.\w+$/', '', $file ) ];
	foreach ( (array) get_post_meta( $id, '_wp_attachment_backup_sizes', true ) as $size ) {
		if ( ! empty( $size['file'] ) ) {
			$names[] = ltrim( dirname( $file ) . '/', './' ) . preg_replace( '/(-scaled|-rotated|-e\d{10,}|-\d+x\d+)*\.\w+$/', '', $size['file'] );
		}
	}
	$names = implode( '|', array_map( fn( $name ) => preg_quote( $name, '~' ), array_unique( $names ) ) );
	return (bool) preg_match( "~($names)(-scaled|-rotated|-e\d{10,}|-\d+x\d+)*\.~", $text );
}
