<?php
/**
 * Card "Неиспользуемые фото" on the project page: the button and the list it opens. Nothing is deleted here.
 */

defined( 'ABSPATH' ) || exit;

/**
 * The card. The search runs only after a click on the button.
 */
function site_project_unused_images_card(): void {
	echo '<div class="site-dash__card" id="unused-images"><h2>Неиспользуемые фото</h2>';
	echo '<p class="site-dash__muted">Ищет фото, которых нет в обложках, галереях, полях, текстах, описаниях рубрик, комментариях, настройках и макетах YOOtheme. Ничего не удаляет.</p>';
	site_project_unused_images_help();
	isset( $_GET['unused-images'] ) && site_project_unused_images_list( site_project_unused_images() );
	printf( '<a class="button" href="%s">Найти неиспользуемые фото</a></div>', esc_url( admin_url( 'admin.php?page=site-project-core&unused-images=1#unused-images' ) ) );
}

/**
 * How the search works and where it can be wrong.
 */
function site_project_unused_images_help(): void {
	$help = [
		'Как работает' => [
			'По нажатию показывает фото, которых не нашла на сайте: миниатюра, имя, размер и дата, самые тяжёлые сверху.',
			'Клик по фото открывает его в медиатеке. Кнопки удаления в списке нет.',
			'Если есть сомнение, фото считается нужным и в список не попадает.',
		],
		'Минусы'       => [
			'Список может ошибаться: фото, вписанное прямо в код плагина, выведенное целой папкой или отправленное кому-то ссылкой, попадёт в него зря.',
			'Удалять нужно вручную: сначала посмотреть фото и сделать бэкап.',
			'Появятся новые места для фото — поиск придётся дополнить.',
		],
	];
	echo '<div class="site-dash__help">';
	foreach ( $help as $title => $lines ) {
		printf( '<div><b>%s</b><ul><li>%s</li></ul></div>', esc_html( $title ), implode( '</li><li>', array_map( 'esc_html', $lines ) ) );
	}
	echo '</div>';
}

/**
 * Found images with links to the media library.
 */
function site_project_unused_images_list( array $ids ): void {
	if ( ! $ids ) {
		echo '<p><b>Все фото используются.</b></p>';
		return;
	}
	$sizes = array_combine( $ids, array_map( fn( $id ) => site_project_image_bytes( $id ), $ids ) );
	arsort( $sizes );
	printf( '<p><b>Найдено: %d, %s.</b> Перед удалением откройте фото и проверьте, что оно не нужно: удалённое не вернуть без бэкапа.</p>', count( $ids ), esc_html( size_format( array_sum( $sizes ) ) ?: '0 B' ) );
	echo '<ul class="site-dash__images">';
	foreach ( $sizes as $id => $bytes ) {
		printf(
			'<li><a href="%s">%s<span>%s</span></a><small>%s, %s</small></li>',
			esc_url( get_edit_post_link( $id, 'raw' ) ),
			wp_get_attachment_image( $id, 'thumbnail', false, [ 'alt' => '' ] ),
			esc_html( wp_basename( get_post_meta( $id, '_wp_attached_file', true ) ) ),
			esc_html( size_format( $bytes ) ?: 'файла нет' ),
			esc_html( get_the_date( '', $id ) )
		);
	}
	echo '</ul>';
}

/**
 * Size of the file on disk, 0 when it is missing.
 */
function site_project_image_bytes( int $id ): int {
	$file = (string) get_attached_file( $id );
	return is_file( $file ) ? filesize( $file ) : 0;
}
