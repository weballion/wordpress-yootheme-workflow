<?php
/**
 * Card "Скорость на телефоне" on the project page: the last measurement looks like a Lighthouse report, older ones are in a table.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Metric => [ name, abbreviation, good up to, poor above, unit ]. Limits are those of Lighthouse for phones.
 */
const SITE_PROJECT_SPEED = [
	'fcp'  => [ 'Первое появление содержимого', 'FCP', 1800, 3000, 'с' ],
	'lcp'  => [ 'Появление главного содержимого', 'LCP', 2500, 4000, 'с' ],
	'tbt'  => [ 'Время блокировки скриптами', 'TBT', 200, 600, 'мс' ],
	'cls'  => [ 'Сдвиги при загрузке', 'CLS', 0.1, 0.25, '' ],
	'si'   => [ 'Индекс скорости', 'SI', 3400, 5800, 'с' ],
	'ttfb' => [ 'Ответ сервера', 'TTFB', 800, 1800, 'мс' ],
];

const SITE_PROJECT_SPEED_LEVELS = [ 'good' => 'хорошо', 'middle' => 'средне', 'poor' => 'плохо' ];

/**
 * The card: the button and the measurements.
 */
function site_project_speed_card(): void {
	$pages = site_project_speed_pages();
	echo '<div class="site-dash__card" id="speed"><h2>Скорость на телефоне</h2>';
	$error = get_transient( 'site_project_speed_error' );
	$error && printf( '<p class="site-dash__error">%s</p>', esc_html( $error ) ) && delete_transient( 'site_project_speed_error' );
	site_project_speed_start( array_values( array_filter( array_keys( $pages ), fn( $url ) => ! site_project_speed_is_local( $url ) ) ) );
	$pages && print( '<p class="site-dash__muted site-speed__about">Хранятся первый замер и десять последних. Сравнивайте замеры из одного источника; разница в несколько баллов ничего не значит.</p>' );
	array_map( 'site_project_speed_page', array_keys( $pages ), $pages );
	echo '</div>';
}

/**
 * The button. With a key the result is saved on this page, without it PageSpeed Insights opens in a new tab.
 */
function site_project_speed_start( array $urls ): void {
	$key  = site_project_speed_has_key();
	$home = home_url( '/' );
	$url  = $urls[0] ?? ( site_project_speed_is_local( $home ) ? '' : $home );
	printf( '<form class="site-speed__start" action="%s" %s>', esc_url( $key ? admin_url( 'admin-post.php' ) : 'https://pagespeed.web.dev/analysis' ), $key ? 'method="post" onsubmit="const b=this.querySelector(\'button\');b.disabled=true;b.textContent=\'Проверяю, до минуты…\'"' : 'method="get" target="_blank" rel="noopener"' );
	echo $key ? '<input type="hidden" name="action" value="site_project_speed">' . wp_nonce_field( 'site_project_speed', '_wpnonce', false, false ) : '<input type="hidden" name="form_factor" value="mobile">';
	printf( '<label for="speed-url">Страница прода</label><input id="speed-url" type="url" name="url" value="%s" placeholder="https://example.com/" list="speed-urls" required><button class="button button-primary">Запустить проверку</button><datalist id="speed-urls">', esc_attr( $url ) );
	foreach ( $urls as $one ) {
		printf( '<option value="%s">', esc_attr( $one ) );
	}
	echo '</datalist></form>';
	if ( $key ) {
		echo '<p class="site-dash__muted">Проверяет Google PageSpeed Insights, результат появится здесь. Это займёт до минуты.</p>';
		return;
	}
	echo '<p class="site-dash__muted">Откроется отчёт Google PageSpeed Insights в новой вкладке, здесь он не сохранится. Чтобы сохранялся, нужен бесплатный ключ Google в <code>wp-config.php</code>: <code>PAGESPEED_KEY</code>.</p>';
	site_checklist_prompt_field( 'Измерь скорость прода' . ( $urls ? ' на тех же страницах: ' . implode( ', ', $urls ) : ': главная, раздел и одна запись' ) . '. Команда scripts/speed из скила, подпись — после чего меряем. Покажи, что изменилось.', 'Измерить и сохранить здесь — запрос для Claude:' );
}

/**
 * One page: the last measurement and the history.
 */
function site_project_speed_page( string $url, array $rows ): void {
	printf( '<section class="site-speed"><h3><a href="%s">%s</a></h3>', esc_url( $url ), esc_html( $url ) );
	site_project_speed_is_local( $url ) && print( '<p class="site-dash__muted">Это локальный сайт: о скорости прода числа не говорят.</p>' );
	site_project_speed_report( end( $rows ) );
	count( $rows ) > 1 && site_project_speed_history( array_reverse( $rows ) );
	echo '</section>';
}

/**
 * The gauge and the metrics, as in a Lighthouse report.
 */
function site_project_speed_report( array $row ): void {
	$score = (int) $row['score'];
	$level = site_project_speed_level( 'score', $score );
	printf(
		'<div class="site-speed__top"><div class="site-speed__gauge is-%s" role="img" aria-label="Оценка %d из 100, %s"><svg viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="56"/><circle class="site-speed__arc" cx="60" cy="60" r="56" pathLength="100" stroke-dasharray="%d 100"/></svg><b>%d</b></div>',
		esc_attr( $level ), $score, esc_html( SITE_PROJECT_SPEED_LEVELS[ $level ] ), $score, $score
	);
	$spread = $row['spread'] ?? [];
	$note   = array_filter( [ site_project_speed_when( $row ), site_project_speed_note( $row ), $spread ? 'три прогона: ' . implode( '–', $spread ) : '' ] );
	printf( '<div><strong>Производительность</strong><p class="site-dash__muted">%s</p>', esc_html( implode( ' · ', $note ) ) );
	echo '<p class="site-speed__scale"><span class="is-poor">0–49</span><span class="is-middle">50–89</span><span class="is-good">90–100</span></p></div></div><div class="site-speed__metrics">';
	foreach ( SITE_PROJECT_SPEED as $metric => [ $name, $short ] ) {
		$value = $row[ $metric ] ?? null;
		$level = site_project_speed_level( $metric, $value );
		printf(
			'<div class="site-speed__metric is-%s"><span>%s, %s</span><b>%s</b><span class="screen-reader-text">%s</span></div>',
			esc_attr( $level ), esc_html( $name ), esc_html( $short ), esc_html( site_project_speed_text( $metric, $value ) ), esc_html( SITE_PROJECT_SPEED_LEVELS[ $level ] ?? 'нет данных' )
		);
	}
	echo '</div>';
}

/**
 * All kept measurements, new first.
 */
function site_project_speed_history( array $rows ): void {
	printf( '<details class="site-speed__history" open><summary>История: %d</summary><div class="site-dash__scroll"><table class="site-dash__speed"><tr><th scope="col">Когда</th><th scope="col">Оценка</th>', count( $rows ) );
	foreach ( SITE_PROJECT_SPEED as [ $name, $short ] ) {
		printf( '<th scope="col"><abbr title="%s">%s</abbr></th>', esc_attr( $name ), esc_html( $short ) );
	}
	echo '</tr>';
	foreach ( $rows as $row ) {
		printf( '<tr><th scope="row">%s<small>%s</small></th>', esc_html( site_project_speed_when( $row ) ), esc_html( site_project_speed_note( $row ) ) );
		foreach ( [ 'score', ...array_keys( SITE_PROJECT_SPEED ) ] as $metric ) {
			$value = $row[ $metric ] ?? null;
			$level = site_project_speed_level( $metric, $value );
			printf( '<td class="is-%s">%s<span class="screen-reader-text"> %s</span></td>', esc_attr( $level ), esc_html( site_project_speed_text( $metric, $value ) ), esc_html( SITE_PROJECT_SPEED_LEVELS[ $level ] ?? 'нет данных' ) );
		}
		echo '</tr>';
	}
	echo '</table></div></details>';
}

function site_project_speed_when( array $row ): string {
	return wp_date( get_option( 'date_format' ) . ' H:i', $row['time'] );
}

/**
 * What the measurement is for and who made it.
 */
function site_project_speed_note( array $row ): string {
	return implode( ', ', array_filter( [ $row['label'], 'google' === $row['source'] ? 'Google' : 'с компьютера' ] ) );
}

/**
 * Level of a number: good, middle, poor, or none without a number.
 */
function site_project_speed_level( string $metric, int|float|null $value ): string {
	if ( null === $value ) {
		return 'none';
	}
	if ( 'score' === $metric ) {
		return $value >= 90 ? 'good' : ( $value >= 50 ? 'middle' : 'poor' );
	}
	[ , , $good, $poor ] = SITE_PROJECT_SPEED[ $metric ];
	return $value <= $good ? 'good' : ( $value <= $poor ? 'middle' : 'poor' );
}

/**
 * A number as text with its unit.
 */
function site_project_speed_text( string $metric, int|float|null $value ): string {
	if ( null === $value ) {
		return '—';
	}
	$unit = SITE_PROJECT_SPEED[ $metric ][4] ?? '';
	return 'с' === $unit ? number_format_i18n( $value / 1000, 1 ) . ' с' : trim( number_format_i18n( $value, 'cls' === $metric ? 2 : 0 ) . " $unit" );
}
