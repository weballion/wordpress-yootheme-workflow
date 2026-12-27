<?php
/**
 * Tasks of the site, kept in one option.
 *
 * Task: title, section, stage (before|after launch), status, date, user,
 * note (why, what it gives), result (what was done, how it was checked, what improved),
 * advice (a recommendation done or declined: it stays among the recommendations).
 */

defined( 'ABSPATH' ) || exit;

const SITE_CHECKLIST_OPTION   = 'site_checklist';
const SITE_CHECKLIST_STAGES   = [ 'before' => 'До запуска', 'after' => 'После запуска' ];
const SITE_CHECKLIST_STATUSES = [
	'open'    => 'Нужно сделать',
	'waiting' => 'Ждём ответа',
	'done'    => 'Выполнено',
	'skipped' => 'Не нужно',
	'advice'  => 'Рекомендация',
];

/**
 * All tasks: [ id => task ].
 */
function site_checklist_tasks(): array {
	return (array) get_option( SITE_CHECKLIST_OPTION, [] );
}

/**
 * Save all tasks and refresh their copy in the file.
 */
function site_checklist_save( array $tasks ): void {
	update_option( SITE_CHECKLIST_OPTION, $tasks, false );
	site_checklist_copy();
}

/**
 * One line of plain text. Tags stay as typed ("check <title>"): the page escapes them on output.
 */
function site_checklist_text( string $text ): string {
	return trim( preg_replace( '/[\s\p{Cc}]+/u', ' ', wp_check_invalid_utf8( $text ) ) );
}

/**
 * ID of a task: the same stage and title always give the same ID, so a repeated import makes no duplicates.
 * The letter keeps PHP from turning an all-digit ID into a number.
 */
function site_checklist_id( string $stage, string $title ): string {
	return 't' . substr( md5( "$stage|$title" ), 0, 8 );
}

/**
 * Add a task; an existing one keeps its status and only gets a new section or note.
 */
function site_checklist_add( string $title, string $stage, string $section = '', string $note = '', string $status = 'open' ): string {
	$title = site_checklist_text( $title );
	$tasks = site_checklist_tasks();
	$id    = site_checklist_id( $stage, $title );
	$old   = $tasks[ $id ] ?? [ 'status' => $status, 'date' => '', 'user' => '', 'section' => '', 'note' => '', 'result' => '' ];

	$tasks[ $id ] = [
		'title'   => $title,
		'stage'   => $stage,
		'section' => site_checklist_text( $section ) ?: $old['section'],
		'note'    => site_checklist_text( $note ) ?: $old['note'],
	] + $old;
	site_checklist_save( $tasks );
	return $id;
}

/**
 * Set the status and result of a task; false if there is no such task.
 */
function site_checklist_set_status( string $id, string $status, string $result = '' ): bool {
	$tasks = site_checklist_tasks();
	if ( ! isset( $tasks[ $id ], SITE_CHECKLIST_STATUSES[ $status ] ) ) {
		return false;
	}
	$task   = &$tasks[ $id ];
	$result = site_checklist_text( $result );
	$closed = 'open' !== $status && 'advice' !== $status;

	$task['advice'] = 'open' !== $status && site_checklist_is_advice( $task ); // Accepted, it becomes a task.
	$task['status'] = $status;
	$task['date']   = $closed ? wp_date( 'Y-m-d' ) : '';
	$task['user']   = $closed ? wp_get_current_user()->display_name : '';
	$task['result'] = $result ?: $task['result'];
	site_checklist_save( $tasks );
	return true;
}

/**
 * Remove tasks; returns how many were found.
 */
function site_checklist_remove( array $ids ): int {
	$tasks = site_checklist_tasks();
	$left  = array_diff_key( $tasks, array_flip( $ids ) );
	site_checklist_save( $left );
	return count( $tasks ) - count( $left );
}

/**
 * Whether a task belongs to the recommendations.
 */
function site_checklist_is_advice( array $task ): bool {
	return 'advice' === $task['status'] || ! empty( $task['advice'] );
}

/**
 * Tasks grouped by section, those without a section first: [ section => [ id => task ] ].
 *
 * @param string    $stage  Stage, empty for both.
 * @param bool|null $advice Only recommendations, only the others, or null for all.
 */
function site_checklist_sections( string $stage, ?bool $advice = null ): array {
	$sections = [ '' => [] ];
	foreach ( site_checklist_tasks() as $id => $task ) {
		$is_advice = site_checklist_is_advice( $task );
		if ( ( ! $stage || $stage === $task['stage'] ) && ( $advice ?? $is_advice ) === $is_advice ) {
			$sections[ $task['section'] ][ $id ] = $task;
		}
	}
	return array_filter( $sections );
}

/**
 * Number of tasks of a stage not closed yet.
 */
function site_checklist_open( string $stage ): int {
	return count( array_filter( site_checklist_tasks(), fn( $t ) => $stage === $t['stage'] && ! site_checklist_is_advice( $t ) && in_array( $t['status'], [ 'open', 'waiting' ], true ) ) );
}
