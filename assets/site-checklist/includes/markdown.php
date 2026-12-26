<?php
/**
 * Import and export of the checklist as Markdown.
 *
 * "## До запуска" and "## После запуска" are stages, "### …" sections, "- [ ]" open, "- [x]" done,
 * "- [-]" not needed; an indented line under a task is its note.
 */

defined( 'ABSPATH' ) || exit;

const SITE_CHECKLIST_MARKS = [ 'open' => ' ', 'done' => 'x', 'skipped' => '-' ];

/**
 * Import tasks; a mark in the file closes an open task, an empty box never reopens a closed one.
 */
function site_checklist_import( string $markdown ): int {
	$stage   = '';
	$section = '';
	$id      = '';
	$count   = 0;
	foreach ( preg_split( '/\R/u', $markdown ) as $line ) {
		if ( preg_match( '/^## (.+)$/u', $line, $m ) ) {
			$stage   = (string) array_search( trim( $m[1] ), SITE_CHECKLIST_STAGES, true );
			$section = '';
			$id      = '';
		} elseif ( preg_match( '/^### (.+)$/u', $line, $m ) ) {
			$section = trim( $m[1] );
			$id      = '';
		} elseif ( $stage && preg_match( '/^- \[([ xX-])\] (.+)$/u', $line, $m ) ) {
			$id     = site_checklist_add( $m[2], $stage, $section );
			$status = array_search( strtolower( $m[1] ), SITE_CHECKLIST_MARKS, true );
			if ( 'open' !== $status && 'open' === site_checklist_tasks()[ $id ]['status'] ) {
				site_checklist_set_status( $id, $status );
			}
			++$count;
		} elseif ( $id && preg_match( '/^\s{2,}(\S.*)$/u', $line, $m ) ) {
			$task = site_checklist_tasks()[ $id ];
			site_checklist_add( $task['title'], $stage, $section, $m[1] );
		}
	}
	return $count;
}

/**
 * The checklist as Markdown.
 */
function site_checklist_export(): string {
	$out = "# Чек-лист работ\n";
	foreach ( SITE_CHECKLIST_STAGES as $stage => $label ) {
		$out .= "\n## $label\n";
		foreach ( site_checklist_sections( $stage ) as $section => $tasks ) {
			$out .= $section ? "\n### $section\n\n" : "\n";
			foreach ( $tasks as $task ) {
				$out .= '- [' . SITE_CHECKLIST_MARKS[ $task['status'] ] . "] {$task['title']}\n";
				$out .= $task['note'] ? "  {$task['note']}\n" : '';
			}
		}
	}
	return $out;
}
