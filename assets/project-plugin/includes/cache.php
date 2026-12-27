<?php
/**
 * "Кэш" in the settings card: which caches this copy of the site has, what to choose, ready requests. Nothing is changed here.
 */

defined( 'ABSPATH' ) || exit;

const SITE_PROJECT_PAGE_CACHES = [
	'cache-enabler'    => 'Cache Enabler',
	'wp-super-cache'   => 'WP Super Cache',
	'w3-total-cache'   => 'W3 Total Cache',
	'wp-fastest-cache' => 'WP Fastest Cache',
	'litespeed-cache'  => 'LiteSpeed Cache',
	'wp-rocket'        => 'WP Rocket',
];

/**
 * Rows: name => [ state, explanation, request for Claude ].
 */
function site_project_caches(): array {
	return [
		'Кэш страниц'          => site_project_page_cache(),
		'Кэш объектов (Redis)' => site_project_object_cache(),
	];
}

/**
 * Page cache: the active plugin, an installed one or none.
 */
function site_project_page_cache(): array {
	$on = array_intersect_key( SITE_PROJECT_PAGE_CACHES, array_flip( array_map( 'dirname', (array) get_option( 'active_plugins', [] ) ) ) );
	if ( $on ) {
		$name = implode( ', ', $on );
		return [
			"$name, включён",
			'Гость получает готовую страницу. Во время разработки мешает: правки видны не сразу.',
			"Проверь кэш страниц ($name) на этом сайте: второй запрос гостем быстрее первого, корзина, кабинет и формы работают, после правки страница обновляется. Покажи время ответа и что стоит изменить, меняй только после моего согласия.",
		];
	}
	$off   = array_filter( SITE_PROJECT_PAGE_CACHES, fn( $folder ) => is_dir( WP_PLUGIN_DIR . "/$folder" ), ARRAY_FILTER_USE_KEY );
	$local = 'local' === wp_get_environment_type() ? 'На локальном сайте не нужен, включают на проде перед запуском. ' : 'Включить перед запуском. ';
	return [
		$off ? implode( ', ', $off ) . ', выключен' : 'плагина нет',
		$local . 'Варианты: Cache Enabler — бесплатный и простой, советуем; LiteSpeed Cache — если сервер LiteSpeed; WP Rocket — платный, ещё сжимает и откладывает скрипты; кэш хостинга — если он есть, плагин не нужен. Нужен только один.',
		'Подбери кэш страниц для прода этого сайта: проверь, какой там сервер и нет ли кэша хостинга, сравни варианты и назови один с причиной. После моего согласия установи и настрой на проде, а если доступа нет — дай шаги для админки. Замерь время ответа до и после, проверь корзину, кабинет и формы. На локальном сайте не включай.',
	];
}

/**
 * Persistent object cache: working, installed without connection or none.
 */
function site_project_object_cache(): array {
	if ( wp_using_ext_object_cache() ) {
		return [
			'работает',
			'Результаты запросов к базе хранятся в памяти сервера.',
			'Проверь кэш объектов Redis на этом сайте: есть ли соединение и ошибки, сбрасывается ли кэш после правки, какова разница во времени ответа. Ничего не меняй, покажи результат.',
		];
	}
	return [
		is_dir( WP_PLUGIN_DIR . '/redis-cache' ) ? 'Redis Object Cache установлен, не подключён' : 'не подключён',
		'Только для прода. Сам Redis включает администратор хостинга, к сайту его подключает плагин Redis Object Cache. Помогает, если сайт ждёт базу: магазин, фильтры, кабинет. Небольшому сайту с кэшем страниц обычно не нужен.',
		'Проверь, нужен ли проду этого сайта Redis: замерь время ответа без кэша страниц и сколько из него уходит на базу. Скажи прямо, если пользы не будет. Если нужен — напиши письмо администратору хостинга, чтобы он включил Redis; отправлю я сам. Когда ответит, подключи Redis Object Cache после моего согласия и сравни время до и после. Пароль в чат не проси.',
	];
}

/**
 * The block under the settings table.
 */
function site_project_caches_block(): void {
	echo '<h3>Кэш</h3><div class="site-dash__caches">';
	foreach ( site_project_caches() as $name => [ $state, $text, $prompt ] ) {
		printf( '<div class="site-dash__cache"><p>%s: <b>%s</b></p><p>%s</p>', esc_html( $name ), esc_html( $state ), esc_html( $text ) );
		site_checklist_prompt_field( $prompt );
		echo '</div>';
	}
	echo '</div>';
}
