<?php
/**
 * Admin page "Чек-лист": tasks by stage, recommendations, journal, forms.
 */

defined( 'ABSPATH' ) || exit;

const SITE_CHECKLIST_BUTTONS = [
	'open'    => [ 'done' => 'Сделано', 'waiting' => 'Ждём', 'skipped' => 'Не нужно' ],
	'waiting' => [ 'done' => 'Сделано', 'open' => 'Вернуть' ],
	'done'    => [ 'open' => 'Вернуть' ],
	'skipped' => [ 'open' => 'Вернуть' ],
	'advice'  => [ 'open' => 'В задачи', 'skipped' => 'Не нужно' ],
];

add_action( 'admin_menu', function () {
	$open  = site_checklist_open( 'before' ) ?: site_checklist_open( 'after' );
	$badge = $open ? sprintf( ' <span class="awaiting-mod">%d</span>', $open ) : '';
	add_menu_page( 'Чек-лист работ', 'Чек-лист' . $badge, 'manage_options', 'site-checklist', 'site_checklist_page', 'dashicons-yes-alt', 3 );
} );

add_action( 'admin_post_site_checklist', 'site_checklist_handle' );

/**
 * Handle the buttons and the forms.
 */
function site_checklist_handle(): void {
	current_user_can( 'manage_options' ) || wp_die( 'Недостаточно прав.', 403 );
	check_admin_referer( 'site_checklist' );

	$post  = array_map( 'sanitize_text_field', wp_unslash( $_POST ) );
	$stage = $post['stage'] ?? '';
	if ( isset( $post['id'], $post['status'] ) ) {
		site_checklist_set_status( $post['id'], $post['status'], $post['result'] ?? '' );
	} elseif ( ! empty( $post['journal'] ) ) {
		site_checklist_log( $post['journal'] );
	} elseif ( ! empty( $post['title'] ) && isset( SITE_CHECKLIST_STAGES[ $stage ] ) ) {
		site_checklist_add( $post['title'], $stage, $post['section'] ?? '' );
	}
	wp_safe_redirect( admin_url( 'admin.php?page=site-checklist' ) );
	exit;
}

/**
 * Opening of a form handled by site_checklist_handle().
 */
function site_checklist_form(): void {
	printf( '<form method="post" action="%s"><input type="hidden" name="action" value="site_checklist">', esc_url( admin_url( 'admin-post.php' ) ) );
	wp_nonce_field( 'site_checklist', '_wpnonce', false );
}

/**
 * The page.
 */
function site_checklist_page(): void {
	echo '<div class="wrap"><h1>Чек-лист работ</h1>';
	foreach ( SITE_CHECKLIST_STAGES as $stage => $label ) {
		$sections = site_checklist_sections( $stage, false );
		$total    = array_sum( array_map( 'count', $sections ) );
		site_checklist_table( sprintf( '%s: %d из %d', $label, $total - site_checklist_open( $stage ), $total ), $sections );
	}
	site_checklist_table( 'Рекомендации', site_checklist_sections( '', true ) );
	site_checklist_new_form();
	site_checklist_journal_block();
	echo '</div>';
}

/**
 * Title and table of tasks grouped by section.
 */
function site_checklist_table( string $title, array $sections ): void {
	printf( '<h2>%s</h2>', esc_html( $title ) );
	if ( ! $sections ) {
		echo '<p>Пусто.</p>';
		return;
	}
	echo '<table class="widefat striped"><tbody>';
	foreach ( $sections as $section => $items ) {
		if ( $section ) {
			printf( '<tr><th colspan="3"><strong>%s</strong></th></tr>', esc_html( $section ) );
		}
		foreach ( $items as $id => $task ) {
			site_checklist_row( $id, $task );
		}
	}
	echo '</tbody></table>';
}

/**
 * One task with its buttons.
 */
function site_checklist_row( string $id, array $task ): void {
	$closed = in_array( $task['status'], [ 'done', 'skipped' ], true );
	printf( '<tr><td>%s', $closed ? '<s>' . esc_html( $task['title'] ) . '</s>' : esc_html( $task['title'] ) );
	echo $task['note'] ? '<p class="description">' . esc_html( $task['note'] ) . '</p>' : '';
	echo $task['result'] ? '<p><strong>Итог:</strong> ' . esc_html( $task['result'] ) . '</p>' : '';
	$state = array_filter( [ SITE_CHECKLIST_STATUSES[ $task['status'] ], $task['date'], $task['user'] ] );
	printf( '</td><td style="width:180px">%s</td><td style="width:420px">', esc_html( implode( ', ', $state ) ) );
	site_checklist_form();
	printf( '<input type="hidden" name="id" value="%s">', esc_attr( $id ) );
	if ( ! $closed ) {
		echo '<input name="result" placeholder="Итог или причина" aria-label="Итог или причина" style="width:170px"> ';
	}
	foreach ( SITE_CHECKLIST_BUTTONS[ $task['status'] ] as $status => $text ) {
		printf( '<button class="button button-small" name="status" value="%s">%s</button> ', esc_attr( $status ), esc_html( $text ) );
	}
	echo '</form></td></tr>';
}

/**
 * Form for a new task.
 */
function site_checklist_new_form(): void {
	echo '<h2>Новая задача</h2>';
	site_checklist_form();
	echo '<input class="regular-text" name="title" placeholder="Что сделать" aria-label="Что сделать" required> ';
	echo '<input name="section" placeholder="Раздел" aria-label="Раздел"> <select name="stage" aria-label="Этап">';
	foreach ( SITE_CHECKLIST_STAGES as $stage => $label ) {
		printf( '<option value="%s">%s</option>', esc_attr( $stage ), esc_html( $label ) );
	}
	echo '</select> <button class="button button-primary">Добавить</button></form>';
}

/**
 * Journal: a form and the entries, newest first.
 */
function site_checklist_journal_block(): void {
	$journal = array_reverse( site_checklist_journal() );
	echo '<h2>Журнал</h2>';
	site_checklist_form();
	echo '<input class="large-text" name="journal" placeholder="Что решили и почему" aria-label="Что решили и почему" required style="max-width:700px"> <button class="button">Записать</button></form>';
	printf( '<details><summary>Записей: %d</summary><ul>', count( $journal ) );
	foreach ( $journal as $entry ) {
		printf( '<li><strong>%s</strong> %s%s</li>', esc_html( $entry['date'] ), esc_html( $entry['text'] ), $entry['user'] ? ' <em>' . esc_html( $entry['user'] ) . '</em>' : '' );
	}
	echo '</ul></details>';
}
