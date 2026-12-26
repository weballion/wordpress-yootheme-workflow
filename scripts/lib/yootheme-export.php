<?php
/**
 * Print templates, customizer settings and menus of this site as JSON, with references instead of IDs. Runs on both sites
 * after yootheme-refs.php.
 */

$mods   = (array) get_option( 'theme_mods_' . get_stylesheet(), [] ); // Not get_theme_mod(): YOOtheme filters it.
$config = json_decode( $mods['config'] ?? '' );
$option = json_decode( get_option( 'yootheme' ) ?: '' );

/** One menu: items, their YOOtheme settings, locations. Linked objects are named by type and path or slug. */
function transfer_export_menu( WP_Term $menu, array $locations, ?stdClass $config ): array {
	$items = transfer_menu_items( $menu->term_id );
	$ids   = wp_list_pluck( $items, 'ID' );
	$parts = [];
	foreach ( $items as $item ) {
		$settings = $config->menu->items->{$item->ID} ?? null;
		$parent   = array_search( (int) $item->menu_item_parent, $ids, true );
		$parts[]  = [
			'title'       => $item->post_title,
			'type'        => $item->type,
			'object'      => $item->object,
			'link'        => match ( $item->type ) {
				'post_type' => transfer_ref( 'post', $item->object_id ),
				'taxonomy'  => transfer_ref( 'term', $item->object_id ),
				default     => 'custom' === $item->type ? $item->url : '',
			},
			'parent'      => false === $parent ? null : $parent,
			'status'      => $item->post_status,
			'target'      => $item->target,
			'attr_title'  => $item->attr_title,
			'description' => $item->post_content,
			'classes'     => implode( ' ', array_filter( (array) $item->classes ) ),
			'xfn'         => $item->xfn,
			'yootheme'    => transfer_out( $settings ),
		];
	}
	$positions = new stdClass();
	foreach ( array_keys( $locations, $menu->term_id ) as $name ) {
		$positions->$name = clone ( $config->menu->positions->$name ?? new stdClass() );
		unset( $positions->$name->menu );
	}
	return [ 'name' => $menu->name, 'positions' => $positions, 'items' => $parts ];
}

$menus = new stdClass();
foreach ( wp_get_nav_menus() as $menu ) {
	$menus->{$menu->slug} = transfer_export_menu( $menu, $mods['nav_menu_locations'] ?? [], $config );
}

$settings = clone ( $config ?? new stdClass() );
unset( $settings->menu, $settings->version, $settings->minimum_stability, $settings->yootheme_apikey ); // The site's own.

echo $transfer_marks[0], wp_json_encode( [
	'home'     => home_url(),
	'theme'    => get_stylesheet(),
	'version'  => wp_get_theme( get_template() )->get( 'Version' ),
	'ready'    => (bool) $config,
	'md5'      => [ 'template' => md5( (string) get_option( 'yootheme' ) ), 'settings' => md5( $mods['config'] ?? '' ) ],
	'template' => (object) transfer_out( $option->templates ?? new stdClass() ),
	'settings' => transfer_out( $settings ),
	'menu'     => $menus,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), $transfer_marks[1];
