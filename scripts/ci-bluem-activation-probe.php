<?php

declare(strict_types=1);

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

require __DIR__ . '/ci-hpos-memory-probe.php';

$checkpoint = static function (string $phase): void {
    fprintf(STDERR, "[activation-ci] phase=%s\n", $phase);
};

foreach (['wp_loaded', 'admin_init', 'activate_plugin'] as $hook) {
    WP_CLI::add_wp_hook($hook, static fn () => $checkpoint($hook . ':start'), PHP_INT_MIN, 0);
    WP_CLI::add_wp_hook($hook, static fn () => $checkpoint($hook . ':end'), PHP_INT_MAX, 0);
}
WP_CLI::add_hook('before_invoke:plugin activate', static fn () => $checkpoint('before-plugin-activate-command'));

register_shutdown_function(static function (): void {
    $root = dirname(__DIR__) . '/';
    $entryLoaded = false;
    $autoloadLoaded = false;
    $lastBluemFile = 'none';
    $wooLoaded = false;

    foreach (get_included_files() as $file) {
        if (str_ends_with($file, '/woocommerce/woocommerce.php')) {
            $wooLoaded = true;
        }

        if (!str_starts_with($file, $root)) {
            continue;
        }

        $relative = substr($file, strlen($root));
        $entryLoaded = $entryLoaded || $relative === 'bluem.php';
        $autoloadLoaded = $autoloadLoaded || $relative === 'vendor/autoload.php';
        if (!str_starts_with($relative, 'scripts/')) {
            $lastBluemFile = $relative;
        }
    }

    fprintf(
        STDERR,
        "[activation-ci] bluem_entry=%s composer_autoload=%s woocommerce_entry=%s last_bluem_file=%s\n",
        $entryLoaded ? 'yes' : 'no',
        $autoloadLoaded ? 'yes' : 'no',
        $wooLoaded ? 'yes' : 'no',
        $lastBluemFile
    );
});
