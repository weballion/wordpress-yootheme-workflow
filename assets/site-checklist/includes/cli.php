<?php
/**
 * WP-CLI: wp site-checklist list|add|status|journal|import|export.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Чек-лист работ по сайту.
 */
class Site_Checklist_Command {

	/**
	 * Список задач.
	 *
	 * [--stage=<stage>]
	 * : before или after.
	 *
	 * [--status=<status>]
	 * : open, waiting, done, skipped или advice.
	 *
	 * [--format=<format>]
	 * : table, json, csv. По умолчанию table.
	 */
	public function list( $args, $assoc ) {
		$rows = [];
		foreach ( site_checklist_tasks() as $id => $task ) {
			if ( ( $assoc['stage'] ?? $task['stage'] ) === $task['stage'] && ( $assoc['status'] ?? $task['status'] ) === $task['status'] ) {
				$rows[] = [ 'id' => $id ] + $task;
			}
		}
		WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, [ 'id', 'stage', 'section', 'title', 'status', 'date', 'note', 'result' ] );
	}

	/**
	 * Добавить задачу.
	 *
	 * <title>
	 * : Что сделать.
	 *
	 * --stage=<stage>
	 * : before или after.
	 *
	 * [--section=<section>]
	 * : Раздел.
	 *
	 * [--note=<note>]
	 * : Зачем, что это даёт.
	 *
	 * [--advice]
	 * : Добавить как рекомендацию.
	 */
	public function add( $args, $assoc ) {
		isset( SITE_CHECKLIST_STAGES[ $assoc['stage'] ] ) || WP_CLI::error( 'stage: before или after' );
		WP_CLI::success( site_checklist_add( $args[0], $assoc['stage'], $assoc['section'] ?? '', $assoc['note'] ?? '', isset( $assoc['advice'] ) ? 'advice' : 'open' ) );
	}

	/**
	 * Сменить статус задачи.
	 *
	 * <id>
	 * : ID из списка.
	 *
	 * <status>
	 * : open, waiting, done, skipped или advice.
	 *
	 * [--result=<result>]
	 * : Что сделано, чем подтверждено, что улучшилось; для skipped — почему не нужно.
	 */
	public function status( $args, $assoc ) {
		site_checklist_set_status( $args[0], $args[1], $assoc['result'] ?? '' ) || WP_CLI::error( 'нет такой задачи или статуса' );
		WP_CLI::success( "{$args[0]}: {$args[1]}" );
	}

	/**
	 * Показать журнал или добавить запись.
	 *
	 * [<text>]
	 * : Что решили и почему. Без текста — показать журнал.
	 */
	public function journal( $args ) {
		if ( $args ) {
			site_checklist_log( $args[0] );
			WP_CLI::success( 'записано' );
			return;
		}
		WP_CLI\Utils\format_items( 'table', site_checklist_journal(), [ 'date', 'text', 'user' ] );
	}

	/**
	 * Загрузить задачи и журнал из Markdown.
	 *
	 * <file>
	 * : Путь к файлу или - для stdin.
	 */
	public function import( $args ) {
		$text  = file_get_contents( '-' === $args[0] ? 'php://stdin' : $args[0] );
		$count = site_checklist_import( (string) $text );
		$count || WP_CLI::error( 'записей не найдено: нужны разделы «## До запуска», «## После запуска» или «## Журнал»' );
		WP_CLI::success( "записей в файле: $count, задач на сайте: " . count( site_checklist_tasks() ) );
	}

	/**
	 * Вывести задачи и журнал в Markdown.
	 */
	public function export() {
		WP_CLI::log( site_checklist_export() );
	}
}

WP_CLI::add_command( 'site-checklist', 'Site_Checklist_Command' );
