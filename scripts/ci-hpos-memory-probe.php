<?php

declare(strict_types=1);

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

// Only CI's Bluem activation and HPOS sync commands load this probe.
$report = static function (string $phase): void {
    static $seenPhases = [];

    if (isset($seenPhases[$phase])) {
        return;
    }

    $seenPhases[$phase] = true;
    fprintf(
        STDERR,
        "[hpos-ci] phase=%s php=%s limit=%s used_bytes=%d peak_bytes=%d\n",
        $phase,
        PHP_VERSION,
        ini_get('memory_limit'),
        memory_get_usage(),
        memory_get_peak_usage()
    );
};

// Keep enough memory to record the last checkpoint after a fatal allocation error.
$shutdownReserve = str_repeat(' ', 65536);
register_shutdown_function(static function () use (&$shutdownReserve, $report): void {
    $error = error_get_last();
    $shutdownReserve = null;
    $report('shutdown');

    if ($error !== null && ($error['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR))) {
        fprintf(STDERR, "[hpos-ci] fatal_type=%d file=%s line=%d\n", $error['type'], basename($error['file']), $error['line']);
    }
});

$report('wp-cli-require');

foreach (['plugins_loaded', 'init', 'rest_api_init'] as $hook) {
    WP_CLI::add_wp_hook($hook, static fn () => $report($hook . ':start'), PHP_INT_MIN, 0);
    WP_CLI::add_wp_hook($hook, static fn () => $report($hook . ':end'), PHP_INT_MAX, 0);
}
WP_CLI::add_hook('after_wp_load', static fn () => $report('after-wp-load'));

foreach (['activate_bluem-woocommerce/bluem.php', 'activated_plugin'] as $hook) {
    WP_CLI::add_wp_hook($hook, static fn () => $report($hook . ':start'), PHP_INT_MIN, 0);
    WP_CLI::add_wp_hook($hook, static fn () => $report($hook . ':end'), PHP_INT_MAX, 0);
}
