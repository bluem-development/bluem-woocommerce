<?php

if (!defined('WP_CLI') || !WP_CLI || getenv('BLUEM_ACCEPTANCE_MOCK_URL') !== 'http://mock-bluem:8080/') {
    throw new RuntimeException('Identity acceptance tests require the local mock.');
}

$options = get_option('bluem_woocommerce_options');
$origin = home_url();
$host = wp_parse_url($origin, PHP_URL_HOST) . ':' . wp_parse_url($origin, PHP_URL_PORT);
wp_set_current_user(0);
try {
    foreach (['INGBNL2A', 'BMIDBEBB'] as $provider) {
        foreach ([
            [0, 'Success', true], [1, 'Success', true], [1, 'Underage', false],
            [1, 'Success', true, 21], [1, 'Underage', false, 21],
            [2, 'Success', true], [3, 'Success', true], [3, 'Underage', false],
            [1, 'Cancelled', false], [1, 'Expired', false], [1, 'Open', false],
            [1, 'Pending', false], [1, 'Failure', false], [1, 'Malformed', false],
            [1, 'Missing', false], [1, 'Mismatch', false],
        ] as $case) {
            [$scenario, $outcome, $expected] = $case;
            $minimum = $case[3] ?? 18;
            update_option('bluem_woocommerce_options', array_merge($options, [
                'idin_scenario_active' => (string) $scenario,
                'idin_check_age_minimum_age' => (string) $minimum,
                'idin_enable_ip_country_filtering' => '0',
                'idin_woocommerce_age_verification' => '0',
            ]));
            $cookies = [
                'bluem_storage_token' => bin2hex(random_bytes(16)),
                'bluem_storage_secret' => bin2hex(random_bytes(32)),
            ];
            $_COOKIE = $cookies;
            if (!str_contains(do_shortcode('[bluem_identificatieformulier]'), 'bluem-woocommerce-button-idin')) {
                throw new RuntimeException('Missing identification form.');
            }
            $result = bluem_idin_execute(null, false, false);
            $storage = bluem_db_get_storage();
            $id = $storage['bluem_idin_transaction_id'] ?? '';
            if (empty($result['result']) || !$id || !str_contains($result['url'], $id)) {
                throw new RuntimeException('Identity request creation failed.');
            }
            $portal = wp_remote_post('http://mock-bluem:8080/identity.php?id=' . $id, [
                'redirection' => 0,
                'body' => compact('provider', 'outcome'),
            ]);
            $return = wp_remote_retrieve_header($portal, 'location');
            if (!$return || !str_starts_with($return, $origin . '/')) {
                throw new RuntimeException('Invalid identity return URL.');
            }
            $callback = str_replace($origin, 'http://wordpress', $return);
            $args = ['timeout' => 15, 'redirection' => 0, 'headers' => ['Host' => $host]];
            if ($scenario === 0) {
                wp_remote_get($callback, $args);
                if (bluem_db_get_request_by_transaction_id($id)->status === 'Success') {
                    throw new RuntimeException('A reference alone must not authorize the callback.');
                }
            }
            $response = wp_remote_get($callback, $args + ['cookies' => $cookies]);
            $request = bluem_db_get_request_by_transaction_id($id);
            if (wp_remote_retrieve_response_code($response) !== 302 || bluem_idin_user_validated() !== $expected
                || ($expected && $request->status !== 'Success')
            ) {
                throw new RuntimeException("Unexpected callback for $provider / $scenario / $outcome ($request->status).");
            }
            $errors = new WP_Error();
            bluem_validate_idin_at_checkout([], $errors);
            $blocked = false;
            try {
                bluem_idin_validate_store_api(null);
            } catch (Automattic\WooCommerce\StoreApi\Exceptions\RouteException $exception) {
                $blocked = true;
            }
            if ($blocked === $expected || $errors->has_errors() === $expected) {
                throw new RuntimeException("Unexpected checkout decision for $provider / $scenario / $outcome.");
            }
        }
    }
} finally {
    update_option('bluem_woocommerce_options', $options);
}
WP_CLI::success('Identity callbacks and checkout decisions passed for iDIN and simulated itsme.');
