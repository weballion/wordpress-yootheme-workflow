<?php
/**
 * Large photos: a new upload wider or higher than 1600 px gets a smaller copy that the site uses, the original stays on disk.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'big_image_size_threshold', fn() => 1600 );
