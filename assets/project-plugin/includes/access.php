<?php
/**
 * How Claude can reach the live site. WordPress cannot find it out: Claude writes the constant after the quiz or after
 * checking the connection. It lives in code, so it gets to the live site even without commands there.
 * No addresses, logins or passwords here.
 */

defined( 'ABSPATH' ) || exit;

/**
 * One of the keys below or '' while it is unknown.
 */
const SITE_PROJECT_ACCESS = '';

/**
 * Access => [ row in the settings, note for the requests to Claude ].
 */
const SITE_PROJECT_ACCESS_TYPES = [
	'ssh'   => [ 'SSH и WP-CLI', 'SSH и WP-CLI есть' ],
	'files' => [ 'SSH без WP-CLI', 'SSH есть, WP-CLI нет: команды wp на проде не работают, файлы переносить можно' ],
	'sftp'  => [ 'только SFTP или FTP', 'только SFTP, команд на сервере нет: файлы загружаю я, настройки меняю в админке. Предложи способ без SSH' ],
	'admin' => [ 'только админка', 'только админка WordPress, без файлов и команд на сервере. Предложи способ без SSH' ],
];

add_filter( 'site_checklist_access', fn() => SITE_PROJECT_ACCESS_TYPES[ SITE_PROJECT_ACCESS ][1] ?? '' );

/**
 * Whether commands of WordPress run on the live site. Unknown access counts as yes: nothing extra is shown.
 */
function site_project_has_commands(): bool {
	return in_array( SITE_PROJECT_ACCESS, [ '', 'ssh' ], true );
}
