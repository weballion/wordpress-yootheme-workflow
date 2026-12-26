<?php
/**
 * Admin page "Чек-лист": tasks by stage with buttons, a form for a new task.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	$open  = site_checklist_open( 'before' ) ?: site_checklist_open( 'after' );
	$badge = $open ? sprintf( ' <span class="awaiting-mod">%d</span>', $open ) : '';
	add_menu_page( 'Чек-лист работ', 'Чек-лист' . $badge, 'manage_options', 'site-checklist', 'site_checklist_page', 'dashicons-yes-alt', 3 );
} );

add_action( 'admin_post_site_checklist', 'site_checklist_handle' );

/**
 * Handle the buttons and the form.
 */
function site_checklist_handle(): void {
	current_user_can( 'manage_options' ) || wp_die( 'Недостаточно прав.', 403 );
	check_admin_referer( 'site_checklist' );

	$post  = array_map( 'sanitize_text_field', wp_unslash( $_POST ) );
	$stage = $post['stage'] ?? '';
	if ( isset( $post['id'], $post['status'] ) ) {
		site_checklist_set_status( $post['id'], $post['status'] );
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
		$sections = site_checklist_sections( $stage );
		$tasks    = array_merge( ...array_values( array_map( 'array_values', $sections ) ) );
		$closed   = count( $tasks ) - site_checklist_open( $stage );
		printf( '<h2>%s: %d из %d</h2>', esc_html( $label ), $closed, count( $tasks ) );
		if ( ! $tasks ) {
			echo '<p>Задач нет.</p>';
			continue;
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
	site_checklist_new_form();
	echo '</div>';
}

/**
 * One task with its buttons.
 */
function site_checklist_row( string $id, array $task ): void {
	$open = 'open' === $task['status'];
	printf( '<tr><td>%s', $open ? esc_html( $task['title'] ) : '<s>' . esc_html( $task['title'] ) . '</s>' );
	if ( $task['note'] ) {
		printf( '<p class="description">%s</p>', esc_html( $task['note'] ) );
	}
	$state = array_filter( [ SITE_CHECKLIST_STATUSES[ $task['status'] ], $task['date'], $task['user'] ] );
	printf( '</td><td style="width:260px">%s</td><td style="width:220px">', esc_html( implode( ', ', $state ) ) );
	site_checklist_form();
	printf( '<input type="hidden" name="id" value="%s">', esc_attr( $id ) );
	$buttons = $open ? [ 'done' => 'Сделано', 'skipped' => 'Не нужно' ] : [ 'open' => 'Вернуть' ];
	foreach ( $buttons as $status => $text ) {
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
