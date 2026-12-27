<?php
/**
 * Create or update pages from $transfer_data: values (path => JSON), md5 (path => md5 of the content the plan was made for),
 * where (words for this site), dry (only check that parents exist).
 */

$values = array_map( fn( $json ) => json_decode( $json, true ), $transfer_data['values'] );
uksort( $values, fn( $a, $b ) => substr_count( $a, '/' ) <=> substr_count( $b, '/' ) ); // Parents first.
$find = fn( $path ) => get_page_by_path( $path, OBJECT, 'page' );

foreach ( $values as $path => $new ) {
	$page = $find( $path );
	if ( ( $page ? md5( $page->post_content ) : '' ) !== $transfer_data['md5'][ $path ] ) {
		WP_CLI::error( "Страница $path изменилась после сравнения." );
	}
	$parent = dirname( $path );
	if ( ! $page && '.' !== $parent && ! isset( $values[ $parent ] ) && ! $find( $parent ) ) {
		WP_CLI::error( "Нет родительской страницы $parent ({$transfer_data['where']}): перенести её раньше или вместе с этой." );
	}
}

$wrong = [];
kses_remove_filters(); // The YOOtheme layout lives in an HTML comment.
foreach ( $transfer_data['dry'] ? [] : $values as $path => $new ) {
	$page   = $find( $path );
	$fields = [
		'post_title'    => $new['title'],
		'post_status'   => $new['status'],
		'post_excerpt'  => $new['excerpt'],
		'menu_order'    => $new['order'],
		'page_template' => $new['template'],
		'post_content'  => $new['content'],
	];
	if ( 'future' === $new['status'] ) {
		$fields += [ 'post_date' => get_date_from_gmt( $new['date'] ), 'post_date_gmt' => $new['date'], 'edit_date' => true ];
	} elseif ( $page && 'future' === $page->post_status ) { // With the old date WordPress would keep it scheduled.
		$fields += [ 'post_date' => current_time( 'mysql' ), 'post_date_gmt' => current_time( 'mysql', true ), 'edit_date' => true ];
	}
	if ( $page ) {
		$id = wp_update_post( wp_slash( [ 'ID' => $page->ID ] + $fields ), true );
	} else {
		$id = wp_insert_post( wp_slash( [
			'post_type'   => 'page',
			'post_name'   => basename( $path ),
			'post_parent' => $find( dirname( $path ) )->ID ?? 0,
			'post_author' => get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] )[0] ?? 0,
		] + $fields ), true );
	}
	is_wp_error( $id ) && WP_CLI::error( "$path: " . $id->get_error_message() );
	clean_post_cache( $id );
	if ( get_page_uri( $id ) !== $path || get_post( $id )->post_content !== $new['content'] ) {
		$wrong[] = "$path сохранена не так, адрес: " . get_page_uri( $id );
	}
}
echo $transfer_marks[0], wp_json_encode( $wrong ? implode( '; ', $wrong ) : 'ok' ), $transfer_marks[1];
