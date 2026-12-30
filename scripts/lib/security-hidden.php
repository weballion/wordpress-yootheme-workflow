<?php
/**
 * Administrators that are in the database but missing from the list WordPress shows. Read-only.
 * Run by scripts/security-scan with plugins loaded, goes to the server through stdin.
 */

global $wpdb;
$stored = $wpdb->get_results( $wpdb->prepare(
	"SELECT u.ID, u.user_login FROM $wpdb->users u JOIN $wpdb->usermeta m ON m.user_id = u.ID WHERE m.meta_key = %s AND m.meta_value LIKE %s",
	$wpdb->get_blog_prefix() . 'capabilities',
	'%"administrator"%'
) );
$shown  = array_map( 'intval', get_users( [ 'role' => 'administrator', 'fields' => 'ID' ] ) );
$hidden = array_filter( $stored, fn( $user ) => ! in_array( (int) $user->ID, $shown, true ) );
foreach ( $hidden as $user ) {
	echo "- ПОДОЗРИТЕЛЬНО: `{$user->user_login}` (ID {$user->ID})\n";
}
echo $hidden ? '' : "не найдено\n";
echo "SCAN-END\n";
