<?php
/**
 * Create the typical contact form (Contact Form 7) from form.html. An existing form with this title is left as is.
 * No published privacy policy: the consent links to /privacy-policy/, the address the page will get later.
 *
 * Usage (from the WordPress root): wp eval-file <skill>/assets/contact-form/create.php ["Form title"] [/privacy-url/]
 */

$title   = $args[0] ?? 'Связаться с нами';
$policy  = get_privacy_policy_url();
$privacy = $args[1] ?? ( $policy ? wp_make_link_relative( $policy ) : '/privacy-policy/' );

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
$policy || isset( $args[1] ) || WP_CLI::warning( "страницы политики нет, ссылка-заглушка ведёт на $privacy" );
WP_CLI::success( "форма $id, вставка: [contact-form-7 title=\"$title\"]" );
