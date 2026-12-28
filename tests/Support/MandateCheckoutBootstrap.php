<?php

use Bluem\BluemPHP\Transport\HttpTransportInterface;
use Bluem\BluemPHP\Transport\HttpTransportResponse;

require __DIR__ . '/MandateShortcodeBootstrap.php';

class WC_Payment_Gateway
{
    public function get_description() { return ''; }
}
require dirname(__DIR__, 2) . '/gateways/Bluem_Mandates_Payment_Gateway.php';

function __($value, $domain) { return $value; }
function woocommerce_form_field($key, $args) { $GLOBALS['fields'][$key] = $args; }
function wc_add_notice($text, $type) { $GLOBALS['mandate_notice'] = [$text, $type]; }
function wc_get_order($id) { return $GLOBALS['order']; }
function wc_get_orders($query) { return [$GLOBALS['order']]; }
function apply_filters($name, $value) { return $value; }
function do_action(...$args) {}
function wp_safe_redirect($url) { wp_redirect($url); }
function bluem_db_put_request_payload($id, $data) { $GLOBALS['payload'] = $data; }

$GLOBALS['order'] = new class {
    public array $meta = [];
    public string $status = 'pending';
    public function get_customer_id() { return 0; }
    public function get_user_id() { return 0; }
    public function get_id() { return 12; }
    public function get_total() { return 20; }
    public function update_meta_data($key, $value) { $this->meta[$key] = $value; }
    public function save() {}
    public function update_status($status, $note) { $this->status = $status; }
    public function has_status($status) { return $this->status === $status; }
    public function get_checkout_order_received_url() { return 'https://shop.invalid/received'; }
};
$GLOBALS['woocommerce'] = (object) ['cart' => new class {
    public bool $empty = false;
    public function empty_cart() { $this->empty = true; }
}];

$GLOBALS['mandate_config'] = (object) ([
    'senderID' => 'S12345', 'brandID' => 'test', 'test_accessToken' => 'dummy',
    'merchantID' => 'test', 'merchantReturnURLBase' => 'https://shop.invalid/return',
    'environment' => 'test', 'expectedReturnStatus' => 'success', 'requestType' => 'Issuing',
    'localInstrumentCode' => 'CORE', 'eMandateReason' => 'Test',
] + (array) $GLOBALS['mandate_config']);
$GLOBALS['mandate_transport'] = new class implements HttpTransportInterface {
    public array $requests = [];
    public string $status = 'Success';
    public string $redirect = 'https://portal.invalid/sign';

    public function send(string $url, array $headers, string $body): HttpTransportResponse
    {
        $xml = simplexml_load_string(substr($body, strlen('xmlRequest=')));
        $this->requests[] = $xml;
        $id = (string) $xml->xpath('//MandateID')[0];
        if (isset($xml->EMandateTransactionRequest)) {
            $entry = (string) $xml->EMandateTransactionRequest['entranceCode'];
            $data = "<EMandateTransactionResponse entranceCode=\"$entry\"><MandateID>$id</MandateID>"
                . "<TransactionURL>$this->redirect</TransactionURL></EMandateTransactionResponse>";
        } else {
            $data = "<EMandateStatusUpdate><EMandateStatus><MandateID>$id</MandateID><Status>$this->status</Status>"
                . '<PurchaseID>purchase</PurchaseID><AcceptanceReport><DebtorBankID>BUNQNL2A</DebtorBankID>'
                . '</AcceptanceReport></EMandateStatus></EMandateStatusUpdate>';
        }
        return new HttpTransportResponse(200, "<EMandateInterface>$data</EMandateInterface>");
    }
};

final class MandateGatewayFixture extends Bluem_Mandates_Payment_Gateway
{
    public function __construct(bool $local = true)
    {
        $GLOBALS['mandate_options']['bluem_woocommerce_options']['mandatesUseDebtorWallet'] = (string) (int) $local;
        $this->_show_fields = $local;
        $this->bluem_config = $GLOBALS['mandate_config'];
        $this->bluem = bluem_woocommerce_create_client($this->bluem_config);
    }
}
