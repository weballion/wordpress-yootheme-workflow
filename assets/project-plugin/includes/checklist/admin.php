<?php
/**
 * Checklist on the project page. Only shows: tasks and statuses are changed by Claude with WP-CLI.
 */

defined( 'ABSPATH' ) || exit;

const SITE_CHECKLIST_ICONS = [ 'open' => 'marker', 'waiting' => 'clock', 'done' => 'yes-alt', 'skipped' => 'minus', 'advice' => 'lightbulb' ];

/**
 * Section with requests to the hosting administrator, and the end of such a request.
 */
const SITE_CHECKLIST_HOSTING = 'Хостинг';
const SITE_CHECKLIST_LETTER  = ' Доступа к хостингу у нас нет. Проверь снаружи и из WordPress, что уже есть, для скорости замерь «до» и напиши письмо: что сейчас, что нужно, зачем. Отправлю я сам. После отправки отметь «Ждём ответа», а когда ответят — проверь результат и закрой.';

/**
 * Number of tasks to do now, as a menu badge. The menu item itself is added by the page of the project.
 */
function site_checklist_badge(): string {
	$open = site_checklist_open();
	return $open ? sprintf( ' <span class="awaiting-mod">%d</span>', $open ) : '';
}

/**
 * Numbers for the top of the page: [ label => number ].
 */
function site_checklist_numbers(): array {
	$count = array_count_values( array_column( site_checklist_tasks(), 'status' ) );
	$open  = site_checklist_open();
	return ( $open ? [ 'Задачи' => $open ] : [] ) + [
		'Рекомендации' => ( $count['advice'] ?? 0 ) + count( site_checklist_plugins_off() ),
		'Выполнено'    => $count['done'] ?? 0,
	];
}

/**
 * Whether a task needs nothing more.
 */
function site_checklist_is_closed( array $task ): bool {
	return in_array( $task['status'], [ 'done', 'skipped' ], true );
}

/**
 * One card with everything: sections with tasks to do, then recommendations, then what is all done.
 */
function site_checklist_card(): void {
	site_checklist_script();
	echo '<div class="site-dash__card" id="checklist"><h2>Рекомендации</h2>';
	echo '<p class="site-dash__muted">Под каждым пунктом — готовый запрос: скопируйте его и вставьте в Claude Code. Claude объяснит пользу для этого сайта, сделает после согласия и сам обновит список. Для хостинга — подготовит письмо администратору.</p>';
	$groups = [ 'open' => [], 'advice' => [], 'done' => [] ];
	foreach ( site_checklist_sections() as $name => $tasks ) {
		$groups[ site_checklist_group( $tasks ) ][ $name ] = $tasks;
	}
	array_map( 'site_checklist_section', array_keys( $groups['open'] ), $groups['open'] );
	site_checklist_plugins_section();
	$rest = $groups['advice'] + $groups['done'];
	array_map( 'site_checklist_section', array_keys( $rest ), $rest );
	echo '</div>';
}

/**
 * What a section has first of all: tasks to do, recommendations or only closed ones.
 */
function site_checklist_group( array $tasks ): string {
	$left = array_filter( $tasks, fn( $task ) => ! site_checklist_is_closed( $task ) );
	return ! $left ? 'done' : ( array_filter( $left, fn( $task ) => ! site_checklist_is_advice( $task ) ) ? 'open' : 'advice' );
}

/**
 * One section, collapsed: tasks to do, recommendations, closed ones.
 */
function site_checklist_section( string $name, array $tasks ): void {
	$closed = array_filter( $tasks, 'site_checklist_is_closed' );
	$left   = array_diff_key( $tasks, $closed );
	$advice = array_filter( $left, 'site_checklist_is_advice' );
	$open   = array_diff_key( $left, $advice );
	$counts = [
		$open ? 'осталось ' . count( $open ) : '',
		$advice ? ( $open ? 'советов ' : '' ) . count( $advice ) : '',
		$closed && $left ? 'выполнено ' . count( $closed ) : '',
	];
	printf(
		'<details class="site-dash__section%s"><summary><b>%s</b> <span>— %s</span></summary>',
		$left ? '' : ' is-done',
		esc_html( $name ?: 'Общее' ),
		$left ? implode( ', ', array_filter( $counts ) ) : 'всё выполнено'
	);
	if ( SITE_CHECKLIST_HOSTING === $name && $left ) {
		site_checklist_prompt_field( 'Подготовь одно письмо администратору хостинга по всем открытым пунктам раздела «Хостинг» из чек-листа сайта.' . SITE_CHECKLIST_LETTER, 'Все пункты одним письмом:' );
	}
	$tasks = $open + $advice + $closed;
	echo '<ul class="site-dash__tasks">';
	array_map( 'site_checklist_row', array_keys( $tasks ), $tasks );
	echo '</ul></details>';
}

/**
 * Text for output: escaped, `words in backticks` as code, the labels of a note in bold.
 */
function site_checklist_html( string $text ): string {
	return preg_replace( [ '/`([^`]+)`/', '/^(Решение|Размеры|Проверка):/u' ], [ '<code>$1</code>', '<b>$1:</b>' ], esc_html( $text ) );
}

/**
 * One task: what, why, how it ended, and the request for Claude.
 */
function site_checklist_row( string $id, array $task ): void {
	$status = SITE_CHECKLIST_STATUSES[ $task['status'] ];
	$notes  = site_checklist_is_closed( $task )
		? [ implode( ', ', array_filter( [ $status, $task['date'] ] ) ) . ( $task['result'] ? ': ' . $task['result'] : '' ) ]
		: [ ...preg_split( '/\s+(?=(?:Решение|Размеры|Проверка): )/u', $task['note'] ), 'waiting' === $task['status'] ? implode( ': ', array_filter( [ $status, $task['result'] ] ) ) : '' ];
	printf(
		'<li class="is-%s"><span class="dashicons dashicons-%s" title="%s"></span><div>%s',
		esc_attr( $task['status'] ),
		esc_attr( SITE_CHECKLIST_ICONS[ $task['status'] ] ),
		esc_attr( $status ),
		site_checklist_html( $task['title'] )
	);
	foreach ( array_filter( $notes ) as $note ) {
		printf( '<p>%s</p>', site_checklist_html( $note ) );
	}
	site_checklist_prompt_field( site_checklist_prompt( $id, $task ) );
	echo '</div></li>';
}

/**
 * Field with a ready request and the copy button.
 */
function site_checklist_prompt_field( string $prompt, string $label = '' ): void {
	echo $label ? '<p class="site-dash__label">' . esc_html( $label ) . '</p>' : '';
	printf(
		'<div class="site-dash__prompt"><input type="text" readonly value="%1$s" title="%1$s" aria-label="Запрос для Claude" onfocus="this.select()"><button type="button" class="site-dash__copy" data-clipboard-text="%1$s" aria-label="Скопировать запрос" title="Скопировать запрос"><span class="dashicons dashicons-admin-page"></span></button></div>',
		esc_attr( $prompt )
	);
}

/**
 * Ready request for Claude Code, made from the task, so every task has one. The ID lets Claude find it in the list.
 */
function site_checklist_prompt( string $id, array $task ): string {
	$name = "«{$task['title']}» ($id)";
	$why  = $task['note'] ? ' Зачем: ' . rtrim( $task['note'], '.' ) . '.' : '';
	if ( SITE_CHECKLIST_HOSTING === $task['section'] && in_array( $task['status'], [ 'open', 'advice' ], true ) ) {
		return "Подготовь запрос администратору хостинга по пункту чек-листа сайта: $name.$why" . SITE_CHECKLIST_LETTER;
	}
	return match ( $task['status'] ) {
		'open'    => "Выполни задачу из чек-листа сайта: $name.$why Сначала проверь, как сейчас, и коротко покажи, что сделаешь. Нужны мой выбор или доступ — спроси. После моего согласия выполни, проверь результат и закрой задачу с итогом.",
		'waiting' => "Задача из чек-листа сайта ждёт ответа: $name." . ( $task['result'] ? " Чего ждём: {$task['result']}." : '' ) . ' Проверь, можно ли продолжить. Ответа нет — подготовь короткое напоминание.',
		'advice'  => "Расскажи о рекомендации из чек-листа сайта: $name.$why Что это даст именно этому сайту, чего стоит и есть ли минусы? Соглашусь — выполни и обнови чек-лист.",
		'done'    => "Проверь, что сделанное по чек-листу сайта всё ещё работает: $name. Ничего не меняй, покажи результат. Если сломалось — верни задачу в работу.",
		default   => "Пересмотри отклонённую задачу из чек-листа сайта: $name. Нужна ли она сейчас? Если да, верни её в список и предложи, как сделать.",
	};
}

/**
 * Copying by clipboard.js from WordPress: the browser's own clipboard does not work on a local site without HTTPS.
 */
function site_checklist_script(): void {
	wp_enqueue_script( 'clipboard' );
	wp_enqueue_script( 'wp-a11y' );
	wp_add_inline_script( 'clipboard', <<<'JS'
		new ClipboardJS( '.site-dash__copy' ).on( 'success', ( { trigger } ) => {
			const icon = trigger.firstElementChild;
			icon.className = 'dashicons dashicons-yes';
			trigger.title = 'Скопировано';
			wp.a11y.speak( 'Запрос скопирован' );
			setTimeout( () => {
				icon.className = 'dashicons dashicons-admin-page';
				trigger.title = 'Скопировать запрос';
			}, 1500 );
		} );
		JS
	);
}
