<?php
/**
 * Plugin Name: Site Project Core
 * Description: Данные и логика сайта, не зависящие от темы. Внешний вид — в дочерней теме.
 * Version: 0.7.0
 * Requires PHP: 8.1
 * Update URI: false
 */

defined( 'ABSPATH' ) || exit;

const SITE_PROJECT_DIR = __DIR__;

/**
 * Modules: file in includes/ => card on the project page. "switch": can be turned off there.
 */
const SITE_PROJECT_MODULES = [
	'image-limit' => [ 'name' => 'Уменьшение фото', 'text' => 'Новые фото уменьшаются до 1600 px. Оригинал остаётся на диске.', 'icon' => 'format-image', 'switch' => true ],
	'image-sizes' => [ 'name' => 'Без лишних миниатюр', 'text' => 'WordPress не делает лишние копии новых фото: YOOtheme создаёт нужные размеры сам.', 'icon' => 'images-alt2', 'switch' => true ],
	'image-alt'   => [ 'name' => 'Описание фото', 'text' => 'У главного фото без описания (alt) подставляется название записи.', 'icon' => 'editor-textcolor', 'switch' => true ],
	'comments'    => [ 'name' => 'Без комментариев', 'text' => 'Комментарии закрыты и скрыты на всём сайте. Старые не удаляются.', 'icon' => 'admin-comments', 'switch' => true ],
	'password-reset' => [ 'name' => 'Без сброса пароля', 'text' => 'Пароль нельзя сбросить по письму. Сменить его можно в своём профиле или через администратора.', 'icon' => 'lock', 'switch' => true ],
	'unused-images' => [ 'name' => 'Неиспользуемые фото', 'text' => 'Кнопка на этой странице находит фото, которых нет на сайте. Ничего не удаляет.', 'icon' => 'search', 'switch' => true ],
	'acf'         => [ 'name' => 'Поля ACF', 'text' => 'Структура полей хранится в файлах плагина. На рабочем сайте меню ACF скрыто.', 'icon' => 'database', 'switch' => false ],
];

require SITE_PROJECT_DIR . '/includes/checklist/checklist.php';
require SITE_PROJECT_DIR . '/includes/modules.php';
require SITE_PROJECT_DIR . '/includes/access.php';

foreach ( array_filter( array_keys( SITE_PROJECT_MODULES ), 'site_project_module_is_on' ) as $site_project_module ) {
	require SITE_PROJECT_DIR . "/includes/$site_project_module.php";
}

if ( is_admin() ) {
	require SITE_PROJECT_DIR . '/includes/settings-table.php';
	require SITE_PROJECT_DIR . '/includes/cache.php';
	require SITE_PROJECT_DIR . '/includes/speed.php';
	require SITE_PROJECT_DIR . '/includes/speed-card.php';
	require SITE_PROJECT_DIR . '/includes/admin-page.php';
	site_project_has_commands() || require SITE_PROJECT_DIR . '/includes/old-versions.php';
}
