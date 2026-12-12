<?php
// Unit tests cover the pure classes in src/ and need no WordPress.
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__, 2) . '/workforce-one/src/autoload.php';
// Like WordPress (wp-settings.php), so date arithmetic in src/ runs as on a site.
date_default_timezone_set('UTC');
// src/Support/Xlsx.php removes its temporary file with wp_delete_file() (3.31.190); in WordPress it is @unlink() behind a filter.
if (!function_exists('wp_delete_file')) {
    function wp_delete_file($file) { return $file !== '' && @unlink($file); }
}
