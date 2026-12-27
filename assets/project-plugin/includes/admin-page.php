<?php
/**
 * Page of the project in the admin menu, everything on one page: numbers, what needs attention, modules, current settings, checklist.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_menu_page( 'Site Project', 'Site Project' . site_checklist_badge(), 'manage_options', 'site-project-core', 'site_project_page', 'dashicons-admin-generic', 80.01 );
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'toplevel_page_site-project-core' === $hook ) {
		$css = SITE_PROJECT_DIR . '/assets/admin.css';
		wp_enqueue_style( 'site-project-admin', plugins_url( basename( SITE_PROJECT_DIR ) . '/assets/admin.css' ), [], filemtime( $css ) );
	}
} );

/**
 * The page.
 */
function site_project_page(): void {
	?>
	<div class="wrap site-dash">
		<h1>Site Project</h1>
		<div class="site-dash__kpis">
			<?php foreach ( site_checklist_numbers() as $label => $number ) : ?>
				<a class="site-dash__kpi" href="#checklist"><b><?php echo esc_html( $number ); ?></b><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</div>
		<div class="site-dash__row">
			<div>
				<?php site_project_attention_card(); ?>
				<?php site_project_modules_card(); ?>
			</div>
			<?php site_project_settings_card(); ?>
		</div>
		<?php site_checklist_card(); ?>
	</div>
	<?php
}

/**
 * Card with the failed checks.
 */
function site_project_attention_card(): void {
	echo '<div class="site-dash__card"><h2>Требует внимания</h2>';
	$messages = site_project_attention();
	foreach ( $messages as $message ) {
		printf( '<p class="site-dash__issue">%s</p>', esc_html( $message ) );
	}
	echo $messages ? '' : '<p class="site-dash__ok">Проблем не найдено.</p>';
	echo '</div>';
}

/**
 * Card with the modules of the plugin.
 */
function site_project_modules_card(): void {
	echo '<div class="site-dash__card"><h2>Что делает плагин</h2>';
	foreach ( SITE_PROJECT_MODULES as [ $name, $text ] ) {
		printf( '<p><b>%s.</b> <span class="site-dash__muted">%s</span></p>', esc_html( $name ), esc_html( $text ) );
	}
	echo '</div>';
}

/**
 * Card with the settings in effect.
 */
function site_project_settings_card(): void {
	echo '<div class="site-dash__card"><h2>Настройки сайта</h2><table class="site-dash__settings">';
	foreach ( site_project_settings() as $name => [ $value, $where ] ) {
		printf( '<tr><td>%s<small>%s</small></td><td><b>%s</b></td></tr>', esc_html( $name ), esc_html( $where ), esc_html( $value ) );
	}
	echo '</table></div>';
}
