<?php
/**
 * Page of the project in the admin menu, everything on one page: current settings, modules, checklist.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_menu_page( 'Site Project', 'Site Project' . site_checklist_badge(), 'manage_options', 'site-project-core', 'site_project_page', 'dashicons-admin-generic', 80.01 );
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'toplevel_page_site-project-core' === $hook ) {
		$url = plugins_url( basename( SITE_PROJECT_DIR ) . '/assets/' );
		wp_enqueue_style( 'site-project-admin', $url . 'admin.css', [], filemtime( SITE_PROJECT_DIR . '/assets/admin.css' ) );
		wp_enqueue_script( 'site-project-accordion', $url . 'accordion.js', [], filemtime( SITE_PROJECT_DIR . '/assets/accordion.js' ), true );
	}
} );

/**
 * The page.
 */
function site_project_page(): void {
	?>
	<div class="wrap site-dash">
		<h1>Site Project <small>версия <?php echo esc_html( get_plugin_data( SITE_PROJECT_DIR . '/site-project-core.php', false, false )['Version'] ); ?> · <span title="Версия скила, из которой создан или обновлён плагин. У всех сайтов с одним набором возможностей одинаковая">заготовка скила <?php echo esc_html( SITE_PROJECT_TEMPLATE ); ?></span></small></h1>
		<?php site_project_settings_card(); ?>
		<?php function_exists( 'site_project_speed_card' ) && site_project_speed_card(); ?>
		<?php site_project_modules_cards(); ?>
		<?php function_exists( 'site_project_unused_images_card' ) && site_project_unused_images_card(); ?>
		<?php function_exists( 'site_project_old_versions_card' ) && site_project_old_versions_card(); ?>
		<?php site_checklist_card(); ?>
	</div>
	<?php
}

/**
 * Card with the settings in effect.
 */
function site_project_settings_card(): void {
	echo '<div class="site-dash__card" id="settings"><h2>Настройки сайта</h2><table class="site-dash__settings">';
	foreach ( site_project_settings() as $name => [ $value, $where ] ) {
		printf( '<tr><td>%s<small>%s</small></td><td><b>%s</b></td></tr>', esc_html( $name ), esc_html( $where ), esc_html( $value ) );
	}
	echo '</table>';
	site_project_caches_block();
	echo '</div>';
}
