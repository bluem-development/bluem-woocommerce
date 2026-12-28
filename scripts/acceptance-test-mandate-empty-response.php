<?php

use Bluem\BluemPHP\Transport\HttpTransportInterface;
use Bluem\BluemPHP\Transport\HttpTransportResponse;
use Bluem\Wordpress\Testing\BluemAcceptanceHttpTransport;

if (!defined('WP_CLI') || !WP_CLI || !function_exists('wc_get_order')) {
    WP_CLI::error('WooCommerce must be active before running the mandate failure acceptance test.');
}

if (getenv('BLUEM_ACCEPTANCE_MOCK_URL') !== 'http://mock-bluem:8080/'
    || getenv('BLUEM_SENTRY_ENABLED') !== '0'
) {
    WP_CLI::error('The mandate failure test requires the isolated mock transport and disabled Sentry.');
}

$options = get_option('bluem_woocommerce_options', []);
if (($options['environment'] ?? '') !== 'test' || ($options['senderID'] ?? '') !== 'S0001') {
    WP_CLI::error('The isolated mandate fixture settings are required.');
}

$product_id = (int)get_option('bluem_acceptance_fixture_product_id', 0);
$product = wc_get_product($product_id);
if (!$product) {
    WP_CLI::error('The acceptance fixture product could not be found.');
}

// A separate customer has no prior mandate, so the real gateway must create
// a new request rather than taking its existing-mandate shortcut.
$customer_id = wp_insert_user([
    'user_login' => 'bluem-empty-mandate-' . wp_generate_password(12, false, false),
    'user_pass' => wp_generate_password(24),
    'role' => 'customer',
]);
if (is_wp_error($customer_id)) {
    WP_CLI::error('Could not create the isolated mandate customer.');
}
wp_set_current_user($customer_id);

$order = wc_create_order(['customer_id' => $customer_id]);
$order->set_created_via('bluem-mandate-empty-response-acceptance');
$order->set_billing_country('NL');
$order->set_payment_method('bluem_mandates');
$order->add_product($product, 1);
$order->calculate_totals();
$order->update_status('pending');
$order->save();
$order_id = $order->get_id();
$notes_before = count(wc_get_order_notes(['order_id' => $order_id]));

wc_load_cart();
WC()->cart->empty_cart();
$cart_key = WC()->cart->add_to_cart($product_id, 1);
if (!$cart_key) {
    WP_CLI::error('Could not create the cart fixture.');
}
wc_clear_notices();

// Use the real acceptance HTTP transport and SDK, recording only status,
// response size and attempt count. There is no external request.
$transport = new class(new BluemAcceptanceHttpTransport('http://mock-bluem:8080/empty-mandate-response')) implements HttpTransportInterface {
    public int $attempts = 0;
    public ?int $statusCode = null;
    public ?int $responseBytes = null;

    public function __construct(private BluemAcceptanceHttpTransport $delegate)
    {
    }

    public function send(string $url, array $headers, string $body): HttpTransportResponse
    {
        ++$this->attempts;
        $response = $this->delegate->send($url, $headers, $body);
        $this->statusCode = $response->statusCode;
        $this->responseBytes = strlen($response->body);

        return $response;
    }
};
$select_transport = static fn () => $transport;
$logs = [];
$record_log = static function ($message, $level, $context) use (&$logs) {
    if (($context['source'] ?? '') === 'bluem') {
        $logs[] = [$message, $level, $context];
    }

    return $message;
};
add_filter('bluem_woocommerce_http_transport', $select_transport);
add_filter('woocommerce_logger_log_message', $record_log, 10, 3);

$_POST = [];
try {
    $gateway = new Bluem_Mandates_Payment_Gateway();
    $result = $gateway->process_payment($order_id);
} finally {
    remove_filter('bluem_woocommerce_http_transport', $select_transport);
    remove_filter('woocommerce_logger_log_message', $record_log, 10);
}

if ($transport->attempts !== 1 || $transport->statusCode !== 200 || $transport->responseBytes !== 0) {
    WP_CLI::error('The real SDK must receive exactly one empty HTTP 200 response.');
}

if ($result !== ['result' => 'failure']) {
    WP_CLI::error('An empty mandate response must return a checkout failure without a redirect.');
}

$notice = esc_html__('An error occurred while processing the mandate. Please contact the website administrator.', 'bluem');
$errors = wc_get_notices('error');
if (count($errors) !== 1 || ($errors[0]['notice'] ?? '') !== $notice) {
    WP_CLI::error('Checkout must receive one safe, generic error notice.');
}

if (!in_array([
    'Bluem eMandate checkout failed: empty_response',
    'error',
    ['source' => 'bluem', 'order_id' => $order_id],
], $logs, true)) {
    WP_CLI::error('The WooCommerce logger must retain the safe empty-response reason.');
}

$order = new WC_Order($order_id);
if ($order->get_status() !== 'pending'
    || $order->get_meta('bluem_entrancecode') !== ''
    || $order->get_meta('bluem_mandateid') !== ''
    || count(wc_get_order_notes(['order_id' => $order_id])) !== $notes_before
    || bluem_db_get_requests_by_keyvalues(['order_id' => $order_id]) !== []
    || bluem_db_get_links_for_order($order_id) !== []
) {
    WP_CLI::error('The failed mandate must not change the order or persist transaction/request correlation.');
}

if (WC()->cart->get_cart_contents_count() !== 1 || !isset(WC()->cart->get_cart()[$cart_key])) {
    WP_CLI::error('The failed mandate must preserve the cart.');
}

wc_clear_notices();
WC()->cart->empty_cart();
WP_CLI::success('Empty HTTP 200 mandate response returned a graceful failure, one safe notice and log, no retry, and unchanged order, cart and request records.');
