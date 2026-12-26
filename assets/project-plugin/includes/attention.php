<?php
/**
 * Checks for the "Требует внимания" block of the project page.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Messages of the failed checks. Add checks of the project here.
 */
function site_project_attention(): array {
	$live   = 'production' === wp_get_environment_type();
	$checks = [
		'Сайт закрыт от поисковиков. Перед запуском открыть: Настройки → Чтение.'         => $live && ! get_option( 'blog_public' ),
		'Кэш страниц выключен.'                                                          => $live && ! ( defined( 'WP_CACHE' ) && WP_CACHE ),
		'Ошибки PHP показываются посетителям: выключить WP_DEBUG_DISPLAY.'               => $live && WP_DEBUG && WP_DEBUG_DISPLAY,
		'Постоянные ссылки выключены: Настройки → Постоянные ссылки.'                    => ! get_option( 'permalink_structure' ),
		'Активна родительская тема: правки сотрёт обновление. Включить дочернюю.'        => ! is_child_theme(),
		'Нет опубликованной страницы политики конфиденциальности.'                       => ! get_privacy_policy_url(),
		'Задачи по расписанию просрочены больше чем на час: проверить cron на сервере.'  => site_project_cron_is_late(),
	];
	return array_keys( array_filter( $checks ) );
}

/**
 * Whether any scheduled event is more than an hour late.
 */
function site_project_cron_is_late(): bool {
	$times = array_keys( _get_cron_array() );
	return $times && min( $times ) < time() - HOUR_IN_SECONDS;
}
