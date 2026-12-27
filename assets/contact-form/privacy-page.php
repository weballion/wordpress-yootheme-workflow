<?php
/**
 * Publish an empty privacy policy page and select it in WordPress. The untouched draft that WordPress makes on installation
 * is emptied and published, its text stays in a revision; any other existing page is left as is.
 *
 * Usage (from the WordPress root): wp eval-file <skill>/assets/contact-form/privacy-page.php [state | "Page title"]
 *   state: only print what there is now
 */

$current   = get_post( (int) get_option( 'wp_page_for_privacy_policy' ) ?: -1 ) ?: get_page_by_path( 'privacy-policy' );
$current   = $current && 'trash' !== $current->post_status ? $current : null;
// Only the draft of the installation has a GMT date; WordPress moves both dates of any other draft on every save.
$untouched = $current && 'draft' === $current->post_status && '0000-00-00 00:00:00' !== $current->post_date_gmt
	&& $current->post_modified === $current->post_date && ! wp_get_post_revisions( $current->ID );

if ( 'state' === ( $args[0] ?? '' ) ) {
	WP_CLI::line( match ( true ) {
		! $current => 'нет страницы: спросить',
		$untouched => 'черновик WordPress с шаблонным текстом: спросить',
		default    => "есть своя, статус {$current->post_status}: не спрашивать",
	} );
	return;
}
$current && ! $untouched && WP_CLI::error( "страница уже есть: {$current->ID}, «{$current->post_title}», статус {$current->post_status}" );

$saved = $current && $current->post_content ? _wp_put_post_revision( $current ) : 0;
is_wp_error( $saved ) && WP_CLI::error( 'прежний текст не сохранён, страница не изменена: ' . $saved->get_error_message() );

$title = $args[0] ?? ( $current ? $current->post_title : 'Политика конфиденциальности' );
$page  = [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => '' ];
$id    = $current ? wp_update_post( [ 'ID' => $current->ID ] + $page, true ) : wp_insert_post( [ 'post_name' => 'privacy-policy' ] + $page, true );
is_wp_error( $id ) && WP_CLI::error( $id->get_error_message() );
update_option( 'wp_page_for_privacy_policy', $id );
$saved && WP_CLI::log( "Прежний текст сохранён, вернуть: wp eval 'wp_restore_post_revision( $saved );' или в редакциях страницы." );
WP_CLI::success( "пустая страница $id: " . get_permalink( $id ) );
