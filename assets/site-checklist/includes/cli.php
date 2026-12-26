<?php
/**
 * WP-CLI: wp site-checklist list|add|status|import|export.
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
	 * : open, done или skipped.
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
		WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, [ 'id', 'stage', 'section', 'title', 'status', 'date', 'note' ] );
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
	 * : Пояснение.
	 */
	public function add( $args, $assoc ) {
		isset( SITE_CHECKLIST_STAGES[ $assoc['stage'] ] ) || WP_CLI::error( 'stage: before или after' );
		WP_CLI::success( site_checklist_add( $args[0], $assoc['stage'], $assoc['section'] ?? '', $assoc['note'] ?? '' ) );
	}

	/**
	 * Сменить статус задачи.
	 *
	 * <id>
	 * : ID из списка.
	 *
	 * <status>
	 * : open, done или skipped.
	 *
	 * [--note=<note>]
	 * : Чем подтверждено или почему не нужно.
	 */
	public function status( $args, $assoc ) {
		site_checklist_set_status( $args[0], $args[1], $assoc['note'] ?? '' ) || WP_CLI::error( 'нет такой задачи или статуса' );
		WP_CLI::success( "{$args[0]}: {$args[1]}" );
	}

	/**
	 * Загрузить задачи из Markdown.
	 *
	 * <file>
	 * : Путь к файлу или - для stdin.
	 */
	public function import( $args ) {
		$text  = file_get_contents( '-' === $args[0] ? 'php://stdin' : $args[0] );
		$count = site_checklist_import( (string) $text );
		$count || WP_CLI::error( 'задач не найдено: нужны разделы «## До запуска» и «## После запуска»' );
		WP_CLI::success( "задач в файле: $count, всего: " . count( site_checklist_tasks() ) );
	}

	/**
	 * Вывести чек-лист в Markdown.
	 */
	public function export() {
		WP_CLI::log( site_checklist_export() );
	}
}

WP_CLI::add_command( 'site-checklist', 'Site_Checklist_Command' );
