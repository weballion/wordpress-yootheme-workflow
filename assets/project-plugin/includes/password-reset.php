<?php
/**
 * No password reset by email: neither from the login page nor from the list of users.
 * Links sent before the module was switched on stop working too.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'allow_password_reset', '__return_false' );
add_filter( 'password_reset_expiration', '__return_zero' );
