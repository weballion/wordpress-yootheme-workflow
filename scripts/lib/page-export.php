<?php
/**
 * Print the site address and one page as JSON, page is null if there is none. Runs on both sites.
 */

$page = get_page_by_path( $transfer_data['path'], OBJECT, 'page' );

echo $transfer_marks[0], wp_json_encode( [
	'home' => home_url(),
	'page' => $page ? [
		'title'    => $page->post_title,
		'status'   => $page->post_status,
		'excerpt'  => $page->post_excerpt,
		'order'    => $page->menu_order,
		'template' => get_page_template_slug( $page ) ?: 'default',
		'content'  => $page->post_content,
	] : null,
	'info' => $page ? [
		'url'      => get_permalink( $page ),
		'modified' => $page->post_modified,
		'image'    => has_post_thumbnail( $page ),
		'seo'      => (bool) preg_grep( '/^(rank_math_(title|description)|_yoast_wpseo_(title|metadesc))$/', array_keys( get_post_meta( $page->ID ) ) ),
	] : null,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), $transfer_marks[1];
