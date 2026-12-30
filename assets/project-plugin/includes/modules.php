<?php
/**
 * Modules on and off: cards with switches on the project page. The option keeps the modules that are on:
 * a new site or a new module changes nothing until somebody switches it on.
 */

defined( 'ABSPATH' ) || exit;

const SITE_PROJECT_MODULES_ON = 'site_project_modules_on';

add_action( 'admin_post_site_project_module', 'site_project_module_switch' );

/**
 * Modules switched on. Until the first change a site of an older version keeps its list of those that are off;
 * password-reset is newer than that list and is named here, so that an update does not forbid the reset by itself.
 */
function site_project_modules_on(): array {
	$off = get_option( 'site_project_modules_off' );
	return (array) get_option( SITE_PROJECT_MODULES_ON, is_array( $off ) ? array_values( array_diff( array_keys( SITE_PROJECT_MODULES ), $off, [ 'password-reset' ] ) ) : [] );
}

/**
 * Whether a module works. Modules without a switch always do.
 */
function site_project_module_is_on( string $module ): bool {
	return ! SITE_PROJECT_MODULES[ $module ]['switch'] || in_array( $module, site_project_modules_on(), true );
}

/**
 * Handle a click on a switch.
 */
function site_project_module_switch(): void {
	$module = sanitize_text_field( wp_unslash( $_POST['module'] ?? '' ) );
	check_admin_referer( "site_project_module_$module" );
	if ( ! current_user_can( 'manage_options' ) || empty( SITE_PROJECT_MODULES[ $module ]['switch'] ) ) {
		wp_die( 'Недостаточно прав или нет такой функции.', '', [ 'response' => 403 ] );
	}
	$on = site_project_modules_on();
	$on = site_project_module_is_on( $module ) ? array_diff( $on, [ $module ] ) : [ ...$on, $module ];
	update_option( SITE_PROJECT_MODULES_ON, array_values( $on ) );
	wp_safe_redirect( admin_url( 'admin.php?page=site-project-core#modules' ) );
	exit;
}

/**
 * Cards of the modules.
 */
function site_project_modules_cards(): void {
	$details = require __DIR__ . '/module-details.php';
	echo '<h2 id="modules">Функции плагина</h2><div class="site-dash__modules">';
	foreach ( SITE_PROJECT_MODULES as $id => $module ) {
		$on = site_project_module_is_on( $id );
		printf(
			'<div class="site-dash__module%s"><span class="dashicons dashicons-%s"></span><h3>%s</h3><p>%s</p><div class="site-dash__switch">',
			$on ? ' is-on' : '',
			esc_attr( $module['icon'] ),
			esc_html( $module['name'] ),
			esc_html( $module['text'] )
		);
		$module['switch'] ? site_project_module_button( $id, $module['name'], $on ) : print( '<span>Работает всегда</span>' );
		echo '</div>';
		empty( $details[ $id ] ) || site_project_module_details( $module['name'], $details[ $id ] );
		echo '</div>';
	}
	echo '</div>';
}

/**
 * "i" on the card and the window it opens.
 */
function site_project_module_details( string $name, array $details ): void {
	printf( '<button type="button" class="site-dash__info" aria-label="Подробнее: %s" onclick="this.nextElementSibling.showModal()"><span class="dashicons dashicons-info-outline"></span></button>', esc_attr( $name ) );
	printf( '<dialog class="site-dash__dialog" closedby="any" aria-label="%1$s"><h2>%2$s</h2>', esc_attr( $name ), esc_html( $name ) );
	foreach ( $details as $heading => $text ) {
		printf( '<p><b>%s</b>%s</p>', esc_html( $heading ), esc_html( $text ) );
	}
	echo '<form method="dialog"><button class="button">Закрыть</button></form></dialog>';
}

/**
 * Switch of one module.
 */
function site_project_module_button( string $id, string $name, bool $on ): void {
	printf( '<span>%s</span><form method="post" action="%s">', $on ? 'Включено' : 'Выключено', esc_url( admin_url( 'admin-post.php' ) ) );
	printf( '<input type="hidden" name="action" value="site_project_module"><input type="hidden" name="module" value="%s">', esc_attr( $id ) );
	wp_nonce_field( "site_project_module_$id", '_wpnonce', false );
	printf( '<button role="switch" aria-checked="%s" aria-label="%s"></button></form>', $on ? 'true' : 'false', esc_attr( $name ) );
}
