<?php
/**
 * No comments anywhere: closed, hidden, without the menu item. Nothing is deleted: without this module they are back.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'comments_open', '__return_false' );
add_filter( 'pings_open', '__return_false' );
add_filter( 'comments_array', '__return_empty_array' );

add_action( 'admin_menu', fn() => remove_menu_page( 'edit-comments.php' ) );
add_action( 'wp_dashboard_setup', fn() => remove_meta_box( 'dashboard_activity', 'dashboard', 'normal' ) );
add_action( 'admin_bar_menu', fn( $bar ) => $bar->remove_node( 'comments' ), 999 );
