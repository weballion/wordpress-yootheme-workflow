<?php
/**
 * Speed of pages on a phone: measurements and the "Запустить проверку" button.
 * Two sources: speed.json of the plugin, written by scripts/speed of the skill, and the button, which asks PageSpeed
 * Insights of Google and keeps results in the database. For that it needs the constant PAGESPEED_KEY in wp-config.php.
 */

defined( 'ABSPATH' ) || exit;

const SITE_PROJECT_SPEED_OPTION  = 'site_project_speed';
const SITE_PROJECT_SPEED_HISTORY = 10;

add_action( 'admin_post_site_project_speed', 'site_project_speed_update' );

/**
 * Measurements by page, old first: the very first one and the last ten. The key is the address measured last.
 */
function site_project_speed_pages(): array {
	$file  = SITE_PROJECT_DIR . '/speed.json';
	$rows  = is_readable( $file ) ? (array) json_decode( file_get_contents( $file ), true ) : [];
	$rows  = array_merge( $rows, (array) get_option( SITE_PROJECT_SPEED_OPTION, [] ) );
	$pages = [];
	usort( $rows, fn( $a, $b ) => $a['time'] <=> $b['time'] );
	foreach ( $rows as $row ) {
		$pages[ site_project_speed_url( $row['url'] ) ][] = $row;
	}
	$pages = array_map( 'site_project_speed_trim', $pages );
	return array_combine( array_map( fn( $rows ) => end( $rows )['url'], $pages ), $pages );
}

/**
 * The first measurement stays: it is the one "before the work".
 */
function site_project_speed_trim( array $rows ): array {
	return count( $rows ) > SITE_PROJECT_SPEED_HISTORY + 1 ? [ $rows[0], ...array_slice( $rows, -SITE_PROJECT_SPEED_HISTORY ) ] : $rows;
}

/**
 * One form of an address, to compare pages: with a slash at the end, letters instead of codes, the domain in Latin.
 */
function site_project_speed_url( string $url ): string {
	if ( ! preg_match( '~^(https?)://([^/?#]+)([^?#]*)(\?[^#]*)?~i', $url, $parts ) ) {
		return $url;
	}
	$host = rawurldecode( $parts[2] );
	$host = \WpOrg\Requests\IdnaEncoder::encode( function_exists( 'mb_strtolower' ) ? mb_strtolower( $host, 'UTF-8' ) : strtolower( $host ) );
	return strtolower( $parts[1] ) . '://' . $host . rtrim( rawurldecode( $parts[3] ), '/' ) . '/' . ( $parts[4] ?? '' );
}

/**
 * A local site is not measured: its numbers say nothing about the live one.
 */
function site_project_speed_is_local( string $url ): bool {
	return (bool) preg_match( '/(^|\.)(local|test|localhost)$/', (string) wp_parse_url( $url, PHP_URL_HOST ) );
}

/**
 * With a key the button saves the result here, without it Google shows the report in a new tab.
 */
function site_project_speed_has_key(): bool {
	return defined( 'PAGESPEED_KEY' ) && PAGESPEED_KEY;
}

/**
 * Handle the button: any page on the internet, usually of the live site.
 */
function site_project_speed_update(): void {
	check_admin_referer( 'site_project_speed' );
	if ( ! current_user_can( 'manage_options' ) || ! site_project_speed_has_key() ) {
		wp_die( 'Недостаточно прав или нет ключа Google.', '', [ 'response' => 403 ] );
	}
	$url = esc_url_raw( trim( wp_unslash( $_POST['url'] ?? '' ) ), [ 'http', 'https' ] );
	if ( ! wp_parse_url( $url, PHP_URL_HOST ) || site_project_speed_is_local( $url ) ) {
		set_transient( 'site_project_speed_error', 'Нужен полный адрес страницы прода: https://example.com/. Локальный сайт Google не видит.', MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=site-project-core#speed' ) );
		exit;
	}
	$row = site_project_speed_ask_google( $url );
	if ( is_string( $row ) ) {
		set_transient( 'site_project_speed_error', $row, MINUTE_IN_SECONDS );
	} else {
		$page   = site_project_speed_url( $url );
		$saved  = (array) get_option( SITE_PROJECT_SPEED_OPTION, [] );
		$rows   = array_values( array_filter( $saved, fn( $old ) => site_project_speed_url( $old['url'] ) === $page ) );
		$others = array_values( array_filter( $saved, fn( $old ) => site_project_speed_url( $old['url'] ) !== $page ) );
		update_option( SITE_PROJECT_SPEED_OPTION, [ ...$others, ...site_project_speed_trim( [ ...$rows, $row ] ) ], false );
	}
	wp_safe_redirect( admin_url( 'admin.php?page=site-project-core#speed' ) );
	exit;
}

/**
 * One measurement by PageSpeed Insights, or the text of the error.
 */
function site_project_speed_ask_google( string $url ): array|string {
	$response = wp_remote_get(
		'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?' . http_build_query( [ 'url' => $url, 'strategy' => 'mobile', 'category' => 'performance', 'key' => PAGESPEED_KEY ] ),
		[ 'timeout' => 90 ]
	);
	if ( is_wp_error( $response ) ) {
		return 'Google не ответил: ' . str_replace( PAGESPEED_KEY, '…', $response->get_error_message() );
	}
	$data  = json_decode( wp_remote_retrieve_body( $response ), true );
	$score = $data['lighthouseResult']['categories']['performance']['score'] ?? null;
	if ( null === $score ) {
		return 'Google не измерил страницу: ' . str_replace( PAGESPEED_KEY, '…', $data['error']['message'] ?? $data['lighthouseResult']['runtimeError']['message'] ?? 'причина не указана' );
	}
	$value = fn( $id ) => $data['lighthouseResult']['audits'][ $id ]['numericValue'] ?? null;
	return [
		'time'   => time(),
		'label'  => '',
		'source' => 'google',
		'url'    => $url,
		'score'  => (int) round( $score * 100 ),
		'fcp'    => $value( 'first-contentful-paint' ),
		'si'     => $value( 'speed-index' ),
		'lcp'    => $value( 'largest-contentful-paint' ),
		'cls'    => $value( 'cumulative-layout-shift' ),
		'tbt'    => $value( 'total-blocking-time' ),
		'ttfb'   => $value( 'server-response-time' ),
	];
}
