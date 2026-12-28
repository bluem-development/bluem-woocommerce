<?php

require __DIR__ . '/RequestPersistenceBootstrap.php';

function add_meta_box($id, $title, $callback, $screen, ...$args) {
    $GLOBALS['bluem_test_boxes'][$screen] = [$title, $callback];
}
function esc_html_e($value, $domain = '') { echo esc_html($value); }
function admin_url($path) { return site_url('wp-admin/' . $path); }
function esc_url($url) { return esc_html($url); }
