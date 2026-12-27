<?php
/**
 * Write templates, settings or one menu from $transfer_data: kind, where (words for this site), values (name => JSON with references), md5 (of
 * the storage the plan was made for), after (template before the new one), dry (only check that everything named exists). Runs after yootheme-refs.php.
 */

$kind     = $transfer_data['kind'];
$values   = array_map( 'json_decode', $transfer_data['values'] );
$mods_key = 'theme_mods_' . get_stylesheet();
$mods     = (array) get_option( $mods_key, [] );
$stored   = 'template' === $kind ? (string) get_option( 'yootheme' ) : $mods['config'] ?? '';
md5( $stored ) === $transfer_data['md5'] || WP_CLI::error( 'Настройки YOOtheme изменились после сравнения.' );
$data = json_decode( $stored ) ?? new stdClass();

/** Stop before anything is written if the value names something that this site does not have, or if this is only a check. */
function transfer_require( array $missing, array $data, array $marks ): void {
	$missing && WP_CLI::error( 'Не хватает (' . $data['where'] . '): ' . implode( ', ', $missing ) . '. Сначала перенести или создать это.' );
	if ( $data['dry'] ) {
		echo $marks[0], '"ok"', $marks[1];
		exit;
	}
}

/** Object with $key set; a new key goes after $after, or first. */
function transfer_place( stdClass $list, string $key, $value, ?string $after ): stdClass {
	if ( isset( $list->$key ) ) {
		$list->$key = $value;
		return $list;
	}
	$result = new stdClass();
	if ( null === $after ) {
		$result->$key = $value;
	}
	foreach ( $list as $name => $item ) {
		$result->$name = $item;
		if ( $name === $after ) {
			$result->$key = $value;
		}
	}
	return $result;
}

/** IDs of the old items to reuse, by position of the new ones: same link and title first, then the same page or term. */
function transfer_match_items( array $items, array $old ): array {
	$found = [];
	foreach ( [ true, false ] as $exact ) {
		foreach ( $items as $position => $item ) {
			foreach ( isset( $found[ $position ] ) ? [] : $old as $key => $was ) {
				$link = 'custom' === $was->type ? $was->url : transfer_ref( 'taxonomy' === $was->type ? 'term' : 'post', $was->object_id );
				$same = [ $was->type, $was->object ] === [ $item->type, $item->object ] && ( 'post_type_archive' === $item->type || $link === $item->link );
				if ( $same && ( $exact ? $was->post_title === $item->title : 'custom' !== $item->type ) ) {
					$found[ $position ] = $was->ID;
					unset( $old[ $key ] );
					break;
				}
			}
		}
	}
	return $found;
}

/** Create or update the items of a menu, delete the rest. Returns [ IDs by position, deleted IDs ]. */
function transfer_import_items( int $menu_id, array $items, array $objects ): array {
	$old   = transfer_menu_items( $menu_id );
	$reuse = transfer_match_items( $items, $old );
	$ids   = [];
	foreach ( $items as $position => $item ) {
		$id = wp_update_nav_menu_item( $menu_id, $reuse[ $position ] ?? 0, [
			'menu-item-type'        => $item->type,
			'menu-item-object'      => $item->object,
			'menu-item-object-id'   => $objects[ $position ] ?? 0,
			'menu-item-parent-id'   => null === $item->parent ? 0 : $ids[ $item->parent ],
			'menu-item-position'    => $position + 1,
			'menu-item-title'       => wp_slash( $item->title ),
			'menu-item-url'         => 'custom' === $item->type ? $item->link : '',
			'menu-item-target'      => $item->target,
			'menu-item-attr-title'  => wp_slash( $item->attr_title ),
			'menu-item-description' => wp_slash( $item->description ),
			'menu-item-classes'     => $item->classes,
			'menu-item-xfn'         => $item->xfn,
			'menu-item-status'      => $item->status,
		] );
		is_wp_error( $id ) && WP_CLI::error( "Пункт «{$item->title}»: " . $id->get_error_message() );
		$ids[ $position ] = $id;
	}
	$deleted = array_diff( wp_list_pluck( $old, 'ID' ), $ids );
	array_map( fn( $id ) => wp_delete_post( $id, true ), $deleted );
	return [ $ids, $deleted ];
}

$missing = [];
if ( 'menu' === $kind ) {
	$slug = (string) array_key_first( $values );
	$new  = $values[ $slug ];
	$objects = [];
	foreach ( $new->items as $position => $item ) {
		if ( in_array( $item->type, [ 'post_type', 'taxonomy' ], true ) ) {
			$objects[ $position ] = transfer_id( $item->link );
			$objects[ $position ] || $missing[ $item->link ] = $item->link;
		}
		transfer_in( $item->yootheme, $missing );
	}
	// Links of the menu to itself are resolved below, when its items are there.
	transfer_require( array_filter( $missing, fn( $ref ) => "@menu:$slug" !== $ref && ! str_starts_with( $ref, "@item:$slug#" ) ), $transfer_data, $transfer_marks );

	kses_remove_filters();
	$menu    = transfer_menu( $slug );
	$menu_id = $menu ? $menu->term_id : wp_insert_term( $new->name, 'nav_menu', [ 'slug' => $slug ] );
	is_wp_error( $menu_id ) && WP_CLI::error( $menu_id->get_error_message() );
	$menu_id = is_array( $menu_id ) ? $menu_id['term_id'] : $menu_id;
	wp_update_term( $menu_id, 'nav_menu', [ 'name' => $new->name, 'slug' => $slug ] );
	[ $ids, $deleted ] = transfer_import_items( $menu_id, $new->items, $objects );

	$data->menu            ??= new stdClass();
	$data->menu->items     = (object) ( $data->menu->items ?? [] );
	$data->menu->positions = (object) ( $data->menu->positions ?? [] );
	foreach ( [ ...$ids, ...$deleted ] as $id ) {
		unset( $data->menu->items->$id );
	}
	$missing = [];
	foreach ( $new->items as $position => $item ) {
		if ( null !== $item->yootheme ) {
			$data->menu->items->{$ids[ $position ]} = transfer_in( $item->yootheme, $missing );
		}
	}
	$locations = array_diff( $mods['nav_menu_locations'] ?? [], [ $menu_id ] );
	foreach ( $data->menu->positions as $position ) {
		if ( (int) ( $position->menu ?? 0 ) === $menu_id ) {
			$position->menu = '';
		}
	}
	foreach ( $new->positions as $name => $position ) {
		$locations[ $name ]             = $menu_id;
		$position->menu                 = $menu_id;
		$data->menu->positions->$name = $position;
	}
	$mods['nav_menu_locations'] = $locations;
} else {
	foreach ( $values as $name => $value ) {
		$value = transfer_in( $value, $missing );
		if ( 'template' === $kind ) {
			$data->templates = transfer_place( (object) ( $data->templates ?? [] ), $name, $value, $transfer_data['after'] );
		} else {
			$data->$name = $value;
		}
	}
	transfer_require( $missing, $transfer_data, $transfer_marks );
}

$json = json_encode( $data, JSON_UNESCAPED_SLASHES ); // As YOOtheme itself writes it.
if ( 'template' === $kind ) {
	update_option( 'yootheme', $json );
	$saved = get_option( 'yootheme' );
} else {
	$mods['config'] = $json;
	update_option( $mods_key, $mods );
	$saved = get_option( $mods_key )['config'];
}
$result = $saved === $json ? 'ok' : 'Сохранённое значение отличается от исходного.';
$missing && $result = 'Меню перенесено, но ссылки на его пункты не найдены: ' . implode( ', ', $missing );
echo $transfer_marks[0], wp_json_encode( $result ), $transfer_marks[1];
