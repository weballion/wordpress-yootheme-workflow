<?php
/**
 * Plugin Name: Site Checklist
 * Description: Чек-лист работ по сайту: что сделано, что осталось до запуска и что делать после него.
 * Version: 1.0.0
 * Requires PHP: 8.1
 * Update URI: false
 */

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/includes/store.php';
require __DIR__ . '/includes/markdown.php';

if ( is_admin() ) {
	require __DIR__ . '/includes/admin.php';
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require __DIR__ . '/includes/cli.php';
}
