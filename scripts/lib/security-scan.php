<?php
/**
 * Signs of foreign code: PHP in uploads, code inside pictures, server settings in uploads, extra files in the root,
 * must-use plugins, users with full access, version of YOOtheme Pro. Read-only; file contents are never printed.
 *
 * Run by scripts/security-scan. Standalone: goes to the server through stdin.
 */

const SCAN_LIMIT = 50;

/**
 * Print a section: found lines or "not found".
 */
function scan_section( string $title, array $lines ): void {
	echo "\n### $title: ", count( $lines ) ?: 'не найдено', "\n";
	foreach ( array_slice( $lines, 0, SCAN_LIMIT ) as $line ) {
		echo "- $line\n";
	}
	if ( count( $lines ) > SCAN_LIMIT ) {
		echo '- … ещё ', count( $lines ) - SCAN_LIMIT, "\n";
	}
}

/**
 * Beginning and end of a file: code hidden in a picture sits there.
 */
function scan_edges( string $path ): string {
	$edge = 65536;
	$size = filesize( $path );
	$text = (string) file_get_contents( $path, false, null, 0, $edge );
	return $size > $edge ? $text . file_get_contents( $path, false, null, max( $edge, $size - $edge ) ) : $text;
}

/**
 * What a PHP file is able to do, by the functions it names.
 */
function scan_signs( string $code ): string {
	$signs = [
		'выполняет команды или код' => '/\b(eval|assert|system|exec|shell_exec|passthru|proc_open|popen|create_function)\s*\(/i',
		'пишет файлы'               => '/\b(move_uploaded_file|file_put_contents|fwrite|copy)\s*\(/i',
		'код зашифрован'            => '/\b(base64_decode|gzinflate|gzuncompress|str_rot13|hex2bin)\s*\(/i',
		'берёт данные из запроса'   => '/\$_(GET|POST|REQUEST|COOKIE|FILES|SERVER)\b|php:\/\/input/i',
		'маскируется под картинку'  => '/^(GIF8|\x89PNG|\xFF\xD8\xFF|RIFF)/',
	];
	$found = array_keys( array_filter( $signs, fn( $pattern ) => preg_match( $pattern, $code ) ) );
	return $found ? 'ПОДОЗРИТЕЛЬНО: ' . implode( ', ', $found ) : 'явных признаков нет, посмотреть';
}

/**
 * True for a stub: only comments and "silence is golden".
 */
function scan_is_blank( string $code ): bool {
	foreach ( token_get_all( $code ) as $token ) {
		if ( ! is_array( $token ) || ! in_array( $token[0], [ T_OPEN_TAG, T_CLOSE_TAG, T_COMMENT, T_DOC_COMMENT, T_WHITESPACE ], true ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Line about a file: path from the site root, size, date.
 */
function scan_file( string $path, string $note ): string {
	return '`' . str_replace( ABSPATH, '', $path ) . '`, ' . size_format( filesize( $path ) ) . ', ' . gmdate( 'Y-m-d', filemtime( $path ) ) . " — $note";
}

/**
 * Users who can change the whole site: read straight from the database, so that code hiding a user has no effect.
 * $days: dates of suspicious files, to mark users created around them.
 */
function scan_users( array $days ): array {
	global $wpdb;
	$powers = [ 'manage_options', 'create_users', 'promote_users', 'install_plugins', 'edit_plugins', 'edit_themes' ];
	$roles  = (array) get_option( $wpdb->get_blog_prefix() . 'user_roles', [] );
	$rows   = $wpdb->get_results( $wpdb->prepare(
		"SELECT u.ID, u.user_login, u.user_registered, m.meta_value FROM $wpdb->users u JOIN $wpdb->usermeta m ON m.user_id = u.ID WHERE m.meta_key = %s ORDER BY u.user_registered",
		$wpdb->get_blog_prefix() . 'capabilities'
	) );
	$lines  = [];
	foreach ( $rows as $row ) {
		$own = array_keys( array_filter( (array) @unserialize( $row->meta_value, [ 'allowed_classes' => false ] ) ) );
		$can = $own;
		foreach ( $own as $role ) {
			$can = array_merge( $can, array_keys( array_filter( $roles[ $role ]['capabilities'] ?? [] ) ) );
		}
		$super = is_multisite() && in_array( $row->user_login, get_super_admins(), true );
		if ( ! $super && ! array_intersect( $powers, $can ) ) {
			continue;
		}
		$notes = [ implode( ', ', $own ) ];
		if ( ! $super && ! in_array( 'administrator', $own, true ) ) {
			$notes[] = 'ПОДОЗРИТЕЛЬНО: права администратора без этой роли';
		}
		foreach ( $days as $day ) {
			if ( abs( strtotime( $day ) - strtotime( substr( $row->user_registered, 0, 10 ) ) ) <= DAY_IN_SECONDS ) {
				$notes[] = 'ПОДОЗРИТЕЛЬНО: создан в дни подозрительных файлов';
				break;
			}
		}
		$logins = array_column( (array) get_user_meta( $row->ID, 'session_tokens', true ), 'login' );
		if ( $logins ) {
			$notes[] = 'последний действующий вход ' . gmdate( 'Y-m-d', max( $logins ) );
		}
		foreach ( (array) get_user_meta( $row->ID, '_application_passwords', true ) as $password ) {
			if ( isset( $password['name'] ) ) {
				$notes[] = "пароль приложения «{$password['name']}» от " . gmdate( 'Y-m-d', $password['created'] ) . ( $password['last_used'] ? ', использован ' . gmdate( 'Y-m-d', $password['last_used'] ) : ', не использован' );
			}
		}
		$lines[] = "`{$row->user_login}` (ID {$row->ID}), с " . substr( $row->user_registered, 0, 10 ) . ' — ' . implode( '; ', $notes );
	}
	return $lines;
}

$root   = wp_get_upload_dir()['basedir'];
$php    = [];
$images = [];
$server = [];
$closed = [];
$total  = 0;
$files  = is_dir( $root ) ? new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
	RecursiveIteratorIterator::LEAVES_ONLY,
	RecursiveIteratorIterator::CATCH_GET_CHILD
) : [];

foreach ( $files as $file ) {
	$path = $file->getPathname();
	$name = $file->getFilename();
	if ( ! $file->isFile() ) {
		continue;
	}
	++$total;
	if ( ! $file->isReadable() ) {
		$closed[] = '`' . str_replace( ABSPATH, '', $path ) . '`';
	} elseif ( preg_match( '/\.(php\d?|phtml|pht|phar)(\.|$)/i', $name ) ) {
		$code = (string) file_get_contents( $path );
		if ( 'index.php' !== $name || ! scan_is_blank( $code ) ) {
			$php[] = scan_file( $path, scan_signs( $code ) );
		}
	} elseif ( in_array( strtolower( $name ), [ '.htaccess', '.user.ini', 'php.ini', 'web.config' ], true ) ) {
		$risky    = preg_match( '/AddType|AddHandler|SetHandler|auto_(pre|ap)pend_file|php_value|ExecCGI/i', (string) file_get_contents( $path ) );
		$server[] = scan_file( $path, $risky ? 'ПОДОЗРИТЕЛЬНО: меняет обработку файлов' : 'обычно запрет доступа, посмотреть' );
	} elseif ( preg_match( '/\.(jpe?g|png|gif|webp|avif|ico|svg|bmp)$/i', $name ) && preg_match( '/<\?php|<\?=\s*[`$@a-z_]+\s*[(\[]/i', scan_edges( $path ) ) ) {
		$images[] = scan_file( $path, 'ПОДОЗРИТЕЛЬНО: PHP внутри картинки' );
	}
}

$known = [ 'index', 'wp-activate', 'wp-blog-header', 'wp-comments-post', 'wp-config', 'wp-config-sample', 'wp-cron', 'wp-links-opml', 'wp-load', 'wp-login', 'wp-mail', 'wp-settings', 'wp-signup', 'wp-trackback', 'xmlrpc' ];
$extra = array_filter( glob( ABSPATH . '*.php' ), fn( $path ) => ! in_array( basename( $path, '.php' ), $known, true ) );
$own   = [ 'index', 'advanced-cache', 'object-cache', 'db', 'db-error', 'maintenance', 'sunrise', 'install', 'blog-deleted', 'blog-inactive', 'blog-suspended', 'fatal-error-handler', 'php-error' ];
$extra = array_merge( $extra, array_filter( glob( WP_CONTENT_DIR . '/*.php' ), fn( $path ) => ! in_array( basename( $path, '.php' ), $own, true ) ) );

require_once ABSPATH . 'wp-admin/includes/plugin.php';

$theme   = wp_get_theme( 'yootheme' );
$version = $theme->exists() ? $theme->get( 'Version' ) : '';
if ( $version ) {
	$open = version_compare( $version, '5.0.0', '>=' ) && version_compare( $version, '5.0.53', '<' );
	echo "YOOtheme Pro $version: ", $open ? 'ОПАСНО: гость может загрузить и запустить свой код (CVE-2026-102785), обновить сразу' : 'не в диапазоне CVE-2026-102785 (5.0.0–5.0.52)', "\n";
}
echo "Файлов в uploads просмотрено: $total\n";

sort( $php );
scan_section( 'PHP в uploads', $php );
scan_section( 'Код внутри картинок', $images );
scan_section( 'Настройки сервера в uploads', $server );
scan_section( 'Лишние PHP-файлы в корне и wp-content', array_map( fn( $path ) => scan_file( $path, scan_signs( (string) file_get_contents( $path ) ) ), array_values( $extra ) ) );
scan_section( 'mu-plugins', array_map( fn( $file, $data ) => "`$file`" . ( $data['Name'] ? " — {$data['Name']}" : '' ) . ( $data['Author'] ? ', ' . wp_strip_all_tags( $data['Author'] ) : '' ), array_keys( get_mu_plugins() ), get_mu_plugins() ) );
preg_match_all( '/, (\d{4}-\d\d-\d\d) — ПОДОЗРИТЕЛЬНО/', implode( "\n", array_merge( $php, $images, $server ) ), $dates );
scan_section( 'Пользователи с правами администратора', scan_users( array_unique( $dates[1] ) ) );
if ( $closed ) {
	scan_section( 'НЕ ПРОВЕРЕНО, нет доступа', $closed );
}
