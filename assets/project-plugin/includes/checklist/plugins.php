<?php
/**
 * Recommended plugins on the project page: what each gives and whether it is on. Read from the site, nothing is stored.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Name => [ what it gives, folders of the plugin: free and paid ].
 */
const SITE_CHECKLIST_PLUGINS = [
	'Rank Math'            => [ 'Заголовки и описания для поиска, карта сайта, разметка, перенаправления. SEO-плагин нужен только один.', [ 'seo-by-rank-math' ] ],
	'Cyr-To-Lat'           => [ 'Адреса страниц и имена файлов латиницей. Ставить до наполнения.', [ 'cyr2lat' ] ],
	'Contact Form 7'       => [ 'Форма контактов: заявка приходит письмом.', [ 'contact-form-7' ] ],
	'Flamingo'             => [ 'Заявки с форм хранятся в админке и не теряются, если письмо не дошло.', [ 'flamingo' ] ],
	'Advanced Custom Fields' => [ 'Свои поля у записей: цена, адрес, срок. Нужен, когда таких данных много.', [ 'advanced-custom-fields', 'advanced-custom-fields-pro' ] ],
	'FileBird'             => [ 'Папки в медиатеке: фото легко найти.', [ 'filebird', 'filebird-pro' ] ],
	'Yoast Duplicate Post' => [ 'Копия страницы вместе с макетом: новую удобно делать из готовой.', [ 'duplicate-post' ] ],
	'Classic Editor'       => [ 'Простой редактор вместо блочного: страницы собирает YOOtheme.', [ 'classic-editor' ] ],
	'Simple History'       => [ 'Журнал: кто и что изменил или удалил.', [ 'simple-history' ] ],
	'Cache Enabler'        => [ 'Кэш страниц: сайт отвечает заметно быстрее. Включать перед запуском, при разработке мешает.', [ 'cache-enabler' ] ],
	'WooCommerce'          => [ 'Товары, фильтр, корзина и заказы. Только для магазина или каталога.', [ 'woocommerce' ] ],
];

/**
 * Names of the plugins that are not on.
 */
function site_checklist_plugins_off(): array {
	$on = array_map( 'dirname', (array) get_option( 'active_plugins', [] ) );
	return array_keys( array_filter( SITE_CHECKLIST_PLUGINS, fn( $plugin ) => ! array_intersect( $plugin[1], $on ) ) );
}

/**
 * Section with the plugins: missing ones first.
 */
function site_checklist_plugins_section(): void {
	$off   = site_checklist_plugins_off();
	$total = count( SITE_CHECKLIST_PLUGINS );
	printf( '<details class="site-dash__section"><summary><b>Плагины</b> <span>— установлено %d из %d</span></summary><ul class="site-dash__tasks">', $total - count( $off ), $total );
	foreach ( [ ...$off, ...array_diff( array_keys( SITE_CHECKLIST_PLUGINS ), $off ) ] as $name ) {
		$is_off = in_array( $name, $off, true );
		$text   = SITE_CHECKLIST_PLUGINS[ $name ][0];
		printf( '<li class="is-%s"><span class="dashicons dashicons-%s"></span><div>%s', $is_off ? 'advice' : 'done', $is_off ? 'lightbulb' : 'yes-alt', esc_html( $name ) );
		printf( '<p>%s%s</p>', $is_off ? '' : 'Установлен. ', esc_html( $text ) );
		site_checklist_prompt_field( $is_off
			? "Нужен ли этому сайту плагин $name? Его польза: $text Проверь, подходит ли он к версии PHP и нет ли на сайте замены. Соглашусь — установи, настрой и запиши в документацию."
			: "Проверь настройки плагина $name на этом сайте: что стоит изменить и зачем. Покажи список, меняй только после моего согласия."
		);
		echo '</div></li>';
	}
	echo '</ul></details>';
}
