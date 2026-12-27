<?php
/**
 * Read-only survey of an existing site, printed as Markdown: versions, theme, plugins, content types,
 * pages, YOOtheme templates, menus, fields, shop, code in uploads, logins of administrators.
 * No option values with keys, no emails, no other users.
 *
 * Usage (from the WordPress root): wp eval-file <skill>/scripts/site-survey.php
 */

/**
 * Print a heading.
 */
function survey_title( string $title ): void {
	echo "\n## $title\n\n";
}

/**
 * Print a list, at most $limit lines.
 */
function survey_list( array $lines, int $limit = 100 ): void {
	foreach ( array_slice( $lines, 0, $limit ) as $line ) {
		echo "- $line\n";
	}
	if ( count( $lines ) > $limit ) {
		printf( "- … ещё %d\n", count( $lines ) - $limit );
	}
	if ( ! $lines ) {
		echo "- нет\n";
	}
}

/**
 * Whether the content holds a YOOtheme layout.
 */
function survey_has_layout( string $content ): bool {
	return str_contains( $content, '<!-- {"' ) && str_contains( $content, '"type":"layout"' );
}

/**
 * Whether a PHP file holds nothing but comments, like the usual index.php.
 */
function survey_is_blank_php( string $path ): bool {
	foreach ( token_get_all( (string) file_get_contents( $path ) ) as $token ) {
		$blank = is_array( $token ) && ( in_array( $token[0], [ T_OPEN_TAG, T_CLOSE_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ], true ) || '' === trim( $token[1] ) );
		if ( ! $blank ) {
			return false;
		}
	}
	return true;
}

/**
 * PHP files in uploads, except blank index.php: path, size, date.
 */
function survey_uploads_code(): array {
	$root  = wp_get_upload_dir()['basedir'];
	$lines = [];
	if ( ! is_dir( $root ) ) {
		return $lines;
	}
	$files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::LEAVES_ONLY,
		RecursiveIteratorIterator::CATCH_GET_CHILD
	);
	foreach ( $files as $file ) {
		if ( ! preg_match( '/\.(php\d?|phtml|pht|phar)(\.|$)/i', $file->getFilename() ) || ! $file->isFile() ) {
			continue;
		}
		if ( 'index.php' === $file->getFilename() && survey_is_blank_php( $file->getPathname() ) ) {
			continue;
		}
		$lines[] = '`uploads' . substr( $file->getPathname(), strlen( $root ) ) . '`, ' . size_format( $file->getSize() ) . ', ' . gmdate( 'Y-m-d', $file->getMTime() );
	}
	sort( $lines );
	return $lines;
}

require_once ABSPATH . 'wp-admin/includes/plugin.php';
global $wpdb;

echo "# Обзор сайта\n";

survey_title( 'Основа' );
survey_list( [
	'WordPress ' . get_bloginfo( 'version' ) . ', PHP ' . PHP_VERSION . ', база ' . $wpdb->db_server_info(),
	'Адрес: ' . home_url(),
	'Язык: ' . get_locale() . ', часовой пояс: ' . wp_timezone_string(),
	'Индексация: ' . ( get_option( 'blog_public' ) ? 'открыта' : 'закрыта' ),
	'Постоянные ссылки: ' . ( get_option( 'permalink_structure' ) ?: 'выключены' ),
	'Главная: ' . ( 'page' === get_option( 'show_on_front' ) ? 'страница «' . get_the_title( get_option( 'page_on_front' ) ) . '»' : 'последние записи' ),
	'WP_DEBUG: ' . ( WP_DEBUG ? 'включён' : 'выключен' ) . ', DISABLE_WP_CRON: ' . ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'да' : 'нет' ),
	'Свои файлы кэша: ' . ( implode( ', ', array_keys( get_dropins() ) ) ?: 'нет' ),
] );

survey_title( 'Тема' );
$theme = wp_get_theme();
$lines = [ $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) . ' (`' . get_stylesheet() . '`)' ];
if ( $theme->parent() ) {
	$lines[] = 'Родительская: ' . $theme->parent()->get( 'Name' ) . ' ' . $theme->parent()->get( 'Version' );
	foreach ( $theme->get_files( [ 'php', 'css', 'js', 'less' ], 3 ) as $name => $path ) {
		$lines[] = "`$name`, " . size_format( filesize( $path ) );
	}
}
survey_list( $lines, 60 );

survey_title( 'Плагины' );
$lines = [];
foreach ( get_plugins() as $file => $plugin ) {
	$state   = is_plugin_active( $file ) ? '' : ' — выключен';
	$lines[] = "{$plugin['Name']} {$plugin['Version']} (`" . dirname( $file ) . '`, ' . wp_strip_all_tags( $plugin['Author'] ) . ")$state";
}
foreach ( get_mu_plugins() as $file => $plugin ) {
	$lines[] = "mu-plugin: `$file`, " . ( $plugin['Name'] === $file ? 'названия нет' : $plugin['Name'] ) . ', ' . ( wp_strip_all_tags( $plugin['Author'] ) ?: 'автор не указан' );
}
survey_list( $lines );

survey_title( 'Типы записей' );
$lines = [];
foreach ( get_post_types( [ 'show_ui' => true ], 'objects' ) as $type ) {
	$count = array_filter( array_diff_key( (array) wp_count_posts( $type->name ), [ 'auto-draft' => 1, 'inherit' => 1 ] ) );
	if ( $count ) {
		$lines[] = "{$type->label} (`{$type->name}`): " . implode( ', ', array_map( fn( $s, $n ) => "$s $n", array_keys( $count ), $count ) );
	}
}
survey_list( $lines );

survey_title( 'Таксономии' );
$lines = [];
foreach ( get_taxonomies( [ 'show_ui' => true ], 'objects' ) as $tax ) {
	$count = (int) wp_count_terms( [ 'taxonomy' => $tax->name, 'hide_empty' => false ] );
	if ( $count ) {
		$lines[] = "{$tax->label} (`{$tax->name}`): $count";
	}
}
survey_list( $lines );

survey_title( 'Страницы' );
$lines = [];
foreach ( get_pages( [ 'post_status' => 'publish,draft,private', 'sort_column' => 'menu_order,post_title' ] ) as $page ) {
	$lines[] = "{$page->post_title} — `/" . get_page_uri( $page ) . "/`, {$page->post_status}" . ( survey_has_layout( $page->post_content ) ? ', билдер' : '' );
}
survey_list( $lines );

survey_title( 'Шаблоны YOOtheme' );
$yootheme = json_decode( (string) get_option( 'yootheme' ), true ) ?: [];
$lines    = [];
foreach ( $yootheme['templates'] ?? [] as $id => $template ) {
	$off     = 'disabled' === ( $template['status'] ?? '' ) ? ' — выключен' : '';
	$lines[] = ( $template['name'] ?? $id ) . " (`$id`): " . ( $template['type'] ?? 'тип не указан' ) . ( empty( $template['query'] ) ? '' : ', с условием' ) . $off;
}
survey_list( $lines );

survey_title( 'Меню' );
$places = get_nav_menu_locations();
$lines  = [];
foreach ( wp_get_nav_menus() as $menu ) {
	$used    = implode( ', ', array_keys( $places, $menu->term_id ) );
	$lines[] = "{$menu->name}: пунктов {$menu->count}" . ( $used ? ", место: $used" : '' );
}
survey_list( $lines );

if ( function_exists( 'acf_get_field_groups' ) ) {
	survey_title( 'Поля ACF' );
	$lines = [];
	foreach ( acf_get_field_groups() as $group ) {
		$lines[] = "{$group['title']}: " . implode( ', ', array_map( fn( $f ) => "{$f['name']} ({$f['type']})", acf_get_fields( $group ) ?: [] ) );
	}
	survey_list( $lines );
}

if ( function_exists( 'WC' ) ) {
	survey_title( 'WooCommerce' );
	$gateways = array_filter( WC()->payment_gateways()->payment_gateways(), fn( $g ) => 'yes' === $g->enabled );
	survey_list( [
		'Валюта: ' . get_woocommerce_currency() . ', налоги: ' . ( wc_tax_enabled() ? 'да' : 'нет' ) . ', доставка: ' . ( wc_shipping_enabled() ? 'да' : 'нет' ),
		'Способы оплаты: ' . ( implode( ', ', array_map( fn( $g ) => $g->get_title(), $gateways ) ) ?: 'нет' ),
		'Атрибуты: ' . ( implode( ', ', wp_list_pluck( wc_get_attribute_taxonomies(), 'attribute_label' ) ) ?: 'нет' ),
		'HPOS: ' . ( 'yes' === get_option( 'woocommerce_custom_orders_table_enabled' ) ? 'да' : 'нет' ),
	] );
}

survey_title( 'Связи и задачи' );
$cron = [];
foreach ( _get_cron_array() as $time => $hooks ) {
	foreach ( array_keys( $hooks ) as $hook ) {
		$cron[ $hook ] = max( $cron[ $hook ] ?? 0, time() - $time );
	}
}
$roles = array_filter( count_users()['avail_roles'] );
survey_list( [
	'Пространства REST API: ' . implode( ', ', rest_get_server()->get_namespaces() ),
	'Задач cron: ' . count( $cron ) . ', просрочены больше часа: ' . ( implode( ', ', array_keys( array_filter( $cron, fn( $late ) => $late > HOUR_IN_SECONDS ) ) ) ?: 'нет' ),
	'Пользователи по ролям: ' . implode( ', ', array_map( fn( $r, $n ) => "$r $n", array_keys( $roles ), $roles ) ),
] );

survey_title( 'PHP-файлы в uploads' );
survey_list( survey_uploads_code(), 50 );

survey_title( 'Администраторы' );
survey_list( array_map(
	fn( $user ) => "`{$user->user_login}`, с " . substr( $user->user_registered, 0, 10 ),
	get_users( [ 'role' => 'administrator', 'orderby' => 'registered' ] )
) );
