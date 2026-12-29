<?php
/**
 * Card "Скорость на телефоне" on the project page: history of measurements of each page.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Metric => [ name, good up to, poor above, format ]. The score is the other way round and is handled apart.
 */
const SITE_PROJECT_SPEED = [
	'lcp'  => [ 'Главное содержимое, LCP', 2500, 4000, 'с' ],
	'cls'  => [ 'Сдвиги, CLS', 0.1, 0.25, '' ],
	'tbt'  => [ 'Скрипты, TBT', 200, 600, 'мс' ],
	'ttfb' => [ 'Ответ сервера', 800, 1800, 'мс' ],
];

/**
 * The card. No measurements, no card.
 */
function site_project_speed_card(): void {
	$pages = site_project_speed_pages();
	if ( ! $pages ) {
		return;
	}
	echo '<div class="site-dash__card" id="speed"><h2>Скорость на телефоне</h2>';
	echo '<p class="site-dash__muted">Как в Google PageSpeed Insights. Хранятся первый замер и пять последних. Сравнивайте замеры из одного источника; разница в несколько баллов ничего не значит.</p>';
	$error = get_transient( 'site_project_speed_error' );
	$error && printf( '<p class="site-dash__error">%s</p>', esc_html( $error ) ) && delete_transient( 'site_project_speed_error' );
	array_map( 'site_project_speed_page', array_keys( $pages ), $pages );
	echo '</div>';
}

/**
 * One page: the table, new first, and the way to measure again.
 */
function site_project_speed_page( string $url, array $rows ): void {
	printf( '<h3><a href="%s">%s</a></h3><div class="site-dash__scroll"><table class="site-dash__speed"><tr><th scope="col">Когда</th><th scope="col">Оценка из 100</th>', esc_url( $url ), esc_html( $url ) );
	foreach ( SITE_PROJECT_SPEED as [ $name ] ) {
		printf( '<th scope="col">%s</th>', esc_html( $name ) );
	}
	echo '</tr>';
	foreach ( array_reverse( $rows ) as $row ) {
		$note = implode( ', ', array_filter( [ $row['label'], 'google' === $row['source'] ? 'Google' : 'с компьютера' ] ) );
		printf( '<tr><th scope="row">%s<small>%s</small></th>', esc_html( wp_date( get_option( 'date_format' ) . ' H:i', $row['time'] ) ), esc_html( $note ) );
		foreach ( [ 'score', ...array_keys( SITE_PROJECT_SPEED ) ] as $metric ) {
			echo site_project_speed_cell( $metric, $row[ $metric ] ?? null );
		}
		echo '</tr>';
	}
	echo '</table></div>';
	if ( ! site_project_speed_can_update( $url ) ) {
		site_checklist_prompt_field( "Обнови замер скорости страницы $url: scripts/speed из скила, подпись — после чего меряем. Покажи, что изменилось.", 'Измерить снова — запрос для Claude:' );
		return;
	}
	printf( '<form method="post" action="%s" onsubmit="const b=this.querySelector(\'button\');b.disabled=true;b.textContent=\'Измеряю, до минуты…\'"><input type="hidden" name="action" value="site_project_speed"><input type="hidden" name="url" value="%s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr( $url ) );
	wp_nonce_field( 'site_project_speed', '_wpnonce', false );
	echo '<button class="button">Обновить</button></form>';
}

/**
 * One number with its level: good, middle or poor.
 */
function site_project_speed_cell( string $metric, int|float|null $value ): string {
	if ( null === $value ) {
		return '<td>—</td>';
	}
	if ( 'score' === $metric ) {
		$level = $value >= 90 ? 'хорошо' : ( $value >= 50 ? 'средне' : 'плохо' );
		$text  = (string) $value;
	} else {
		[ , $good, $poor, $unit ] = SITE_PROJECT_SPEED[ $metric ];
		$level = $value <= $good ? 'хорошо' : ( $value <= $poor ? 'средне' : 'плохо' );
		$text  = 'с' === $unit ? number_format_i18n( $value / 1000, 1 ) . ' с' : trim( number_format_i18n( $value, 'cls' === $metric ? 2 : 0 ) . " $unit" );
	}
	$class = [ 'хорошо' => 'good', 'средне' => 'middle', 'плохо' => 'poor' ][ $level ];
	return sprintf( '<td class="is-%s"><b>%s</b> <small>%s</small></td>', $class, esc_html( $text ), esc_html( $level ) );
}
