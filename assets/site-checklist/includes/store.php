<?php
/**
 * Tasks of the checklist, kept in one option: [ id => task ].
 *
 * Task: title, section, stage (before|after launch), status (open|done|skipped), date, user, note.
 */

defined( 'ABSPATH' ) || exit;

const SITE_CHECKLIST_OPTION   = 'site_checklist';
const SITE_CHECKLIST_STAGES   = [ 'before' => 'До запуска', 'after' => 'После запуска' ];
const SITE_CHECKLIST_STATUSES = [ 'open' => 'Нужно сделать', 'done' => 'Сделано', 'skipped' => 'Не нужно' ];

/**
 * All tasks.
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
 */
function site_checklist_id( string $stage, string $title ): string {
	return substr( md5( "$stage|$title" ), 0, 8 );
}

/**
 * Add a task or update its section and note; the status of an existing task is kept.
 */
function site_checklist_add( string $title, string $stage, string $section = '', string $note = '' ): string {
	$title = sanitize_text_field( $title );
	$tasks = site_checklist_tasks();
	$id    = site_checklist_id( $stage, $title );
	$old   = $tasks[ $id ] ?? [ 'status' => 'open', 'date' => '', 'user' => '', 'section' => '', 'note' => '' ];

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
 * Set the status of a task; false if there is no such task.
 */
function site_checklist_set_status( string $id, string $status, string $note = '' ): bool {
	$tasks = site_checklist_tasks();
	if ( ! isset( $tasks[ $id ], SITE_CHECKLIST_STATUSES[ $status ] ) ) {
		return false;
	}
	$tasks[ $id ]['status'] = $status;
	$tasks[ $id ]['date']   = 'open' === $status ? '' : wp_date( 'Y-m-d' );
	$tasks[ $id ]['user']   = 'open' === $status ? '' : wp_get_current_user()->display_name;
	$tasks[ $id ]['note']   = sanitize_text_field( $note ) ?: $tasks[ $id ]['note'];
	site_checklist_save( $tasks );
	return true;
}

/**
 * Tasks of a stage grouped by section: [ section => [ id => task ] ].
 */
function site_checklist_sections( string $stage ): array {
	$sections = [];
	foreach ( site_checklist_tasks() as $id => $task ) {
		if ( $stage === $task['stage'] ) {
			$sections[ $task['section'] ][ $id ] = $task;
		}
	}
	return $sections;
}

/**
 * Number of open tasks of a stage.
 */
function site_checklist_open( string $stage ): int {
	return count( array_filter( site_checklist_tasks(), fn( $t ) => $stage === $t['stage'] && 'open' === $t['status'] ) );
}
