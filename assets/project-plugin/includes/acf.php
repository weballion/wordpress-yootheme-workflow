<?php
/**
 * ACF: field groups are stored as JSON files of the plugin; on production the ACF menu is hidden,
 * so that the structure changes only locally and comes with the code.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'acf/settings/save_json', fn() => SITE_PROJECT_DIR . '/acf-json' );

add_filter( 'acf/settings/load_json', fn() => [ SITE_PROJECT_DIR . '/acf-json' ] );

add_filter( 'acf/settings/show_admin', fn( $show ) => $show && 'production' !== wp_get_environment_type() );
