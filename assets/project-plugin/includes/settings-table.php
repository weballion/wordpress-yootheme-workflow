<?php
/**
 * "Настройки сайта" on the project page: what is in effect right now, read from the site. Nothing is stored or changed here.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Rows: name => [ current value, where it is changed ]. Add settings of the project here.
 */
function site_project_settings(): array {
	$threshold = (int) apply_filters( 'big_image_size_threshold', 2560, [ 0, 0 ], '', 0 );
	$sizes     = apply_filters( 'intermediate_image_sizes_advanced', wp_get_registered_image_subsizes(), [], 0 );
	$comments  = apply_filters( 'comments_open', 'open' === get_option( 'default_comment_status' ), 0 );
	return [
		'Название сайта'      => [ get_option( 'blogname' ), 'Настройки → Общие' ],
		'Время и дата'        => [ wp_timezone_string() . ', ' . wp_date( get_option( 'date_format' ) ), 'Настройки → Общие' ],
		'Поисковики'          => [ get_option( 'blog_public' ) ? 'открыт' : 'закрыт', 'Настройки → Чтение' ],
		'Постоянные ссылки'   => [ get_option( 'permalink_structure' ) ?: 'выключены', 'Настройки → Постоянные ссылки' ],
		'Версии страницы'     => [ site_project_revisions(), 'WP_POST_REVISIONS в wp-config.php' ],
		'Политика'            => [ site_project_privacy(), 'Настройки → Приватность' ],
		'Регистрация'         => [ site_project_registration(), 'Настройки → Общие' . ( class_exists( 'WooCommerce' ) ? '; WooCommerce → Аккаунты и приватность' : '' ) ],
		'Комментарии'         => [ $comments ? 'включены' : 'выключены', 'Функции плагина или Настройки → Обсуждение' ],
		'Тема'                => [ wp_get_theme()->get( 'Name' ) . ( is_child_theme() ? ', дочерняя' : ', не дочерняя' ), 'Внешний вид → Темы' ],
		'Новые фото'          => [ $threshold ? "уменьшаются до $threshold px" : 'не уменьшаются', 'Функции плагина' ],
		'Миниатюры'           => [ implode( ', ', array_keys( $sizes ) ) ?: 'не создаются', 'Функции плагина' ],
		'Доступ к проду'      => [ SITE_PROJECT_ACCESS_TYPES[ SITE_PROJECT_ACCESS ][0] ?? 'не указан', 'Записывает Claude: от него зависит, что можно сделать командами' ],
	] + site_project_yootheme();
}

/**
 * Limit of page revisions, how many are stored and how many are above the limit. Autosaves are not counted.
 */
function site_project_revisions(): string {
	global $wpdb;
	$keep  = true === WP_POST_REVISIONS ? -1 : (int) WP_POST_REVISIONS;
	$limit = $keep < 0 ? 'без ограничения' : ( $keep ? "не больше $keep" : 'не хранятся' );
	$rows  = $wpdb->get_results( "SELECT COUNT(*) AS number, SUM( LENGTH( post_content ) ) AS size FROM $wpdb->posts WHERE post_type = 'revision' AND post_name NOT LIKE '%-autosave-v1' GROUP BY post_parent" );
	if ( ! $rows ) {
		return $limit;
	}
	$extra = $keep < 0 ? 0 : array_sum( array_map( fn( $row ) => max( 0, $row->number - $keep ), $rows ) );
	return $limit . '; сейчас ' . array_sum( array_column( $rows, 'number' ) ) . ', около ' . ( size_format( array_sum( array_column( $rows, 'size' ) ) ) ?: '0 B' ) . ( $extra ? ", лишних $extra" : '' );
}

/**
 * Where visitors can create an account themselves.
 */
function site_project_registration(): string {
	$open = [];
	if ( get_option( 'users_can_register' ) ) {
		$open[] = 'на странице входа';
	}
	if ( class_exists( 'WooCommerce' ) ) {
		$shop = [
			'woocommerce_enable_signup_and_login_from_checkout' => 'при оформлении заказа',
			'woocommerce_enable_delayed_account_creation'       => 'после заказа',
			'woocommerce_enable_myaccount_registration'         => 'в «Моём аккаунте»',
		];
		$open = array_merge( $open, array_values( array_filter( $shop, fn( $option ) => 'yes' === get_option( $option ), ARRAY_FILTER_USE_KEY ) ) );
	}
	return $open ? 'включена: ' . implode( ', ', $open ) : 'выключена';
}

/**
 * State of the privacy policy page.
 */
function site_project_privacy(): string {
	if ( ! get_privacy_policy_url() ) {
		return 'нет опубликованной страницы';
	}
	return trim( get_post( (int) get_option( 'wp_page_for_privacy_policy' ) )->post_content ) ? 'опубликована' : 'опубликована, но пустая';
}

/**
 * Rows from the YOOtheme customizer. No YOOtheme settings, no rows.
 */
function site_project_yootheme(): array {
	$mods   = (array) get_option( 'theme_mods_' . get_stylesheet(), [] ); // Not get_theme_mod(): YOOtheme filters it.
	$config = json_decode( $mods['config'] ?? '', true );
	if ( ! $config ) {
		return [];
	}
	$state = fn( $key, $on, $off ) => isset( $config[ $key ] ) ? ( $config[ $key ] ? $on : $off ) : 'не задано';
	$where = 'YOOtheme → Настройки → Дополнительно';
	return [
		'YOOtheme: WebP'                => [ $state( 'webp', 'включён', 'выключен' ), $where ],
		'YOOtheme: качество PNG в WebP' => [ (string) ( $config['image_quality_png_webp'] ?? 'не задано' ), $where ],
		'YOOtheme: лишние абзацы'       => [ $state( 'disable_wpautop', 'не добавляются', 'добавляются' ), $where ],
		'YOOtheme: скрипт эмодзи'       => [ $state( 'disable_emojis', 'не грузится', 'грузится' ), $where ],
	];
}
