<?php
/**
 * Print the site address and all pages as JSON, by path. Runs on both sites.
 */

$pages = [];
$info  = [];
foreach ( get_posts( [ 'post_type' => 'page', 'post_status' => [ 'publish', 'draft', 'pending', 'private', 'future' ], 'numberposts' => -1, 'orderby' => 'menu_order title', 'order' => 'ASC' ] ) as $page ) {
	if ( ! $page->post_name ) {
		continue; // A draft that has no address yet.
	}
	$path           = get_page_uri( $page );
	$pages[ $path ] = [
		'title'    => $page->post_title,
		'status'   => $page->post_status,
		'excerpt'  => $page->post_excerpt,
		'order'    => $page->menu_order,
		'template' => get_page_template_slug( $page ) ?: 'default',
		'content'  => $page->post_content,
	];
	// Only when they matter, so that fingerprints of ordinary pages stay the same. The password itself is never printed.
	'future' === $page->post_status && $pages[ $path ]['date'] = $page->post_date_gmt;
	$page->post_password && $pages[ $path ]['password'] = true;
	$info[ $path ] = [
		'url'      => get_permalink( $page ),
		'modified' => $page->post_modified,
		'image'    => has_post_thumbnail( $page ),
		'seo'      => (bool) preg_grep( '/^(rank_math_(title|description)|_yoast_wpseo_(title|metadesc))$/', array_keys( get_post_meta( $page->ID ) ) ),
	];
}

echo $transfer_marks[0], wp_json_encode( [ 'home' => home_url(), 'page' => (object) $pages, 'info' => (object) $info ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), $transfer_marks[1];
