<?php
/**
 * Card "Старые версии страниц": deletes page versions above the limit by a button. Only for sites where commands do not
 * run on the server, elsewhere Claude does it with scripts/trim-revisions. Autosaves are left alone.
 */

defined( 'ABSPATH' ) || exit;

const SITE_PROJECT_VERSIONS_KEEP  = 10;
const SITE_PROJECT_VERSIONS_BATCH = 200;

add_action( 'admin_post_site_project_old_versions', 'site_project_old_versions_delete' );

/**
 * How many versions of a page stay: the limit of the site, or 10 when there is none.
 */
function site_project_versions_keep( WP_Post $post ): int {
	$keep = wp_revisions_to_keep( $post );
	return $keep < 0 ? SITE_PROJECT_VERSIONS_KEEP : $keep;
}

/**
 * Pages with versions above the limit: ID => how many are extra.
 */
function site_project_old_versions(): array {
	global $wpdb;
	$extra = [];
	foreach ( $wpdb->get_results( "SELECT post_parent AS id, COUNT(*) AS number FROM $wpdb->posts WHERE post_type = 'revision' AND post_parent > 0 AND post_name NOT LIKE '%-autosave-v1' GROUP BY post_parent" ) as $row ) {
		$post = get_post( $row->id );
		if ( $post && $row->number > site_project_versions_keep( $post ) ) {
			$extra[ $post->ID ] = $row->number - site_project_versions_keep( $post );
		}
	}
	return $extra;
}

/**
 * The card. Nothing extra and nothing just deleted: no card.
 */
function site_project_old_versions_card(): void {
	$left    = array_sum( site_project_old_versions() );
	$deleted = absint( $_GET['old-versions'] ?? 0 );
	if ( ! $left && ! $deleted ) {
		return;
	}
	echo '<div class="site-dash__card" id="old-versions"><h2>Старые версии страниц</h2>';
	$deleted && printf( '<p><b>Удалено: %d.</b> %s</p>', $deleted, $left ? 'Осталось ещё, нажмите кнопку снова.' : 'Лишних больше нет. Откройте несколько страниц и проверьте, что всё на месте.' );
	if ( $left ) {
		printf( '<p>Лишних на %s: <b>%d</b>. Кнопка чистит только этот сайт. %s Сами страницы не изменятся. <b>Удалённое не вернуть.</b></p>', esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ), $left, WP_POST_REVISIONS ? 'У каждой страницы останутся последние версии в пределах лимита.' : '<b>Хранение версий выключено, поэтому удалятся все.</b> Нужны последние — сначала поставьте предел 10 в <code>wp-config.php</code>.' );
		( true === WP_POST_REVISIONS || (int) WP_POST_REVISIONS < 0 ) && print( '<p class="site-dash__muted">Предел не задан, поэтому оставлю по 10. Чтобы версии не накопились снова, в <code>wp-config.php</code> нужна строка <code>define( \'WP_POST_REVISIONS\', 10 );</code></p>' );
		printf( '<form method="post" action="%s"><input type="hidden" name="action" value="site_project_old_versions">', esc_url( admin_url( 'admin-post.php' ) ) );
		wp_nonce_field( 'site_project_old_versions', '_wpnonce', false );
		printf( '<p><label><input type="checkbox" name="backup" value="1" required> Свежий бэкап базы есть</label></p><button class="button">Удалить старые версии%s</button></form>', $left > SITE_PROJECT_VERSIONS_BATCH ? ', по ' . SITE_PROJECT_VERSIONS_BATCH : '' );
	}
	site_project_old_versions_needs();
	echo '</div>';
}

/**
 * Notice: what cleaning of the live site needs, with the request for Claude.
 */
function site_project_old_versions_needs(): void {
	echo '<div class="site-dash__notice"><p><b>Что нужно для очистки прода</b></p><ul>';
	echo '<li><b>Есть SSH и WP-CLI:</b> Claude удалит всё сам одной командой, нажимать ничего не нужно.</li>';
	echo '<li><b>SSH нет:</b> этот плагин на проде, кнопку нажимаете там вы. Для строки в <code>wp-config.php</code> нужен SFTP или администратор хостинга.</li>';
	echo '<li><b>В обоих случаях:</b> свежий бэкап базы прода.</li></ul>';
	printf( '<p>Сейчас доступ к проду: <b>%s</b>.</p>', esc_html( SITE_PROJECT_ACCESS_TYPES[ SITE_PROJECT_ACCESS ][0] ?? 'не указан' ) );
	site_checklist_prompt_field( site_project_old_versions_prompt(), 'Запрос для Claude:' );
	echo '</div>';
}

/**
 * Request for Claude to clean the live site: the button works only on the site where it is pressed.
 */
function site_project_old_versions_prompt(): string {
	$keep   = true === WP_POST_REVISIONS || (int) WP_POST_REVISIONS < 0 ? SITE_PROJECT_VERSIONS_KEEP : (int) WP_POST_REVISIONS;
	$access = apply_filters( 'site_checklist_access', '' );
	return "Помоги очистить старые версии страниц на проде этого сайта, оставить по " . ( $keep ?: SITE_PROJECT_VERSIONS_KEEP ) . " последних. Порядок — в скиле wordpress-yootheme-workflow, transfer.md, «Старые версии страниц без SSH»." . ( $access ? " Доступ к проду: $access." : '' ) . ' Веди меня по шагам: свежий бэкап базы, плагин проекта на проде, предел в wp-config.php, удаление, проверка страниц. Ничего не меняй и не удаляй без моего согласия.';
}

/**
 * Delete one batch, the oldest versions, through WordPress.
 */
function site_project_old_versions_delete(): void {
	check_admin_referer( 'site_project_old_versions' );
	if ( ! current_user_can( 'manage_options' ) || empty( $_POST['backup'] ) ) {
		wp_die( 'Недостаточно прав или не отмечен бэкап базы.', '', [ 'response' => 403 ] );
	}
	$deleted = 0;
	foreach ( array_keys( site_project_old_versions() ) as $id ) {
		$post     = get_post( $id );
		$versions = array_filter( wp_get_post_revisions( $post, [ 'check_enabled' => false ] ), fn( $version ) => ! wp_is_post_autosave( $version ) );
		foreach ( array_reverse( array_slice( $versions, site_project_versions_keep( $post ) ) ) as $version ) {
			if ( $deleted >= SITE_PROJECT_VERSIONS_BATCH ) {
				break 2;
			}
			$deleted += wp_delete_post_revision( $version ) ? 1 : 0;
		}
	}
	wp_safe_redirect( admin_url( "admin.php?page=site-project-core&old-versions=$deleted#old-versions" ) );
	exit;
}
