<?php
/**
 * Page versions above the limit of each page: counts them, with "apply" deletes through WordPress.
 * Autosaves are left alone, as WordPress itself does. Run by scripts/trim-revisions, goes to the server through stdin.
 */

global $wpdb;
const TRIM_DEFAULT = 10;

$apply   = in_array( 'apply', $args ?? [], true );
$limited = true !== WP_POST_REVISIONS && (int) WP_POST_REVISIONS >= 0;
if ( $apply && ! $limited ) {
	WP_CLI::error( 'Предел не задан: сначала wp config set WP_POST_REVISIONS 10 --raw' );
}
$size = fn() => (int) $wpdb->get_var( "SELECT SUM( LENGTH( post_content ) ) FROM $wpdb->posts WHERE post_type = 'revision'" );
$all  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'revision'" );
$was  = $size();
echo "Версий всего: $all, около ", size_format( $was, 1 ) ?: '0 B', '; предел: ', ! $limited ? 'не задан, считаю для ' . TRIM_DEFAULT : ( (int) WP_POST_REVISIONS ?: '0, версии не хранятся. ВНИМАНИЕ: лишними считаются все, --apply удалит каждую; нужны последние — сначала поставить предел 10' ), "\n";

$count = 0;
$bytes = 0;
foreach ( $wpdb->get_col( "SELECT DISTINCT post_parent FROM $wpdb->posts WHERE post_type = 'revision' AND post_parent > 0" ) as $id ) {
	$post = get_post( $id );
	$keep = $post ? ( $limited ? wp_revisions_to_keep( $post ) : TRIM_DEFAULT ) : -1;
	if ( $keep < 0 ) {
		continue;
	}
	$versions = array_filter( wp_get_post_revisions( $post, [ 'check_enabled' => false ] ), fn( $version ) => ! wp_is_post_autosave( $version ) );
	$old      = array_slice( $versions, $keep );
	$left     = 0;
	foreach ( $old as $version ) {
		$length = strlen( $version->post_content );
		if ( $apply && ! wp_delete_post_revision( $version ) ) {
			++$left;
			continue;
		}
		++$count;
		$bytes += $length;
	}
	if ( $old ) {
		echo "- {$post->post_type} «", $post->post_title ?: "ID $id", '»: ', count( $old ), $left ? ", не удалось: $left" : '', "\n";
	}
	wp_cache_flush_runtime();
}
echo $apply ? 'Удалено: ' : 'Лишних: ', $count, ', около ', size_format( $bytes, 1 ) ?: '0 B', $apply ? '' : '. Ничего не удалено', "\n";
