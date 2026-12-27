<?php
/**
 * Import and export as Markdown.
 *
 * "## До запуска" and "## После запуска" are stages, "### …" sections. Marks: "[ ]" to do, "[~]" waiting,
 * "[x]" done, "[-]" not needed, "[?]" recommendation. An indented line is the note of the task above,
 * "  Итог: …" its result, "  Из рекомендаций" a recommendation that has another mark by now.
 */

defined( 'ABSPATH' ) || exit;

const SITE_CHECKLIST_MARKS = [ 'open' => ' ', 'waiting' => '~', 'done' => 'x', 'skipped' => '-', 'advice' => '?' ];

const SITE_CHECKLIST_ADVICE = 'Из рекомендаций';

const SITE_CHECKLIST_COPY = 'Копия чек-листа из админки, обновляется сама. Здесь не править: изменения сотрутся.';

/**
 * Write the tasks to .claude/checklist.md of a local site. A file that is not our copy is left alone unless forced:
 * it may be a list not imported yet.
 */
function site_checklist_copy( bool $force = false ): void {
	$file = ABSPATH . '.claude/checklist.md';
	if ( 'production' === wp_get_environment_type() || ! is_dir( dirname( $file ) ) ) {
		return;
	}
	if ( $force || ! file_exists( $file ) || str_contains( file_get_contents( $file ), SITE_CHECKLIST_COPY ) ) {
		file_put_contents( $file, site_checklist_export() );
	}
}

/**
 * Import tasks; tasks the site already has keep their status, note and result.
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
		} elseif ( $stage && preg_match( '/^- \[([ xX~?-])\] (.+)$/u', $line, $m ) ) {
			$status = array_search( strtolower( $m[1] ), SITE_CHECKLIST_MARKS, true );
			$known  = isset( site_checklist_tasks()[ site_checklist_id( $stage, site_checklist_text( $m[2] ) ) ] );
			$id     = site_checklist_add( $m[2], $stage, $section, '', $status );
			++$count;
		} elseif ( $id && SITE_CHECKLIST_ADVICE === trim( $line ) ) {
			$known || site_checklist_mark_advice( $id );
		} elseif ( $id && preg_match( '/^\s{2,}(Итог: )?(\S.*)$/u', $line, $m ) ) {
			site_checklist_fill( $id, $m[1] ? 'result' : 'note', $m[2] );
		}
	}
	return $count;
}

/**
 * Keep an imported task among the recommendations.
 */
function site_checklist_mark_advice( string $id ): void {
	$tasks                  = site_checklist_tasks();
	$tasks[ $id ]['advice'] = true;
	site_checklist_save( $tasks );
}

/**
 * Fill an empty note or result of a task.
 */
function site_checklist_fill( string $id, string $field, string $text ): void {
	$tasks                  = site_checklist_tasks();
	$tasks[ $id ][ $field ] = $tasks[ $id ][ $field ] ?: site_checklist_text( $text );
	site_checklist_save( $tasks );
}

/**
 * Tasks as Markdown.
 */
function site_checklist_export(): string {
	$out = "# Чек-лист работ\n\n" . SITE_CHECKLIST_COPY . "\n";
	foreach ( SITE_CHECKLIST_STAGES as $stage => $label ) {
		$out .= "\n## $label\n";
		foreach ( site_checklist_sections( $stage ) as $section => $tasks ) {
			$out .= $section ? "\n### $section\n\n" : "\n";
			foreach ( $tasks as $task ) {
				$out .= '- [' . SITE_CHECKLIST_MARKS[ $task['status'] ] . "] {$task['title']}\n";
				$out .= 'advice' !== $task['status'] && site_checklist_is_advice( $task ) ? '  ' . SITE_CHECKLIST_ADVICE . "\n" : '';
				$out .= $task['note'] ? "  {$task['note']}\n" : '';
				$out .= $task['result'] ? "  Итог: {$task['result']}\n" : '';
			}
		}
	}
	return $out;
}
