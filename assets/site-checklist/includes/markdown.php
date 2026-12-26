<?php
/**
 * Import and export as Markdown.
 *
 * "## До запуска" and "## После запуска" are stages, "### …" sections. Marks: "[ ]" to do, "[~]" waiting,
 * "[x]" done, "[-]" not needed, "[?]" recommendation. An indented line is the note of the task above,
 * "  Итог: …" its result. "## Журнал" holds entries "- 2026-01-31: text".
 */

defined( 'ABSPATH' ) || exit;

const SITE_CHECKLIST_MARKS = [ 'open' => ' ', 'waiting' => '~', 'done' => 'x', 'skipped' => '-', 'advice' => '?' ];

/**
 * Import tasks and journal; tasks the site already has keep their status, note and result.
 */
function site_checklist_import( string $markdown ): int {
	$stage   = '';
	$section = '';
	$id      = '';
	$count   = 0;
	$journal = false;
	foreach ( preg_split( '/\R/u', $markdown ) as $line ) {
		if ( preg_match( '/^## (.+)$/u', $line, $m ) ) {
			$stage   = (string) array_search( trim( $m[1] ), SITE_CHECKLIST_STAGES, true );
			$journal = 'Журнал' === trim( $m[1] );
			$section = '';
			$id      = '';
		} elseif ( preg_match( '/^### (.+)$/u', $line, $m ) ) {
			$section = trim( $m[1] );
			$id      = '';
		} elseif ( $journal && preg_match( '/^- (\d{4}-\d\d-\d\d): (.+)$/u', $line, $m ) ) {
			site_checklist_log( $m[2], $m[1] );
			++$count;
		} elseif ( $stage && preg_match( '/^- \[([ xX~?-])\] (.+)$/u', $line, $m ) ) {
			$status = array_search( strtolower( $m[1] ), SITE_CHECKLIST_MARKS, true );
			$id     = site_checklist_add( $m[2], $stage, $section, '', $status );
			++$count;
		} elseif ( $id && preg_match( '/^\s{2,}(Итог: )?(\S.*)$/u', $line, $m ) ) {
			site_checklist_fill( $id, $m[1] ? 'result' : 'note', $m[2] );
		}
	}
	return $count;
}

/**
 * Fill an empty note or result of a task.
 */
function site_checklist_fill( string $id, string $field, string $text ): void {
	$tasks                  = site_checklist_tasks();
	$tasks[ $id ][ $field ] = $tasks[ $id ][ $field ] ?: sanitize_text_field( $text );
	site_checklist_save( $tasks );
}

/**
 * Tasks and journal as Markdown.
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
				$out .= $task['result'] ? "  Итог: {$task['result']}\n" : '';
			}
		}
	}
	$out .= "\n## Журнал\n\n";
	foreach ( site_checklist_journal() as $entry ) {
		$out .= "- {$entry['date']}: {$entry['text']}\n";
	}
	return $out;
}
