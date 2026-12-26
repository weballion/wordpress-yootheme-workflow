<?php
/**
 * Admin page "Чек-лист": tasks by stage and recommendations, with buttons to change the status. New tasks come from WP-CLI.
 */

defined( 'ABSPATH' ) || exit;

const SITE_CHECKLIST_BUTTONS = [
	'open'    => [ 'done' => 'Сделано', 'waiting' => 'Ждём', 'skipped' => 'Не нужно' ],
	'waiting' => [ 'done' => 'Сделано', 'open' => 'Вернуть' ],
	'done'    => [ 'open' => 'Вернуть' ],
	'skipped' => [ 'open' => 'Вернуть' ],
	'advice'  => [ 'open' => 'В задачи', 'skipped' => 'Не нужно' ],
];

/**
 * Number of tasks to do now, as a menu badge. The menu item itself is added by the page of the project.
 */
function site_checklist_badge(): string {
	$open = site_checklist_open( 'before' ) ?: site_checklist_open( 'after' );
	return $open ? sprintf( ' <span class="awaiting-mod">%d</span>', $open ) : '';
}

add_action( 'admin_post_site_checklist', 'site_checklist_handle' );

/**
 * Handle the buttons.
 */
function site_checklist_handle(): void {
	current_user_can( 'manage_options' ) || wp_die( 'Недостаточно прав.', 403 );
	check_admin_referer( 'site_checklist' );

	$post = array_map( 'sanitize_text_field', wp_unslash( $_POST ) );
	site_checklist_set_status( $post['id'] ?? '', $post['status'] ?? '', $post['result'] ?? '' );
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
