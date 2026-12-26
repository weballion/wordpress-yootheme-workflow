<?php
/**
 * Photos: an upload wider or higher than 1600 px gets a smaller copy that the site uses, the original stays on disk.
 * Only the sizes below are generated: YOOtheme makes its own on demand in uploads/yootheme/cache/.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sizes to keep: the media library and, in a shop, the product gallery, cart and emails.
 */
const SITE_PROJECT_IMAGE_SIZES = [ 'thumbnail', 'medium', 'woocommerce_single', 'woocommerce_gallery_thumbnail', 'woocommerce_thumbnail' ];

add_filter( 'big_image_size_threshold', fn() => 1600 );

add_filter( 'intermediate_image_sizes_advanced', fn( $sizes ) => array_intersect_key( $sizes, array_flip( SITE_PROJECT_IMAGE_SIZES ) ) );
