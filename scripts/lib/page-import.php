<?php
/**
 * Create or update one page on prod from $transfer_data: path, page, old_md5 (content the plan was made for).
 */

$path     = $transfer_data['path'];
$new      = $transfer_data['page'];
$existing = get_page_by_path( $path, OBJECT, 'page' );
if ( ( $existing ? md5( $existing->post_content ) : '' ) !== $transfer_data['old_md5'] ) {
	WP_CLI::error( 'Страница на проде изменилась после сравнения.' );
}

$fields = [
	'post_title'    => $new['title'],
	'post_status'   => $new['status'],
	'post_excerpt'  => $new['excerpt'],
	'menu_order'    => $new['order'],
	'page_template' => $new['template'],
	'post_content'  => $new['content'],
];

kses_remove_filters(); // The YOOtheme layout lives in an HTML comment.
if ( $existing ) {
	$id = wp_update_post( wp_slash( [ 'ID' => $existing->ID ] + $fields ), true );
} else {
	$parent_path = dirname( $path );
	$parent      = '.' === $parent_path ? null : get_page_by_path( $parent_path, OBJECT, 'page' );
	if ( '.' !== $parent_path && ! $parent ) {
		WP_CLI::error( "На проде нет родительской страницы $parent_path: сначала перенести её." );
	}
	$id = wp_insert_post( wp_slash( [
		'post_type'   => 'page',
		'post_name'   => basename( $path ),
		'post_parent' => $parent ? $parent->ID : 0,
		'post_author' => get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] )[0] ?? 0,
	] + $fields ), true );
}

is_wp_error( $id ) && WP_CLI::error( $id->get_error_message() );
clean_post_cache( $id );
get_post( $id )->post_content === $new['content'] || WP_CLI::error( "Страница $id сохранена, но её макет отличается от исходного." );
$result = get_page_uri( $id ) === $path ? 'ok' : 'Адрес страницы получился другим: ' . get_page_uri( $id );
echo $transfer_marks[0], wp_json_encode( $result ), $transfer_marks[1];
