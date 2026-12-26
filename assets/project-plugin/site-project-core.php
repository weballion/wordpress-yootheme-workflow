<?php
/**
 * Plugin Name: Site Project Core
 * Description: Данные и логика сайта, не зависящие от темы. Внешний вид — в дочерней теме.
 * Version: 0.1.0
 * Requires PHP: 8.1
 * Update URI: false
 */

defined( 'ABSPATH' ) || exit;

const SITE_PROJECT_DIR = __DIR__;

/**
 * Modules: file in includes/ => name and what it does, shown on the project page in the admin.
 */
const SITE_PROJECT_MODULES = [
	'checklist/checklist' => [ 'Чек-лист', 'Работы до и после запуска, рекомендации.' ],
	'acf'                 => [ 'Поля ACF', 'Группы полей хранятся файлами в acf-json/. На проде меню ACF скрыто.' ],
	'image-limit'         => [ 'Большие фото', 'Новые фото уменьшаются до 1600 px, оригинал остаётся на диске.' ],
	'image-sizes'         => [ 'Миниатюры', 'Лишние размеры не создаются: YOOtheme делает свои сам.' ],
	'image-alt'           => [ 'Описание фото', 'Пустой alt главного фото — название записи.' ],
	'comments'            => [ 'Комментарии', 'Выключены на всём сайте, старые не удалены.' ],
];

foreach ( array_keys( SITE_PROJECT_MODULES ) as $site_project_module ) {
	require SITE_PROJECT_DIR . "/includes/$site_project_module.php";
}

if ( is_admin() ) {
	require SITE_PROJECT_DIR . '/includes/attention.php';
	require SITE_PROJECT_DIR . '/includes/settings-table.php';
	require SITE_PROJECT_DIR . '/includes/admin-page.php';
}
