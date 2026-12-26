<?php
/**
 * Thumbnails: only the sizes below are generated for new uploads. YOOtheme does not need the others: it makes its own
 * on demand in uploads/yootheme/cache/.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sizes to keep: the media library and, in a shop, the product gallery, cart and emails.
 */
const SITE_PROJECT_IMAGE_SIZES = [ 'thumbnail', 'medium', 'woocommerce_single', 'woocommerce_gallery_thumbnail', 'woocommerce_thumbnail' ];

add_filter( 'intermediate_image_sizes_advanced', fn( $sizes ) => array_intersect_key( $sizes, array_flip( SITE_PROJECT_IMAGE_SIZES ) ) );
