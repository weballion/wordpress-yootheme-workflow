<?php
/**
 * Signs of foreign code: PHP in uploads, code inside pictures, hidden PHP files, server settings that load a file before
 * every page, folders WordPress does not know, must-use plugins, users with full access, holes of YOOtheme Pro.
 * Read-only; file contents are never printed.
 *
 * Run by scripts/security-scan. Standalone: goes to the server through stdin.
 */

const SCAN_LIMIT    = 50;
const SCAN_PHP      = '/\.(php\d?|phtml|pht|phar)(\.|$)/i';
const SCAN_SETTINGS = '/^(\.user\.ini|php\.ini|\.htaccess)$/i';

/**
 * Known holes of YOOtheme Pro: name, what to say, affected versions from–to. Source: the CVE records and the changelog.
 * CVE-2026-102785 is confirmed for WordPress too (WPScan, Patchstack); the records of the others are about Joomla, the
 * WordPress edition has the same fixes. Update with references/security.md.
 */
const SCAN_HOLES_DATE = '2026-12-29';
const SCAN_HOLES      = [
	[ 'CVE-2026-154967', 'критическая уязвимость, через неё взламывают сайты на Joomla, обновить сразу', [ [ '4.5.0', '4.5.36' ], [ '5.0.0', '5.0.59' ], [ '5.1.0-beta.1', '5.1.0-beta.3' ] ] ],
	[ 'CVE-2026-102785', 'взлом без входа, дыру используют для атак, обновить сразу', [ [ '5.0.0', '5.0.52' ] ] ],
	[ 'CVE-2026-75115 и CVE-2026-76613', 'пользователь с правами участника может читать файлы и базу, обновить', [ [ '1.0.0', '4.5.33' ], [ '5.0.0', '5.0.40' ] ] ],
];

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
 * True for a translation file: PHP that only returns an array of strings.
 */
function scan_is_translation( string $code ): bool {
	$before = null;
	foreach ( token_get_all( $code ) as $token ) {
		$type = is_array( $token ) ? $token[0] : $token;
		if ( in_array( $type, [ T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ], true ) ) {
			continue;
		}
		$plain = in_array( $type, [ T_OPEN_TAG, T_RETURN, T_ARRAY, T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DOUBLE_ARROW, '[', ']', ',', ')', '.', ';' ], true );
		if ( ! $plain && ! ( '(' === $type && T_ARRAY === $before ) ) {
			return false;
		}
		$before = $type;
	}
	return true;
}

/**
 * True when a pattern of file names is only about PHP: "\.php$" and "\.ph(p|tml)$", not "\.(php|dat)$" and not all files.
 * Without PHP names, Apache variables, file tests like "-f" and "\d" no letters may be left; a negation is never about PHP only.
 */
function scan_is_php_only( string $pattern ): bool {
	$end  = '(?:p(?:s|\d+|\[[\d-]+\]\??)?|tml|t|ar)';
	$rest = preg_replace( "/(?:[\w-]+\\\\?\.)?ph(?:$end|\((?:\?:)?$end(?:\|$end)*\))(?![a-z])/i", '', $pattern, -1, $names );
	return $names && ! str_contains( $pattern, '!' ) && ! preg_match( '/[a-z]/i', preg_replace( '/%\{\w+\}|(?<!\w)-[a-z]\b|\\\\d|\(\?i\)/i', '', $rest ) );
}

/**
 * What a server settings file changes in the way PHP runs; empty when nothing.
 * Apache joins lines that end with a backslash; PHP does not, and takes a lone \r as the end of a line.
 */
function scan_settings( string $text, string $name ): string {
	$text = preg_match( '/ini$/i', $name ) ? str_replace( "\r", "\n", $text ) : str_replace( [ "\\\r\n", "\\\n" ], '', $text );
	$text = preg_replace( '/^\s*[#;].*$/m', '', $text );
	preg_match_all( '/auto_(?:pre|ap)pend_file["\']?+[ \t]*+=?+[ \t]*+["\']?+([^\s"\';]+)/i', $text, $loads );
	if ( array_diff( array_map( 'strtolower', $loads[1] ), [ 'none' ] ) ) {
		return 'ПОДОЗРИТЕЛЬНО: запускает файл перед каждой страницей';
	}
	$note  = '';
	$files = [];
	foreach ( preg_split( '/\R/', $text ) as $line ) {
		if ( preg_match( '/^\s*<(?:FilesMatch|Files|If)\s+(.*)>/i', $line, $found ) ) {
			$files[] = $found[1];
		} elseif ( preg_match( '/^\s*<\/(?:FilesMatch|Files|If)>/i', $line ) ) {
			array_pop( $files );
		} elseif ( preg_match( '/^\s*Add(?:Type|Handler)\s+\S*(?:php|cgi)\S*\s+(.+)$/i', $line, $found ) ) {
			foreach ( preg_split( '/\s+/', $found[1], -1, PREG_SPLIT_NO_EMPTY ) as $extension ) {
				if ( ! preg_match( '/^\.?(php\d*|phtml|pht|phar|phps)$/i', trim( $extension, '"\'' ) ) ) {
					return "ПОДОЗРИТЕЛЬНО: выполняет как код файлы $extension";
				}
			}
			$note = 'меняет обработку PHP, посмотреть';
		} elseif ( preg_match( '/^\s*(?:SetHandler|ForceType)\s.*(?:php|cgi)/i', $line ) ) {
			if ( ! scan_is_php_only( implode( ' ', $files ) ) ) {
				return 'ПОДОЗРИТЕЛЬНО: выполняет как код не только PHP-файлы';
			}
			$note = 'меняет обработку PHP, посмотреть';
		} elseif ( preg_match( '/^\s*RewriteRule\s+(.*)\[[^\]]*\b(?:H|handler|T|type)=[^\],]*(?:php|cgi)/i', $line, $found ) ) {
			if ( ! scan_is_php_only( $found[1] ) ) {
				return 'ПОДОЗРИТЕЛЬНО: выполняет как код не только PHP-файлы';
			}
			$note = 'меняет обработку PHP, посмотреть';
		} elseif ( preg_match( '/^\s*Options\s.*ExecCGI/i', $line ) ) {
			$note = 'меняет обработку PHP, посмотреть';
		}
	}
	return $note;
}

/**
 * Line about a file: path from the site root, size, date.
 */
function scan_file( string $path, string $note ): string {
	return '`' . str_replace( ABSPATH, '', $path ) . '`, ' . size_format( filesize( $path ) ) . ', ' . gmdate( 'Y-m-d', filemtime( $path ) ) . " — $note";
}

/**
 * Holes of this version of YOOtheme Pro.
 */
function scan_holes( string $version ): string {
	$found = [];
	foreach ( SCAN_HOLES as [ $name, $text, $ranges ] ) {
		foreach ( $ranges as [ $from, $to ] ) {
			if ( version_compare( $version, $from, '>=' ) && version_compare( $version, $to, '<=' ) ) {
				$found[] = "ОПАСНО: $name, $text";
			}
		}
	}
	if ( '4.5.37' === $version ) {
		$found[] = 'дыра закрыта, но версия падает с ошибкой: поставить 4.5.38 или новее';
	}
	return implode( '; ', $found ) ?: 'известных скилу дыр нет, список на ' . SCAN_HOLES_DATE . '; сверить с yootheme.com/changelog';
}

/**
 * Line about a folder WordPress does not know: how much PHP is in it. Without PHP: empty line.
 */
function scan_folder( string $path ): string {
	$number = 0;
	$bad    = [];
	foreach ( scan_tree( $path ) as $file ) {
		if ( $file->isFile() && $file->isReadable() && preg_match( SCAN_PHP, $file->getFilename() ) ) {
			++$number;
			if ( str_starts_with( scan_signs( (string) file_get_contents( $file->getPathname() ) ), 'ПОДОЗР' ) ) {
				$bad[] = '`' . substr( $file->getPathname(), strlen( $path ) + 1 ) . '`';
			}
		}
	}
	return ! $number ? '' : '`' . str_replace( ABSPATH, '', $path ) . "/` — PHP-файлов: $number" . ( $bad ? ', посмотреть ' . count( $bad ) . ': ' . implode( ', ', array_slice( $bad, 0, 5 ) ) . ( count( $bad ) > 5 ? ' …' : '' ) : '' );
}

/**
 * Everything inside a folder, folders too. Links are not followed.
 */
function scan_tree( string $path ): iterable {
	return is_dir( $path ) && is_readable( $path ) ? new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::SELF_FIRST,
		RecursiveIteratorIterator::CATCH_GET_CHILD
	) : [];
}

/**
 * Why a folder was not looked into: a link or no access. Empty for an ordinary one.
 */
function scan_closed( SplFileInfo $folder ): string {
	$short = str_replace( ABSPATH, '', $folder->getPathname() );
	if ( $folder->isLink() ) {
		return "`$short` — ссылка на `" . readlink( $folder->getPathname() ) . '`, внутрь не заходил';
	}
	return $folder->isReadable() ? '' : "`$short/` — нет доступа";
}

/**
 * Line about something that is there but is neither a file nor a folder for this user: a link to nowhere, no access.
 */
function scan_unopened( string $path ): string {
	return '`' . str_replace( ABSPATH, '', $path ) . '` — ' . ( is_link( $path ) ? 'ссылка на `' . readlink( $path ) . '`, ' : '' ) . 'не открывается';
}

/**
 * Names in a folder that are not in the list, with files or folders only.
 */
function scan_unknown( string $path, array $known, callable $type ): array {
	$names = array_diff( scandir( $path ) ?: [], [ '.', '..' ], $known );
	return array_values( array_filter( array_map( fn( $name ) => rtrim( $path, '/' ) . "/$name", $names ), fn( $item ) => $type( $item ) && ! is_link( $item ) ) );
}

/**
 * Users who can change the whole site: read from the database, so that a plugin hiding a user has no effect.
 * Must-use plugins and db.php are loaded even here and can still hide one.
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

if ( ( is_link( $root ) || file_exists( $root ) ) && ! ( is_dir( $root ) && is_readable( $root ) ) ) {
	$closed[] = scan_unopened( $root );
}
foreach ( scan_tree( $root ) as $file ) {
	$path = $file->getPathname();
	$name = $file->getFilename();
	if ( $file->isDir() ) {
		$closed[] = scan_closed( $file );
		continue;
	} elseif ( ! $file->isFile() ) {
		$closed[] = scan_unopened( $path );
		continue;
	}
	++$total;
	if ( ! $file->isReadable() ) {
		$closed[] = '`' . str_replace( ABSPATH, '', $path ) . '` — нет доступа';
	} elseif ( preg_match( SCAN_PHP, $name ) ) {
		$code = (string) file_get_contents( $path );
		if ( 'index.php' !== $name || ! scan_is_blank( $code ) ) {
			$php[] = scan_file( $path, scan_signs( $code ) );
		}
	} elseif ( in_array( strtolower( $name ), [ '.htaccess', '.user.ini', 'php.ini', 'web.config' ], true ) ) {
		$text     = (string) file_get_contents( $path );
		$risky    = scan_settings( $text, $name ) || preg_match( '/AddType|AddHandler|SetHandler|auto_(pre|ap)pend_file|php_value|ExecCGI/i', $text );
		$server[] = scan_file( $path, $risky ? 'ПОДОЗРИТЕЛЬНО: меняет обработку файлов' : 'обычно запрет доступа, посмотреть' );
	} elseif ( preg_match( '/\.(jpe?g|png|gif|webp|avif|ico|svg|bmp)$/i', $name ) && preg_match( '/<\?php|<\?=\s*[`$@a-z_]+\s*[(\[]/i', scan_edges( $path ) ) ) {
		$images[] = scan_file( $path, 'ПОДОЗРИТЕЛЬНО: PHP внутри картинки' );
	}
}

// The whole site by names: hidden PHP, server settings that change how PHP runs, links and closed folders.
$hidden  = [];
$loaders = [];
foreach ( array_unique( [ untrailingslashit( ABSPATH ), WP_CONTENT_DIR ] ) as $place ) {
	if ( WP_CONTENT_DIR === $place && str_starts_with( WP_CONTENT_DIR, ABSPATH ) ) {
		continue;
	}
	foreach ( scan_tree( $place ) as $file ) {
		$path  = $file->getPathname();
		$name  = $file->getFilename();
		$short = str_replace( ABSPATH, '', $path );
		if ( $path === $root || str_starts_with( $path, "$root/" ) ) {
			continue; // Checked above, even when it is a link.
		} elseif ( $file->isDir() ) {
			$closed[] = scan_closed( $file );
		} elseif ( ! $file->isFile() ) {
			$closed[] = scan_unopened( $path );
		} elseif ( $file->isLink() ) {
			if ( preg_match( SCAN_PHP, $name ) || preg_match( SCAN_PHP, basename( readlink( $path ) ) ) || preg_match( SCAN_SETTINGS, $name ) ) {
				$closed[] = "`$short` — ссылка на файл `" . readlink( $path ) . '`, не смотрел';
			}
		} elseif ( ! $file->isReadable() ) {
			if ( preg_match( SCAN_PHP, $name ) || preg_match( SCAN_SETTINGS, $name ) ) {
				$closed[] = "`$short` — нет доступа";
			}
		} elseif ( preg_match( SCAN_SETTINGS, $name ) ) {
			$note = scan_settings( (string) file_get_contents( $path ), $name );
			if ( $note || '.htaccess' !== strtolower( $name ) ) {
				$loaders[] = scan_file( $path, $note ?: 'настройки PHP, посмотреть' );
			}
		} elseif ( '.' === $name[0] && preg_match( SCAN_PHP, $name ) ) {
			$hidden[] = scan_file( $path, scan_signs( (string) file_get_contents( $path ) ) );
		}
	}
}

require_once ABSPATH . 'wp-admin/includes/plugin.php';

$is_php  = fn( $path ) => is_file( $path ) && is_readable( $path ) && '.' !== basename( $path )[0] && preg_match( SCAN_PHP, basename( $path ) );
$known   = [ 'index', 'wp-activate', 'wp-blog-header', 'wp-comments-post', 'wp-config', 'wp-config-sample', 'wp-cron', 'wp-links-opml', 'wp-load', 'wp-login', 'wp-mail', 'wp-settings', 'wp-signup', 'wp-trackback', 'xmlrpc' ];
$own     = [ 'advanced-cache', 'object-cache', 'db', 'db-error', 'maintenance', 'sunrise', 'install', 'blog-deleted', 'blog-inactive', 'blog-suspended', 'fatal-error-handler', 'php-error' ];
$names   = fn( $list ) => array_map( fn( $name ) => "$name.php", $list );
$filled  = fn( $path ) => $is_php( $path ) && ! ( 'index.php' === basename( $path ) && scan_is_blank( (string) file_get_contents( $path ) ) );
$extra   = array_merge( scan_unknown( ABSPATH, $names( $known ), $is_php ), scan_unknown( WP_CONTENT_DIR, $names( $own ), $filled ), scan_unknown( get_theme_root(), [], $filled ) );
$dropins = array_filter( array_map( fn( $name ) => WP_CONTENT_DIR . "/$name", $names( $own ) ), fn( $path ) => is_file( $path ) && is_readable( $path ) && ! is_link( $path ) );
foreach ( scan_tree( WP_LANG_DIR ) as $file ) {
	if ( ! $file->isLink() && $filled( $file->getPathname() ) && ! scan_is_translation( (string) file_get_contents( $file->getPathname() ) ) ) {
		$extra[] = $file->getPathname();
	}
}
$plugins = array_map( fn( $file ) => strtok( $file, '/' ), array_keys( get_plugins() ) );
$themes  = wp_get_themes( [ 'errors' => null ] );
// A theme has style.css, a set of themes has it one folder deeper.
$no_theme = fn( $path ) => is_dir( $path ) && is_readable( $path ) && ! is_file( "$path/style.css" ) && ! array_filter( scandir( $path ), fn( $name ) => '.' !== $name[0] && is_file( "$path/$name/style.css" ) );
$folders = array_merge(
	scan_unknown( ABSPATH, [ 'wp-admin', 'wp-includes', basename( WP_CONTENT_DIR ) ], 'is_dir' ),
	scan_unknown( WP_CONTENT_DIR, array_map( 'basename', [ WP_PLUGIN_DIR, WPMU_PLUGIN_DIR, get_theme_root(), $root, WP_LANG_DIR ] ), 'is_dir' ),
	is_dir( WPMU_PLUGIN_DIR ) ? scan_unknown( WPMU_PLUGIN_DIR, [], 'is_dir' ) : [],
	scan_unknown( get_theme_root(), [], $no_theme )
);
$foreign = array_merge( scan_unknown( WP_PLUGIN_DIR, $plugins, 'is_dir' ), scan_unknown( WP_PLUGIN_DIR, $plugins, $filled ) );

// By name: the folder may be renamed. Child themes are left out: their version is their own.
$yootheme = array_filter( $themes, fn( $theme, $slug ) => ! $theme->get( 'Template' ) && ( 'yootheme' === $slug || 0 === stripos( $theme->get( 'Name' ), 'yootheme' ) ), ARRAY_FILTER_USE_BOTH );
foreach ( $yootheme as $slug => $theme ) {
	$version = (string) $theme->get( 'Version' );
	echo "YOOtheme Pro $version, папка `$slug`: ", $version ? scan_holes( $version ) : 'НЕ ПРОВЕРЕНО: версии нет в style.css', "\n";
}
echo $yootheme ? '' : "YOOtheme Pro не найдена среди тем\n";
echo "Файлов в uploads просмотрено: $total\n";

sort( $php );
scan_section( 'PHP в uploads', $php );
scan_section( 'Код внутри картинок', $images );
scan_section( 'Настройки сервера в uploads', $server );
scan_section( 'Настройки PHP и сервера вне uploads: .user.ini, php.ini, .htaccess', $loaders );
scan_section( 'Скрытые PHP-файлы, имя с точки', $hidden );
scan_section( 'Папки с PHP сверх обычных в корне, wp-content, themes и mu-plugins', array_values( array_filter( array_map( 'scan_folder', $folders ) ) ) );
scan_section( 'В plugins, но не плагины: в списке админки и в сверке их нет', array_map( fn( $path ) => is_dir( $path ) ? ( scan_folder( $path ) ?: '`' . str_replace( ABSPATH, '', $path ) . '/` — ' . ( is_readable( $path ) ? 'PHP нет' : 'нет доступа' ) ) : scan_file( $path, scan_signs( (string) file_get_contents( $path ) ) ), $foreign ) );
scan_section( 'Лишние PHP-файлы в корне, wp-content, themes и languages', array_map( fn( $path ) => scan_file( $path, scan_signs( (string) file_get_contents( $path ) ) ), array_values( $extra ) ) );
scan_section( 'Служебные файлы wp-content: WordPress загружает их сам', array_map( fn( $path ) => scan_file( $path, str_replace( 'ПОДОЗРИТЕЛЬНО', 'посмотреть', scan_signs( (string) file_get_contents( $path ) ) ) ), array_values( $dropins ) ) );
scan_section( 'mu-plugins', array_map( fn( $file, $data ) => "`$file`" . ( $data['Name'] ? " — {$data['Name']}" : '' ) . ( $data['Author'] ? ', ' . wp_strip_all_tags( $data['Author'] ) : '' ), array_keys( get_mu_plugins() ), get_mu_plugins() ) );
preg_match_all( '/, (\d{4}-\d\d-\d\d) — ПОДОЗРИТЕЛЬНО/', implode( "\n", array_merge( $php, $images, $server, $loaders, $hidden ) ), $dates );
scan_section( 'Пользователи с правами администратора', scan_users( array_unique( $dates[1] ) ) );
$closed[] = 'темы: ' . implode( ', ', array_keys( $themes ) ) . ' — сверить с архивом автора или git: security.md, «Темы»';
scan_section( 'НЕ ПРОВЕРЕНО', array_values( array_filter( $closed ) ) );
echo "SCAN-END\n";
