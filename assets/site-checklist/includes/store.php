<?php
/**
 * Tasks and journal of the site, kept in two options.
 *
 * Task: title, section, stage (before|after launch), status, date, user,
 * note (why, what it gives), result (what was done, how it was checked, what improved).
 * Journal entry: date, user, text.
 */

defined( 'ABSPATH' ) || exit;

const SITE_CHECKLIST_OPTION   = 'site_checklist';
const SITE_JOURNAL_OPTION     = 'site_checklist_journal';
const SITE_CHECKLIST_STAGES   = [ 'before' => 'До запуска', 'after' => 'После запуска' ];
const SITE_CHECKLIST_STATUSES = [
	'open'    => 'Нужно сделать',
	'waiting' => 'Ждём ответа',
	'done'    => 'Сделано',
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
 * Save all tasks.
 */
function site_checklist_save( array $tasks ): void {
	update_option( SITE_CHECKLIST_OPTION, $tasks, false );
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
	$title = sanitize_text_field( $title );
	$tasks = site_checklist_tasks();
	$id    = site_checklist_id( $stage, $title );
	$old   = $tasks[ $id ] ?? [ 'status' => $status, 'date' => '', 'user' => '', 'section' => '', 'note' => '', 'result' => '' ];

	$tasks[ $id ] = [
		'title'   => $title,
		'stage'   => $stage,
		'section' => sanitize_text_field( $section ) ?: $old['section'],
		'note'    => sanitize_text_field( $note ) ?: $old['note'],
	] + $old;
	site_checklist_save( $tasks );
	return $id;
}

/**
 * Set the status and result of a task and record it in the journal; false if there is no such task.
 */
function site_checklist_set_status( string $id, string $status, string $result = '' ): bool {
	$tasks = site_checklist_tasks();
	if ( ! isset( $tasks[ $id ], SITE_CHECKLIST_STATUSES[ $status ] ) ) {
		return false;
	}
	$task   = &$tasks[ $id ];
	$result = sanitize_text_field( $result );
	$closed = 'open' !== $status && 'advice' !== $status;

	$task['status'] = $status;
	$task['date']   = $closed ? wp_date( 'Y-m-d' ) : '';
	$task['user']   = $closed ? wp_get_current_user()->display_name : '';
	$task['result'] = $result ?: $task['result'];
	site_checklist_save( $tasks );
	site_checklist_log( SITE_CHECKLIST_STATUSES[ $status ] . ": {$task['title']}" . ( $result ? " — $result" : '' ) );
	return true;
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
		$is_advice = 'advice' === $task['status'];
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
	return count( array_filter( site_checklist_tasks(), fn( $t ) => $stage === $t['stage'] && in_array( $t['status'], [ 'open', 'waiting' ], true ) ) );
}

/**
 * Journal entries, oldest first.
 */
function site_checklist_journal(): array {
	return (array) get_option( SITE_JOURNAL_OPTION, [] );
}

/**
 * Add a journal entry; the same text on the same date is not repeated.
 */
function site_checklist_log( string $text, string $date = '' ): void {
	$entry   = [ 'date' => $date ?: wp_date( 'Y-m-d' ), 'text' => sanitize_text_field( $text ), 'user' => wp_get_current_user()->display_name ];
	$journal = site_checklist_journal();
	foreach ( $journal as $old ) {
		if ( $old['date'] === $entry['date'] && $old['text'] === $entry['text'] ) {
			return;
		}
	}
	$journal[] = $entry;
	usort( $journal, fn( $a, $b ) => $a['date'] <=> $b['date'] );
	update_option( SITE_JOURNAL_OPTION, $journal, false );
}
