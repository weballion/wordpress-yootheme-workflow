<?php
/**
 * Checklist module: work before and after launch, recommendations, journal of decisions.
 * The same on every site: comes from the skill and is updated by replacing this folder. Data stays in the database.
 *
 * Version: 1.1.0
 */

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/store.php';
require __DIR__ . '/markdown.php';

if ( is_admin() ) {
	require __DIR__ . '/admin.php';
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require __DIR__ . '/cli.php';
}
