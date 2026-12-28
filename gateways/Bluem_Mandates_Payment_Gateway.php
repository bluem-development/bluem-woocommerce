<?php

if (!defined('ABSPATH')) {
    exit;
}

use Bluem\BluemPHP\Bluem;
use Bluem\BluemPHP\Responses\ErrorBluemResponse;

include_once __DIR__ . '/Bluem_Payment_Gateway.php';

use Bluem\Wordpress\Observability\BluemSentry;
use Bluem\Wordpress\Payments\BluemOrderQuery;

class Bluem_Mandates_Payment_Gateway extends Bluem_Payment_Gateway
{
    protected $_show_fields = false;

    /**
     * Class constructor
     */
    public function __construct()
    {
        $methodDescription = esc_html__('eMandate Payment Gateway for WordPress - WooCommerce.', 'bluem');

        parent::__construct(
            'bluem_mandates',
            esc_html__('Bluem Digital Direct Debit Mandate (eMandate)', 'bluem'),
            $methodDescription,
            bluem_woocommerce_route_url('wc-api/bluem_mandates_callback')
        );

        if (isset($this->bluem_config->localInstrumentCode) && $this->bluem_config->localInstrumentCode === "B2B") {
            $this->method_title = esc_html__('Bluem Business Direct Debit Mandate (eMandate)', 'bluem');
        } else {
            $this->method_title = esc_html__('Bluem Consumer Direct Debit Mandate (eMandate)', 'bluem');
        }

        $this->has_fields = true;

        $options = get_option('bluem_woocommerce_options');

        if (!empty($options['mandatesUseDebtorWallet']) && $options['mandatesUseDebtorWallet'] == '1') {
            $this->_show_fields = true;
        }

        // This action hook saves the settings
        add_action(
            'woocommerce_update_options_payment_gateways_' . $this->id,
            [$this, 'process_admin_options']
        );

        // ********** CREATING plugin URLs for specific functions **********
        add_action(
            'woocommerce_api_bluem_mandates_webhook',
            [$this, 'bluem_mandates_webhook'],
            5
        );
        add_action(
            'woocommerce_api_bluem_mandates_callback',
            [$this, 'bluem_mandates_callback']
        );

        // ********** Allow filtering Orders based on MandateID **********
        add_filter(
            'woocommerce_order_data_store_cpt_get_orders_query',
            function ($query, $query_vars) {
                if (!empty($query_vars['bluem_mandateid'])) {
                    $query['meta_query'][] = [
                        'key' => 'bluem_mandateid',
                        'value' => esc_attr($query_vars['bluem_mandateid']),
                    ];
                }

                return $query;
            },
            10,
            2
        );

        add_filter('woocommerce_order_query_args', [BluemOrderQuery::class, 'mapHposArgs']);
    }

    /**
     * Generic thank you page that redirects to the specific order page.
     *
     * @param [type] $order_id
     *
     * @return void
     */
    public function bluem_thankyou($order_id)
    {
        $order = wc_get_order($order_id);

        $url = $order->get_checkout_order_received_url();

        if (!$order->has_status('failed')) {
            wp_safe_redirect($url);
            exit;
        }

        // @todo: add alternative route?
    }

    /**
     * Create plugin options page in admin interface
     *
     * @return void
     */
    public function init_form_fields()
    {
        $this->form_fields = apply_filters('wc_offline_form_fields', [
            'enabled' => [
                'title' => 'Enable/Disable',
                'label' => esc_html__('Enable the Bluem eMandate Gateway', 'bluem'),
                'type' => 'checkbox',
                'description' => '',
                'default' => 'no',
            ],
            'title' => [
                'title' => 'Payment method title',
                'type' => 'text',
                'description' => esc_html__('This determines the title the user sees during checkout.', 'bluem'),
                'default' => esc_html__('Direct debit mandate for business Rabobank, ING or ABN AMRO accounts', 'bluem'),
            ],
            'description' => [
                'title' => 'Description',
                'type' => 'textarea',
                'description' => esc_html__('This determines the description the user sees during checkout.', 'bluem'),
                'default' => esc_html__('Issue a B2B eMandate for a direct debit for your order.', 'bluem'),
            ],
        ]);
    }

    /**
     * Check if a valid mandate already exists for this user
     *
     * @param  $order Order object
     */
    private function _checkExistingMandate($order)
    {
        $order_id = $order->get_id();

        $user_id = $order->get_customer_id();

        $retrieved_request_from_db = false;

        $reason = "";

        $ready = false;

        if (!empty($user_id)) {
            $request = bluem_db_get_most_recent_request($user_id, "mandates");

            if ($request !== false) {
                $bluem_latest_mandate_entrance_code = $request->entrance_code;
                $bluem_latest_mandate_id = $request->transaction_id;

                $retrieved_request_from_db = true;

                $ready = true;
            } else {
                // no latest request found, also trying in user metadata (legacy)
                $user_meta = get_user_meta($user_id);

                $bluem_latest_mandate_id = null;
                if (!empty($user_meta['bluem_latest_mandate_id'])) {
                    $bluem_latest_mandate_id = $user_meta['bluem_latest_mandate_id'][0];

                    $ready = true;
                }

                $bluem_latest_mandate_entrance_code = null;
                if (!empty($user_meta['bluem_latest_mandate_entrance_code'])) {
                    $bluem_latest_mandate_entrance_code = $user_meta['bluem_latest_mandate_entrance_code'][0];

                    $ready = true;
                }
            }
        }

        if ($ready
            && !is_null($bluem_latest_mandate_id)
            && $bluem_latest_mandate_id !== ""
            && !is_null($bluem_latest_mandate_entrance_code)
            && $bluem_latest_mandate_entrance_code !== ""
        ) {
            try {
                $existing_mandate_response = $this->bluem->MandateStatus(
                    $bluem_latest_mandate_id,
                    $bluem_latest_mandate_entrance_code
                );
            } catch (Exception $e) {
                return [
                    'exception' => $e->getMessage(),
                    'result' => 'failure',
                ];
            }

            if (!$existing_mandate_response->Status()) {
                $reason = esc_html__("No / invalid bluem response for existing mandate", 'bluem');
                // existing mandate response is not at all valid,
                // continue with actual mandate process
            } elseif (
                $existing_mandate_response->EMandateStatusUpdate->EMandateStatus->Status . "" === "Success"
            ) {
                if ($this->validateMandate(
                    $existing_mandate_response,
                    $order,
                    false,
                    false,
                    false
                )
                ) {
                    // successfully used previous mandate in current order,
                    // lets annotate that order with the corresponding metadata
                    $order->update_meta_data(
                        'bluem_entrancecode',
                        $bluem_latest_mandate_entrance_code
                    );
                    $order->update_meta_data(
                        'bluem_mandateid',
                        $bluem_latest_mandate_id
                    );
                    $order->save();

                    if ($retrieved_request_from_db) {
                        bluem_db_request_log(
                            $request->id,
                            sprintf(
                                /* translators: %s: order id */
                                esc_html__('Utilized this request for a payment for another order with ID %s', 'bluem'),
                                $order_id
                            )
                        );

                        bluem_db_create_link(
                            $request->id,
                            $order_id
                        );

                        try {
                            $cur_payload = json_decode($request->payload, false, 512, JSON_THROW_ON_ERROR);

                            if (!isset($cur_payload->linked_orders)) {
                                $cur_payload->linked_orders = [];
                            }

                            $cur_payload->linked_orders[] = $order_id;
                        } catch (Exception $e) {
                            $cur_payload->linked_orders = [];
                        }

                        try {
                            $payload_string = wp_json_encode($cur_payload, JSON_THROW_ON_ERROR);
                        } catch (Exception $e) {
                            $payload_string = '';
                        }

                        bluem_db_update_request(
                            $request->id,
                            [
                                'payload' => $payload_string,
                            ]
                        );
                    }

                    return [
                        'result' => 'success',
                        'redirect' => $order->get_checkout_order_received_url(),
                    ];
                }

                $reason = esc_html__("Existing mandate found, but not valid", 'bluem');
            } else {
                $reason = esc_html__("Existing mandate is not a successful mandate", 'bluem');
            }
        } else {
            $reason = esc_html__("Not ready, no metadata", 'bluem');
        }

        return [
            'result' => 'fail',
            'message' => $reason,
        ];
    }

    /**
     * Define payment fields
     */
    public function payment_fields()
    {
        if ($this->bluem === null) {
            return;
        }

        $BICs = $this->bluem->retrieveBICsForContext("Mandates");

        $description = $this->get_description();

        $options = [];

        if ($description) {
            echo wpautop(wptexturize($description)); // @codingStandardsIgnoreLine.
        }

        // Loop through BICS
        foreach ($BICs as $BIC) {
            $options[$BIC->issuerID] = self::bankLabel($BIC);
        }

        // Check for options
        if ($this->_show_fields && !empty($options)) {
            woocommerce_form_field('bluem_mandates_bic', [
                'type' => 'select',
                'required' => true,
                'label' => esc_html__('Select a bank:', 'bluem'),
                // WooCommerce restores a previous selection after refreshing checkout
                // only when the replacement select has an empty value.
                'options' => ['' => __('Select a bank', 'bluem')] + $options,
            ], '');
        }
    }

    public function validate_fields()
    {
        if ($this->_show_fields && isset($_POST['bluem_mandates_bic']) && $_POST['bluem_mandates_bic'] === '') {
            wc_add_notice(esc_html__('Please select a bank.', 'bluem'), 'error');
            return false;
        }
        return true;
    }

    public function get_block_payment_method_data(): array
    {
        $options = get_option('bluem_woocommerce_options');
        $use_debtor_wallet = !empty($options['mandatesUseDebtorWallet'])
            && '1' === $options['mandatesUseDebtorWallet'];

        return [
            'use_debtor_wallet' => $use_debtor_wallet,
            'bics' => $use_debtor_wallet ? $this->getBlockBics('Mandates') : [],
            'bic_label' => esc_html__('Select a bank:', 'bluem'),
            'bic_placeholder' => esc_html__('Select a bank', 'bluem'),
            'bic_required_message' => esc_html__('Please select a bank.', 'bluem'),
        ];
    }

    private static function bankLabel($bic): string
    {
        return $bic->issuerID === 'OTHERBANK' ? __('Other bank', 'bluem') : (string) $bic->issuerName;
    }

    private function getBlockBics(string $context): array
    {
        if (null === $this->bluem) {
            return [];
        }

        try {
            $bics = $this->bluem->retrieveBICsForContext($context);
        } catch (Exception $e) {
            return [];
        }

        return array_values(array_map(static function ($bic): array {
            return [
                'id' => (string) $bic->issuerID,
                'name' => self::bankLabel($bic),
            ];
        }, $bics));
    }

    /**
     * Process payment through Bluem portal
     *
     * @param String $order_id
     *
     * @return array
     */
    public function process_payment($order_id)
    {
        global $current_user;

        // Convert UTF-8 to ISO
        if (!empty($this->bluem_config->eMandateReason)) {
            $this->bluem_config->eMandateReason = mb_convert_encoding($this->bluem_config->eMandateReason, 'ISO-8859-1', 'UTF-8');
        } else {
            $this->bluem_config->eMandateReason = esc_html__("Direct debit mandate", 'bluem');
        }

        try {
            $this->bluem = bluem_woocommerce_create_client($this->bluem_config);
        } catch (Exception $e) {
            return [
                'exception' => $e->getMessage(),
                'result' => 'failure',
            ];
        }

        $order = wc_get_order($order_id);

        // $user_id = $order->get_user_id();
        // $user_id = get_post_meta($order_id, '_customer_user', true);
        // improved retrieval of user id:
        $user_id = $order->get_customer_id();

        $check = $this->_checkExistingMandate($order);

        if (isset($check['result']) && $check['result'] === "success") {
            return [
                'result' => 'success',
                'redirect' => $order->get_checkout_order_received_url(),
            ];
            // @todo Possibly allow different redirect after fast checkout with existing, valid, mandate.
        }

        $bluem_mandates_bic = isset($_POST['bluem_mandates_bic']) ? sanitize_text_field(wp_unslash($_POST['bluem_mandates_bic'])) : '';

        $order_id = $order->get_id();
        // update: added prefixed order ID for retries of mandate requests
        $prefixed_order_id = gmdate("His") . $order_id;
        $mandate_id = $this->bluem->CreateMandateId(
            $prefixed_order_id,
            $user_id
        );

        try {
            $request = $this->bluem->CreateMandateRequest(
                $user_id,
                $order_id,
                $mandate_id
            );
            if ($bluem_mandates_bic !== '') {
                $request->selectDebtorWallet($bluem_mandates_bic);
            }
        } catch (Exception $e) {
            return [
                'exception' => $e->getMessage(),
                'result' => 'failure',
            ];
        }

        // allow third parties to add additional data to the request object through this additional action
        $request = apply_filters(
            'bluem_woocommerce_enhance_mandate_request',
            $request
        );

        try {
            $response = $this->bluem->PerformRequest($request);
        } catch (Exception $e) {
            return [
                'exception' => $e->getMessage(),
                'result' => 'failure',
            ];
        }

        if ($response instanceof ErrorBluemResponse) {
            // The SDK can return an error object without throwing. Do not retry
            // an ambiguous transaction or expose its raw error to the shopper.
            $reason = match ($response->Error()) {
                'Error: Empty response returned' => 'empty_response',
                'Error: Empty response status returned' => 'empty_response_status',
                default => 'sdk_error_response',
            };
            $diagnostic = 'Bluem eMandate checkout failed: ' . $reason;
            wc_get_logger()->error($diagnostic, [
                'source' => 'bluem',
                'order_id' => $order_id,
            ]);
            BluemSentry::captureReport([
                'service' => 'mandates',
                'function' => 'mandates_checkout',
                'status' => 'failure',
                'message' => $diagnostic,
            ]);
            wc_add_notice(
                esc_html__('An error occurred while processing the mandate. Please contact the website administrator.', 'bluem'),
                'error'
            );

            return ['result' => 'failure'];
        }

        $transaction = $response->EMandateTransactionResponse ?? null;
        $entranceCode = trim((string) ($transaction['entranceCode'] ?? ''));
        $transactionURL = trim((string) ($transaction->TransactionURL ?? ''));
        if ($entranceCode === '' || (string) ($transaction->MandateID ?? '') !== $mandate_id
            || !filter_var($transactionURL, FILTER_VALIDATE_URL)
            || !in_array(strtolower((string) parse_url($transactionURL, PHP_URL_SCHEME)), ['https', 'http'], true)) {
            return ['result' => 'failure'];
        }

        $raw_request_object = [
            'entrance_code' => $entranceCode,
            'transaction_id' => $mandate_id,
            'transaction_url' => $transactionURL,
            'user_id' => get_current_user_id(),
            'timestamp' => gmdate("Y-m-d H:i:s"),
            'description'
                => sprintf(
                    /* translators: %1/$s: order id, %2/$s: user id
                     */
                    esc_html__('Mandate request for order %1$s by user %2$s', 'bluem'),
                    $order_id,
                    $user_id
                ),
            'debtor_reference' => "",
            'type' => "mandates",
            'order_id' => $order_id,
            'payload' => wp_json_encode(
                [
                    'environment' => $this->bluem_config->environment,
                    'order_amount' => $order->get_total(),
                    'created_mandate_id' => $mandate_id,
                    'local_instrument_code' => $this->bluem_config->localInstrumentCode,
                    'issuing_type' => $this->bluem_config->requestType,
                    'sequence_type' => $this->bluem_config->sequenceType,
                    'linked_orders' => [$order_id],
                ]
            ),
        ];
        if (bluem_db_create_request($raw_request_object) <= 0) {
            return ['result' => 'failure'];
        }

        $order->update_meta_data('bluem_entrancecode', esc_attr($entranceCode));
        $order->update_meta_data('bluem_mandateid', esc_attr($mandate_id));
        $order->save();

        // https://docs.woocommerce.com/document/managing-orders/
        // Possible statuses: 'pending', 'processing', 'on-hold', 'completed', 'refunded, 'failed', 'cancelled',

        // Remove cart
        global $woocommerce;
        $woocommerce->cart->empty_cart();
        $order->update_status('pending', esc_html__('Awaiting Bluem eMandate Signature', 'bluem'));

        return [
            'result' => 'success',
            'redirect' => $transactionURL,
        ];
    }

    /**
     * mandates_Webhook action
     *
     * @return void
     */
    public function bluem_mandates_webhook(): void
    {
        try {
            $webhook = $this->bluem->Webhook();

            if (($webhook->xmlObject ?? null) !== null) {
                // SDK 2.7.6 omits MaxAmount in getAcceptanceReportArray(). Read the
                // complete status from the envelope already verified by the SDK.
                $update = $webhook->xmlObject->EMandateInterface->EMandateStatusUpdate ?? null;
                $status = $update->EMandateStatus ?? null;
                $mandateID = (string) ($status->MandateID ?? '');
                $order = $mandateID !== '' ? $this->getOrder($mandateID) : null;
                if ($order === null) {
                    http_response_code(404);
                    esc_html_e("Error: No order found", 'bluem');
                    exit;
                }
                $request = bluem_db_get_request_by_transaction_id_and_type($mandateID, 'mandates');
                $entrance = $request->entrance_code ?? $order->get_meta('bluem_entrancecode');
                if (!$entrance || (string) $update['entranceCode'] !== (string) $entrance) {
                    http_response_code(400);
                    exit;
                }
                $this->applyMandateWebhook($order, $request, $status);
                http_response_code(200);
                echo 'OK';
                exit;
            }
        } catch (Exception $e) {
            http_response_code(500);
            printf(
                /* translators: %s: exception message */
                esc_html__("Error: Exception: %s", 'bluem'),
                esc_html($e->getMessage())
            );
            exit;
        }
    }

    private function applyMandateWebhook($order, $request, SimpleXMLElement $status): void
    {
        $code = (string) $status->Status;
        if (!$order->has_status('pending') || $code === '') {
            return;
        }
        if ($code === 'Success' && !isset($status->AcceptanceReport)) {
            return;
        }
        $this->persistMandateStatus($request, $status);
        if ($code === 'Success') {
            $settings = get_option('bluem_woocommerce_options');
            $amount = trim((string) $status->AcceptanceReport->MaxAmount);
            $checkAmount = ($settings['localInstrumentCode'] ?? 'CORE') !== 'B2B'
                || ($settings['maxAmountEnabled'] ?? '') === '1';
            // As in the browser callback, an absent or zero limit means unlimited.
            if ($checkAmount && $amount !== '') {
                $factor = ($settings['maxAmountEnabled'] ?? '') === '1' ? ($settings['maxAmountFactor'] ?? 1) : 1;
                $required = $order->get_total() * (float) $factor;
                if (!is_numeric($amount) || ((float) $amount !== 0.0 && (float) $amount < $required)) {
                    return;
                }
            }
            $order->update_status('processing', sprintf(
                /* translators: %s: mandate id */
                esc_html__('Authorization (Mandate ID %s) was successful and approved; via webhook', 'bluem'),
                esc_attr((string) $status->MandateID)
            ));
        } elseif ($code === 'Cancelled') {
            $order->update_status('cancelled', esc_html__('Authorization has been canceled; via webhook', 'bluem'));
        } elseif ($code === 'Expired') {
            $order->update_status('failed', esc_html__('Authorization has expired; via webhook', 'bluem'));
        } elseif (!in_array($code, ['New', 'Open', 'Pending'], true)) {
            $order->update_status('failed', esc_html__('Authorization failed: error or unknown status; via webhook', 'bluem'));
        }
    }

    private function persistMandateStatus($request, SimpleXMLElement $status): void
    {
        if (!$request) {
            return;
        }
        bluem_db_update_request($request->id, ['status' => (string) $status->Status]);
        if ((string) $status->Status === 'Success' && isset($status->AcceptanceReport)) {
            $data = ['report' => $status->AcceptanceReport];
            if (isset($status->PurchaseID)) {
                $data['purchaseID'] = (string) $status->PurchaseID;
            }
            bluem_db_put_request_payload($request->id, $data);
        }
    }

    /**
     * Retrieve an order based on its mandate_id in metadata from the WooCommerce store
     *
     * @param String $mandateID
     *
     * @return mixed|null
     */
    private function getOrder(string $mandateID)
    {
        $orders = wc_get_orders(array_merge([
            'orderby' => 'date',
            'order' => 'DESC',
            'limit' => 2,
        ], BluemOrderQuery::metadataEquals('bluem_mandateid', $mandateID)));
        // A callback must have exactly one correlated order. In particular,
        // do not fall back to the most recent order when no match exists.
        if (count($orders) !== 1) {
            return null;
        }

        return $orders[0];
    }

    /**
     * mandates_Callback function after Mandate process has been completed by the user
     * @return void
     */
    public function bluem_mandates_callback()
    {
        if (isset($_GET['mandateID'])) {
            $mandateID = sanitize_text_field(wp_unslash($_GET['mandateID']));
        } else {
            $mandateID = null;
        }

        if (empty($mandateID)) {
            $errormessage = esc_html__("Error: no mandate ID was returned during mandates_callback. Please contact the webshop and mention your contact details.", 'bluem');
            bluem_error_report_email(
                [
                    'service'  => 'mandates',
                    'function' => 'mandates_callback',
                    'message'  => $errormessage,
                ]
            );
            bluem_dialogs_render_prompt($errormessage);
            exit;
        }

        $order = $this->getOrder($mandateID);
        if (is_null($order)) {
            $errormessage = sprintf(
                /* translators: %s: error code */
                esc_html__("Error: mandate not found in webshop orders. Please contact the webshop and mention the code %s with your details.", "bluem"),
                $mandateID
            );
            bluem_error_report_email(
                [
                    'service'  => 'mandates',
                    'function' => 'mandates_callback',
                    'message'  => $errormessage,
                ]
            );
            bluem_dialogs_render_prompt($errormessage);
            exit;
        }

        $request_from_db = bluem_db_get_request_by_transaction_id_and_type(
            $mandateID,
            "mandates"
        );

        if ($request_from_db) {
            $entranceCode = $request_from_db->entrance_code;
        } else {
            // Legacy orders may not have a request-table row. The order
            // metadata is the safe fallback correlation key in that case.
            $entranceCode = $order->get_meta('bluem_entrancecode');
        }

        if (empty($entranceCode)) {
            $errormessage = esc_html__('No entrance code found for this mandate. Please contact the webshop.', 'bluem');
            bluem_error_report_email([
                'service' => 'mandates',
                'function' => 'mandates_callback',
                'message' => $errormessage,
                'order_id' => $order->get_id(),
                'mandateID' => $mandateID,
            ]);
            bluem_dialogs_render_prompt($errormessage);
            exit;
        }

        try {
            $response = $this->bluem->MandateStatus($mandateID, $entranceCode);
        } catch (Exception $e) {
            $errormessage = sprintf(
                /* translators: %s: error message or status returned by Bluem */
                esc_html__("Error retrieving status: %s. Please contact the webshop and mention this status.", "bluem"),
                $e->getMessage()
            );

            bluem_error_report_email(
                [
                    'service' => 'mandates',
                    'function' => 'mandates_callback',
                    'message' => esc_html($errormessage),
                ]
            );
            bluem_dialogs_render_prompt($errormessage);
            exit;
        }

        $status = $response->EMandateStatusUpdate->EMandateStatus ?? null;
        $statusCode = (string) ($status->Status ?? '');
        if (!$response->Status() || $statusCode === ''
            || (string) ($status->MandateID ?? '') !== $mandateID
            || ($statusCode === 'Success' && !isset($status->AcceptanceReport))) {
            $errormessage = sprintf(
                /* translators: %s: error message or status returned by Bluem */
                esc_html__("Error retrieving status: %s. Please contact the webshop and mention this status.", "bluem"),
                esc_html($response->Error())
            );
            bluem_error_report_email(
                [
                    'service' => 'mandates',
                    'function' => 'mandates_callback',
                    'message' => esc_html($errormessage),
                ]
            );
            bluem_dialogs_render_prompt($errormessage);
            exit;
        }

        // A signed webhook can finish the order before the shopper returns.
        if ($order->has_status('completed') || ($order->has_status('processing') && $statusCode !== 'Success')) {
            $this->bluem_thankyou($order->get_id());
            return;
        }

        $this->persistMandateStatus($request_from_db, $status);
        if ($statusCode === "Success") {
            $this->validateMandate(
                $response,
                $order,
                true,
                true,
                true,
                $mandateID,
                $entranceCode
            );
        } elseif ($statusCode === "Pending" && $this->bluem_config->localInstrumentCode === 'B2B') {
            bluem_dialogs_render_prompt(
                esc_html__("Your mandate is waiting for approval from
                    another signer on behalf of your organization.
                    This person must log in to online banking
                    and also approve this mandate.
                    After that, the mandate will be approved and this
                    will be reflected on this site.", 'bluem')
            );
            exit;
        } elseif ($statusCode === "Cancelled") {
            $order->update_status(
                'cancelled',
                esc_html__('Approval was interrupted or canceled', 'bluem')
            );

            if ($request_from_db) {
                bluem_transaction_notification_email($request_from_db->id);
            }
            bluem_dialogs_render_prompt(esc_html__("You canceled the mandate signing", 'bluem'));
            // terug naar order pagina om het opnieuw te proberen?
            exit;
        } elseif (in_array($statusCode, ['New', 'Open', 'Pending'], true)) {
            bluem_dialogs_render_prompt(esc_html__("The mandate signing has not been confirmed yet. This may take a moment but happens automatically.", 'bluem'));
            // callback pagina beschikbaar houden om het opnieuw te proberen?
            // is simpelweg SITE/wc-api/bluem_callback?mandateID=$mandateID
            exit;
        } elseif ($statusCode === "Expired") {
            $order->update_status(
                'failed',
                esc_html__('Request has expired', 'bluem')
            );

            if ($request_from_db) {
                bluem_transaction_notification_email($request_from_db->id);
            }

            bluem_dialogs_render_prompt(
                esc_html__("Error: the mandate or mandate request has expired", 'bluem')
            );
            exit;
        } else {
            $order->update_status(
                'failed',
                esc_html__('Authorization failed: error or unknown status', 'bluem')
            );
            $errormessage = sprintf(
                /* translators: %s: error status code */
                esc_html__("Error: unknown or invalid status received: %s. Please contact the webshop and mention this status.", 'bluem'),
                $statusCode
            );
            bluem_error_report_email(
                [
                    'service' => 'mandates',
                    'function' => 'mandates_callback',
                    'message' => $errormessage,
                ]
            );

            bluem_dialogs_render_prompt(
                $errormessage
            );
            exit;
        }
        exit;
    }

    /**
     * Validating a given mandate based on MaxAmount given in $response, compared to $order total pricing and some additional parameters
     *
     * @param [type] $response
     * @param [type] $order
     * @param boolean $block_processing
     * @param boolean $update_metadata
     * @param [type] $mandate_id
     * @param [type] $entrance_code
     *
     * @return bool
     */
    private function validateMandate($response, $order, $block_processing = false, $update_metadata = true, $redirect = true, $mandate_id = null, $entrance_code = null)
    {
        $maxAmountResponse = $this->bluem->GetMaximumAmountFromTransactionResponse($response);
        $user_id = $order->get_user_id();

        // @todo: remove mandate ID from parameters and get it here:
        $mandate_id = $response->EMandateStatusUpdate->EMandateStatus->MandateID . "";

        $settings = get_option('bluem_woocommerce_options');
        $maxAmountEnabled = (isset($settings['maxAmountEnabled']) && $settings['maxAmountEnabled'] === "1");
        if ($maxAmountEnabled) {
            $maxAmountFactor = (float) ($settings['maxAmountFactor'] ?? 1);
        } else {
            $maxAmountFactor = 1.0;
        }

        $successful_mandate = false;

        $request_id = "";
        $request_from_db = false;
        if (!empty($mandate_id)) {
            $request_from_db = bluem_db_get_request_by_transaction_id_and_type(
                $mandate_id,
                "mandates"
            );

            $request_id = $request_from_db ? $request_from_db->id : '';
        }

        if ($maxAmountEnabled) {

            // NextDeli specific: estimate 10% markup on order total:
            $order_total_plus = (float) $order->get_total() * $maxAmountFactor;

            //            if (self::VERBOSE) {
            //                if ($maxAmountResponse->amount === 0.0) {
            //                    echo "No max amount set";
            //                } else {
            //                    echo "MAX AMOUNT SET AT {$maxAmountResponse->amount} {$maxAmountResponse->currency}";
            //                }
            //                echo "<hr>";
            //                echo "Totaalbedrag: ";
            //                var_dump((float) $order->get_total());
            //                echo " | totaalbedrag +10 procent: ";
            //                var_dump($order_total_plus);
            //                echo "<hr>";
            //            }

            if (isset($maxAmountResponse->amount) && $maxAmountResponse->amount !== 0.0) {
                if ($update_metadata) {
                    //                    if (self::VERBOSE) {
                    //                        echo "<br>updating user meta: bluem_latest_mandate_amount to value {$maxAmountResponse->amount} - result: ";
                    //                    }
                    update_user_meta(
                        $user_id,
                        'bluem_latest_mandate_amount',
                        $maxAmountResponse->amount
                    );
                }
                $allowed_margin = ($order_total_plus <= $maxAmountResponse->amount);
                //                if (self::VERBOSE) {
                //                    echo "binnen machtiging marge?";
                //                    var_dump($allowed_margin);
                //                }

                if ($allowed_margin) {
                    $successful_mandate = true;
                } elseif ($block_processing) {
                    $order->update_status('pending', esc_html__('Authorization must be signed again because the mandate amount is too low', 'bluem'));

                    $url = $order->get_checkout_payment_url();
                    $order_total_plus_string = str_replace(".", ",", ("" . round($order_total_plus, 2)));
                    bluem_dialogs_render_prompt(
                        wp_kses_post(
                            sprintf(
                                /* translators: %1$s: order total plus 10%, %3$s: max allowed amount, %3$s: URL to payment page */
                                __(
                                    '<p>The automatic direct debit mandate you issued is not sufficient for collecting the invoice amount of your order.</p>
<p>The estimated invoice value of your order is EUR %1$s. The automatic direct debit mandate you configured is EUR %2$s. We recommend increasing your automatic direct debit mandate or choosing "unlimited".</p><p><a href="%3$s" target="_self">Click here to return to the payment page and issue a new mandate</a></p>',
                                    'bluem'
                                ),
                                $order_total_plus_string,
                                $maxAmountResponse->amount,
                                esc_url($url)
                            )
                        ),
                        false
                    );

                    bluem_db_request_log(
                        $request_id,
                        sprintf(
                            /* translators: %1$s: order max amount, %2$s: order link, %3$s: order id, %4$s: order amount, */
                            wp_kses_post(__('User tried to give use this mandate with maxamount &euro; %1$s, but the Order <a href="%2$s" target="_self">ID %3$s</a> grand total including correction is &euro; %4$s. The user is prompted to create a new mandate to fulfill this order.', 'bluem')),
                            $maxAmountResponse->amount,
                            esc_url(admin_url("post.php?post=" . $order->get_id() . "&action=edit")),
                            $order->get_id(),
                            $order_total_plus_string
                        )
                    );
                    exit;
                }
            } else {
                if ($update_metadata) {
                    //                    if (self::VERBOSE) {
                    //                        echo "<br>updating user meta: bluem_latest_mandate_amount to value 0 - result: ";
                    //                    }
                    update_user_meta($user_id, 'bluem_latest_mandate_amount', 0);
                }
                $successful_mandate = true;
            }
        } else {
            // no maxamount check, so just continue;
            $successful_mandate = true;
        }

        if ($update_metadata) {
            //            if (self::VERBOSE) {
            //                echo "<br>updating user meta: bluem_latest_mandate_validated to value {$successful_mandate} - result: ";
            //            }
            update_user_meta(
                $user_id,
                'bluem_latest_mandate_validated',
                $successful_mandate
            );
        }

        if ($successful_mandate) {
            if ($update_metadata) {
                if ($mandate_id !== "") {
                    //                    if (self::VERBOSE) {
                    //                        echo "<br>updating user meta: bluem_latest_mandate_id to value {$mandate_id} - result: ";
                    //                    }
                    update_user_meta(
                        $user_id,
                        'bluem_latest_mandate_id',
                        $mandate_id
                    );
                }
                if ($entrance_code !== "") {
                    //                    if (self::VERBOSE) {
                    //                        echo "<br>updating user meta: entranceCode to value {$entrance_code} - result: ";
                    //                    }
                    update_user_meta(
                        $user_id,
                        'bluem_latest_mandate_entrance_code',
                        $entrance_code
                    );
                }
            }

            //            if (self::VERBOSE) {
            //                echo "mandaat is succesvol, order kan worden aangepast naar machtiging_goedgekeurd";
            //            }

            if (!$order->has_status('processing')) {
                $order->update_status(
                    'processing',
                    sprintf(
                        /* translators: %1$s: mandate id, %2$s: request id */
                        esc_html__('Authorization (Mandate ID %1$s, Request ID %2$s) has been obtained and approved', 'bluem'),
                        esc_attr($mandate_id),
                        esc_attr($request_id)
                    )
                );
            }

            bluem_transaction_notification_email(
                $request_id
            );

            do_action(
                'bluem_woocommerce_valid_mandate_callback',
                $user_id,
                $response
            );

            if ($redirect) {
                if (self::VERBOSE) {
                    die();
                }
                $this->bluem_thankyou($order->get_id());
            }

            return true;
        }
        return false;
    }
}
