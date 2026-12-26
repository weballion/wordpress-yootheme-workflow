<?php
/**
 * Top-level menu of the project in the admin: overview (what needs attention, current settings, what the plugin does) and the checklist.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_menu_page( 'Site Project', 'Site Project' . site_checklist_badge(), 'manage_options', 'site-project-core', 'site_project_page', 'dashicons-admin-site-alt3', 3 );
	add_submenu_page( 'site-project-core', 'Site Project', 'Обзор', 'manage_options', 'site-project-core', 'site_project_page' );
	add_submenu_page( 'site-project-core', 'Чек-лист работ', 'Чек-лист' . site_checklist_badge(), 'manage_options', 'site-checklist', 'site_checklist_page' );
} );

/**
 * The page.
 */
function site_project_page(): void {
	echo '<div class="wrap"><h1>Site Project</h1><h2>Требует внимания</h2>';
	$messages = site_project_attention();
	foreach ( $messages as $message ) {
		printf( '<div class="notice notice-warning inline"><p>%s</p></div>', esc_html( $message ) );
	}
	echo $messages ? '' : '<p>Всё в порядке.</p>';

	echo '<h2>Настройки сайта</h2><p>Что действует сейчас на этом сайте.</p><table class="widefat striped"><thead><tr><th>Настройка</th><th>Сейчас</th><th>Где меняется</th></tr></thead><tbody>';
	foreach ( site_project_settings() as $name => [ $value, $where ] ) {
		printf( '<tr><td><strong>%s</strong></td><td>%s</td><td>%s</td></tr>', esc_html( $name ), esc_html( $value ), esc_html( $where ) );
	}
	echo '</tbody></table>';

	echo '<h2>Что делает плагин</h2><table class="widefat striped"><tbody>';
	foreach ( SITE_PROJECT_MODULES as $file => [ $name, $text ] ) {
		printf( '<tr><td><strong>%s</strong></td><td>%s</td><td><code>includes/%s.php</code></td></tr>', esc_html( $name ), esc_html( $text ), esc_html( $file ) );
	}
	echo '</tbody></table></div>';
}
