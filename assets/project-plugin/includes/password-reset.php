<?php
/**
 * No password reset by email: neither from the login page nor from the list of users.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'allow_password_reset', '__return_false' );
