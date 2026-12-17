<?php

declare(strict_types=1);

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

$options = get_option('bluem_woocommerce_options', []);
if (($options['environment'] ?? null) !== 'test'
    || ($options['senderID'] ?? null) !== 'S0001'
    || ($options['test_accessToken'] ?? null) !== 'ci-acceptance-token'
) {
    WP_CLI::error('This script requires the disposable checkout acceptance site.');
}

[, $transactionId, $entranceCode] = $args;
if ($args[0] === 'prepare') {
    foreach ([$transactionId, $transactionId . 'DECOY'] as $identifier) {
        $order = wc_create_order(['status' => 'pending', 'created_via' => 'bluem-acceptance-webhook']);
        if (!$order instanceof WC_Order) {
            WP_CLI::error('Could not create an acceptance order.');
        }
        $order->set_payment_method('bluem_payments_ideal');
        $order->update_meta_data('bluem_transactionid', $identifier);
        $order->update_meta_data('bluem_entrancecode', $entranceCode);
        $order->save();
        WP_CLI::log((string) $order->get_id());
    }
    return;
}

if ($args[0] !== 'verify') {
    WP_CLI::error('Expected prepare or verify.');
}
foreach ([(int) $args[3] => 'processing', (int) $args[4] => 'pending'] as $orderId => $status) {
    $order = wc_get_order($orderId);
    if (!$order instanceof WC_Order || $order->get_created_via() !== 'bluem-acceptance-webhook'
        || $order->get_status() !== $status
    ) {
        WP_CLI::error("Expected acceptance order $orderId to be $status.");
    }
}
WP_CLI::success('Matched order is processing; the unrelated order remains pending.');
