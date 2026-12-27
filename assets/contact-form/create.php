<?php
/**
 * Create the typical contact form (Contact Form 7) from form.html. An existing form with this title is left as is.
 * Privacy policy not published: the consent links to the address its draft will get; no draft — to /privacy-policy/.
 *
 * Usage (from the WordPress root): wp eval-file <skill>/assets/contact-form/create.php ["Form title"] [/privacy-url/]
 */

$title   = $args[0] ?? 'Связаться с нами';
$policy  = get_privacy_policy_url();
$draft   = get_post( (int) get_option( 'wp_page_for_privacy_policy' ) ?: -1 );
if ( ! $policy && $draft && 'trash' !== $draft->post_status ) {
	$draft->post_status = 'publish'; // Only in memory: the address the page gets when published.
	$draft->post_name   = $draft->post_name ?: sanitize_title( $draft->post_title );
}
$address = $policy ?: ( $draft && 'publish' === $draft->post_status ? get_permalink( $draft ) : '' );
$privacy = $args[1] ?? ( $address ? wp_make_link_relative( $address ) : '/privacy-policy/' );

class_exists( 'WPCF7_ContactForm' ) || WP_CLI::error( 'Contact Form 7 не активен' );
get_posts( [ 'post_type' => 'wpcf7_contact_form', 'title' => $title, 'post_status' => 'any' ] ) && WP_CLI::error( "форма «{$title}» уже есть" );

$form = WPCF7_ContactForm::get_template( [ 'title' => $title, 'locale' => get_locale() ] );
$form->set_properties( [
	'form'                => str_replace( '{privacy_url}', esc_url( $privacy ), file_get_contents( __DIR__ . '/form.html' ) ),
	'mail'                => [
		'subject'            => 'Заявка с сайта: [your-name]',
		'body'               => "От: [your-name]\nEmail: [your-email]\nТелефон: [your-phone]\nСтраница: [_url]\n\n[your-message]",
		'recipient'          => '[_site_admin_email]',
		'additional_headers' => 'Reply-To: [your-email]',
	] + $form->prop( 'mail' ),
	'messages'            => [
		'mail_sent_ok'     => 'Спасибо! Мы свяжемся с вами.',
		'mail_sent_ng'     => 'Не удалось отправить сообщение. Попробуйте ещё раз позже.',
		'validation_error' => 'Проверьте заполнение полей и попробуйте ещё раз.',
		'accept_terms'     => 'Подтвердите согласие на обработку персональных данных.',
		'invalid_required' => 'Заполните это поле.',
		'invalid_email'    => 'Введите адрес электронной почты.',
		'invalid_tel'      => 'Введите номер телефона.',
	] + $form->prop( 'messages' ),
	'additional_settings' => "flamingo_subject: \"Заявка с сайта: [your-name]\"\nacceptance_as_validation: on",
] );
$id = $form->save();
$policy || isset( $args[1] ) || WP_CLI::warning( "политика не опубликована, пока ссылка на $privacy открывает 404" );
WP_CLI::success( "форма $id, вставка: [contact-form-7 title=\"$title\"]" );
