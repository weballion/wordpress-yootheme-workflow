<?php
/**
 * IDs inside YOOtheme layouts and settings as portable references and back: terms, menus, menu items, posts.
 * Values are walked as objects, not arrays: an empty {} must not become [].
 */

/** Copy of a value with every ID replaced by $map( kind, id, whether YOOtheme stores it as a string ). */
function transfer_walk( $value, callable $map ) {
	if ( is_array( $value ) ) {
		return array_map( fn( $item ) => transfer_walk( $item, $map ), $value );
	}
	if ( ! is_object( $value ) ) {
		return $value;
	}
	$copy = new stdClass();
	foreach ( $value as $key => $item ) {
		$is_terms   = in_array( $key, [ 'terms', 'terms_filter' ], true ) && is_array( $item );
		$copy->$key = $is_terms ? array_map( fn( $id ) => $map( 'term', $id, false ), $item ) : transfer_walk( $item, $map );
	}
	if ( 'menu' === ( $copy->type ?? '' ) && ! empty( $copy->props->menu ) ) {
		$copy->props->menu = $map( 'menu', $copy->props->menu, true );
	}
	if ( is_string( $copy->name ?? null ) && is_object( $copy->arguments ?? null ) ) {
		transfer_walk_source( $copy->name, $copy->arguments, $map );
	}
	return $copy;
}

/** Replace the IDs in the arguments of a dynamic source. */
function transfer_walk_source( string $name, stdClass $arguments, callable $map ): void {
	$field = substr( strrchr( ".$name", '.' ), 1 );
	$kinds = [
		'customMenuItem'  => [ 'menu' => 'menu', 'id' => 'item' ],
		'customMenuItems' => [ 'id' => 'menu', 'parent' => 'item', 'ids' => 'item' ],
	][ $field ] ?? [ 'id' => transfer_source_kind( $field ) ];
	foreach ( array_filter( $kinds ) as $key => $kind ) {
		if ( ! empty( $arguments->$key ) ) {
			$one             = fn( $id ) => $map( $kind, $id, 'item' === $kind );
			$arguments->$key = is_array( $arguments->$key ) ? array_map( $one, $arguments->$key ) : $one( $arguments->$key );
		}
	}
}

/** What the ID of a source like customPage or customProductCat points to: post, term or '' if unknown. */
function transfer_source_kind( string $field ): string {
	$is = fn( $type ) => 'custom' . str_replace( ' ', '', ucwords( strtr( $type, '-_', '  ' ) ) ) === $field;
	if ( array_filter( get_post_types(), $is ) ) {
		return 'post';
	}
	return array_filter( get_taxonomies(), $is ) ? 'term' : '';
}

/** Items of a menu in their order, drafts too. */
function transfer_menu_items( int $menu_id ): array {
	return wp_get_nav_menu_items( $menu_id, [ 'post_status' => 'any' ] ) ?: [];
}

/** Menu by its exact slug: get_term_by() does not find percent-encoded ones. */
function transfer_menu( string $slug ): ?WP_Term {
	return array_values( wp_list_filter( wp_get_nav_menus(), [ 'slug' => $slug ] ) )[0] ?? null;
}

/** Reference for an ID of this site; the ID itself if nothing is found: the link is broken here too. */
function transfer_ref( string $kind, $id ) {
	if ( ! is_numeric( $id ) || ! $id ) {
		return $id;
	}
	if ( 'post' === $kind ) {
		$post = get_post( (int) $id );
		return $post ? "@post:{$post->post_type}:" . get_page_uri( $post ) : $id;
	}
	if ( 'item' !== $kind ) {
		$term = get_term( (int) $id );
		$name = 'menu' === $kind ? '@menu:' : "@term:" . ( $term->taxonomy ?? '' ) . ':';
		return $term instanceof WP_Term ? $name . $term->slug : $id;
	}
	$menu = wp_get_object_terms( (int) $id, 'nav_menu' )[0] ?? null;
	foreach ( $menu ? transfer_menu_items( $menu->term_id ) : [] as $position => $item ) {
		if ( $item->ID === (int) $id ) {
			return "@item:{$menu->slug}#$position#{$item->title}";
		}
	}
	return $id;
}

/** ID on this site for a reference, 0 if there is none. */
function transfer_id( string $ref ): int {
	[ $kind, $name ] = explode( ':', substr( $ref, 1 ), 2 );
	if ( 'menu' === $kind ) {
		return transfer_menu( $name )->term_id ?? 0;
	}
	if ( 'item' === $kind ) {
		[ $slug, $position, $title ] = explode( '#', $name, 3 );
		$menu = transfer_menu( $slug );
		$item = $menu ? transfer_menu_items( $menu->term_id )[ (int) $position ] ?? null : null;
		return $item && $item->title === $title ? $item->ID : 0; // Another title: the menus differ.
	}
	[ $type, $slug ] = explode( ':', $name, 2 );
	if ( 'post' === $kind ) {
		return get_page_by_path( $slug, OBJECT, $type )->ID ?? 0;
	}
	$terms = get_terms( [ 'taxonomy' => $type, 'hide_empty' => false ] );
	return is_wp_error( $terms ) ? 0 : ( array_values( wp_list_filter( $terms, [ 'slug' => $slug ] ) )[0]->term_id ?? 0 );
}

/** Value with IDs of this site as references. */
function transfer_out( $value ) {
	return transfer_walk( $value, fn( $kind, $id ) => transfer_ref( $kind, $id ) );
}

/** Value with references as IDs of this site. Those not found are added to $missing. */
function transfer_in( $value, array &$missing ) {
	return transfer_walk( $value, function ( $kind, $ref, $as_string ) use ( &$missing ) {
		if ( ! is_string( $ref ) || ! str_starts_with( $ref, '@' ) ) {
			return $ref;
		}
		$id = transfer_id( $ref );
		if ( ! $id ) {
			$missing[ $ref ] = $ref;
		}
		return $as_string ? (string) $id : $id;
	} );
}
