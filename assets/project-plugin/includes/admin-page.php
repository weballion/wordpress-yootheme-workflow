<?php
/**
 * Project page in the admin: what needs attention and what the plugin does.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_options_page( 'Site Project', 'Site Project', 'manage_options', 'site-project-core', 'site_project_page' );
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

	echo '<h2>Что делает плагин</h2><table class="widefat striped"><tbody>';
	foreach ( SITE_PROJECT_MODULES as $file => [ $name, $text ] ) {
		printf( '<tr><td><strong>%s</strong></td><td>%s</td><td><code>includes/%s.php</code></td></tr>', esc_html( $name ), esc_html( $text ), esc_html( $file ) );
	}
	echo '</tbody></table></div>';
}
