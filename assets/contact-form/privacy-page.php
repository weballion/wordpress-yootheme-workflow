<?php
/**
 * Publish an empty privacy policy page and select it in WordPress. An existing page is left as is.
 *
 * Usage (from the WordPress root): wp eval-file <skill>/assets/contact-form/privacy-page.php ["Page title"]
 */

$current = get_post( (int) get_option( 'wp_page_for_privacy_policy' ) ?: -1 ) ?: get_page_by_path( 'privacy-policy' );
$current && WP_CLI::error( "страница уже есть: {$current->ID}, «{$current->post_title}», статус {$current->post_status}" );

$id = wp_insert_post( [
	'post_type'   => 'page',
	'post_status' => 'publish',
	'post_title'  => $args[0] ?? 'Политика конфиденциальности',
	'post_name'   => 'privacy-policy',
], true );
is_wp_error( $id ) && WP_CLI::error( $id->get_error_message() );
update_option( 'wp_page_for_privacy_policy', $id );
WP_CLI::success( "пустая страница $id: " . get_permalink( $id ) );
