<?php
/**
 * Checklist on the project page. Only shows: tasks and statuses are changed by Claude with WP-CLI.
 */

defined( 'ABSPATH' ) || exit;

const SITE_CHECKLIST_ICONS = [ 'open' => 'marker', 'waiting' => 'clock', 'done' => 'yes-alt', 'skipped' => 'minus', 'advice' => 'lightbulb' ];

/**
 * Number of tasks to do now, as a menu badge. The menu item itself is added by the page of the project.
 */
function site_checklist_badge(): string {
	$open = site_checklist_open( 'before' ) ?: site_checklist_open( 'after' );
	return $open ? sprintf( ' <span class="awaiting-mod">%d</span>', $open ) : '';
}

/**
 * Numbers for the top of the page: [ label => number ].
 */
function site_checklist_numbers(): array {
	$count = array_count_values( array_column( site_checklist_tasks(), 'status' ) );
	$after = site_checklist_open( 'after' );
	return [ 'Осталось до запуска' => site_checklist_open( 'before' ) ] + ( $after ? [ 'Осталось после запуска' => $after ] : [] ) + [
		'Ждём ответа'  => $count['waiting'] ?? 0,
		'Сделано'      => $count['done'] ?? 0,
		'Рекомендации' => $count['advice'] ?? 0,
	];
}

/**
 * Whether a task needs nothing more.
 */
function site_checklist_is_closed( array $task ): bool {
	return in_array( $task['status'], [ 'done', 'skipped' ], true );
}

/**
 * Card with both stages and the recommendations.
 */
function site_checklist_card(): void {
	echo '<div class="site-dash__card" id="checklist"><h2>Чек-лист</h2>';
	echo '<p class="site-dash__muted">Список ведёт Claude: закрывает задачи после работы и добавляет новые. Сделали что-то сами или задача не нужна — напишите ему.</p>';
	foreach ( SITE_CHECKLIST_STAGES as $stage => $label ) {
		$sections = site_checklist_sections( $stage, false );
		$total    = array_sum( array_map( 'count', $sections ) );
		if ( $total ) {
			$closed = $total - site_checklist_open( $stage );
			printf( '<h3>%s<span class="site-dash__muted">%d из %d</span></h3>', esc_html( $label ), $closed, $total );
			printf( '<progress class="site-dash__progress" max="%d" value="%d"></progress>', $total, $closed );
			array_map( 'site_checklist_section', array_keys( $sections ), $sections );
		}
	}
	$advice = site_checklist_sections( '', true );
	if ( $advice ) {
		echo '<h3>Рекомендации</h3><p class="site-dash__muted">Не обязательны. Понравилась — напишите Claude, он добавит её в задачи.</p>';
		array_map( 'site_checklist_section', array_keys( $advice ), $advice );
	}
	echo '</div>';
}

/**
 * One section, collapsed: open tasks first, closed ones after them.
 */
function site_checklist_section( string $name, array $tasks ): void {
	$closed = array_filter( $tasks, 'site_checklist_is_closed' );
	$open   = array_diff_key( $tasks, $closed );
	printf(
		'<details class="site-dash__section%s"><summary><b>%s</b> <span>— %s</span></summary><ul class="site-dash__tasks">',
		$open ? '' : ' is-done',
		esc_html( $name ?: 'Общее' ),
		$open ? ( 'advice' === reset( $open )['status'] ? '' : 'осталось ' ) . count( $open ) . ( $closed ? ', закрыто ' . count( $closed ) : '' ) : 'всё закрыто'
	);
	array_map( 'site_checklist_row', [ ...array_values( $open ), ...array_values( $closed ) ] );
	echo '</ul></details>';
}

/**
 * Text for output: escaped, `words in backticks` as code.
 */
function site_checklist_html( string $text ): string {
	return preg_replace( '/`([^`]+)`/', '<code>$1</code>', esc_html( $text ) );
}

/**
 * One task: what, why, and how it ended.
 */
function site_checklist_row( array $task ): void {
	$status = SITE_CHECKLIST_STATUSES[ $task['status'] ];
	$notes  = site_checklist_is_closed( $task )
		? [ implode( ', ', array_filter( [ $status, $task['date'] ] ) ) . ( $task['result'] ? ': ' . $task['result'] : '' ) ]
		: [ $task['note'], 'waiting' === $task['status'] ? implode( ': ', array_filter( [ $status, $task['result'] ] ) ) : '' ];
	printf(
		'<li class="is-%s"><span class="dashicons dashicons-%s" title="%s"></span><div>%s',
		esc_attr( $task['status'] ),
		esc_attr( SITE_CHECKLIST_ICONS[ $task['status'] ] ),
		esc_attr( $status ),
		site_checklist_html( $task['title'] )
	);
	foreach ( array_filter( $notes ) as $note ) {
		printf( '<p>%s</p>', site_checklist_html( $note ) );
	}
	echo '</div></li>';
}
