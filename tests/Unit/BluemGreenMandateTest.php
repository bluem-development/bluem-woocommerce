<?php

namespace Unit;

use Bluem\Wordpress\Support\BluemMandateDiagnostics;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BluemGreenMandateTest extends TestCase
{
    protected function setUp(): void
    {
        require dirname(__DIR__) . '/Support/MandateCheckoutBootstrap.php';
    }

    public function testBothCheckoutsUseSdkBanksAndRejectStaleCoreSelectionForB2B(): void
    {
        $gateway = new \MandateGatewayFixture();
        $gateway->payment_fields();
        $classic = $GLOBALS['fields']['bluem_mandates_bic']['options'];
        $blocks = array_column($gateway->get_block_payment_method_data()['bics'], 'name', 'id');
        self::assertSame('', array_key_first($classic), 'A refreshed checkout must not default to ABN AMRO');
        self::assertSame(['' => 'Select a bank'] + $blocks, $classic);
        $_POST['bluem_mandates_bic'] = '';
        self::assertFalse($gateway->validate_fields());
        self::assertSame(['Please select a bank.', 'error'], $GLOBALS['mandate_notice']);
        self::assertSame('Other bank', $classic['OTHERBANK']);
        foreach (['OTHERBANK', 'BUNQNL2A', 'KNABNL2H', 'FVLBNL22', 'REVOLT21', 'NTSBDEB1', 'ABNANL2A'] as $bic) {
            self::assertArrayHasKey($bic, $classic);
            $_POST['bluem_mandates_bic'] = $bic;
            self::assertTrue($gateway->validate_fields());
            self::assertSame('success', $gateway->process_payment(12)['result']);
            $xml = end($GLOBALS['mandate_transport']->requests);
            self::assertSame($bic, (string) $xml->EMandateTransactionRequest->DebtorWallet->INCASSOMACHTIGEN->BIC);
        }

        $GLOBALS['mandate_config']->localInstrumentCode = 'B2B';
        $gateway = new \MandateGatewayFixture();
        self::assertSame(['ABNANL2A', 'INGBNL2A', 'RABONL2U'], array_column($gateway->get_block_payment_method_data()['bics'], 'id'));
        $_POST['bluem_mandates_bic'] = 'OTHERBANK';
        self::assertSame('failure', $gateway->process_payment(12)['result']);
        self::assertCount(7, $GLOBALS['mandate_transport']->requests);
    }

    public function testPortalCheckoutAndReturn(): void
    {
        $gateway = new \MandateGatewayFixture(false);
        self::assertSame([], $gateway->get_block_payment_method_data()['bics']);
        self::assertSame('https://portal.invalid/sign', $gateway->process_payment(12)['redirect']);
        $request = $GLOBALS['mandate_transport']->requests[0]->EMandateTransactionRequest;
        self::assertFalse(isset($request->DebtorWallet));
        $_GET['mandateID'] = (string) $request->MandateID;
        self::assertSame($_GET['mandateID'], $GLOBALS['order']->meta['bluem_mandateid']);
        $GLOBALS['mandate_record'] = (object) ($GLOBALS['mandate_created'] + ['id' => 1]);

        foreach (['New', 'Open', 'Pending', 'Success'] as $index => $code) {
            $GLOBALS['mandate_transport']->status = $code;
            try {
                $gateway->bluem_mandates_callback();
                self::fail('Expected prompt or redirect');
            } catch (\MandateTestStop $stop) {
                self::assertSame($code, $GLOBALS['mandate_updates'][$index]['status']);
                self::assertSame($code === 'Success' ? 'processing' : 'pending', $GLOBALS['order']->status);
            }
        }
        self::assertSame('https://shop.invalid/received', $stop->getMessage());
        self::assertSame('BUNQNL2A', (string) $GLOBALS['payload']['report']->DebtorBankID);
    }

    public function testTerminalCallbacksPersistWithoutApprovingTheOrder(): void
    {
        $gateway = new \MandateGatewayFixture(false);
        $gateway->process_payment(12);
        $_GET['mandateID'] = $GLOBALS['mandate_created']['transaction_id'];
        $GLOBALS['mandate_record'] = (object) ($GLOBALS['mandate_created'] + ['id' => 1]);
        foreach (['Cancelled' => 'cancelled', 'Expired' => 'failed', 'Failure' => 'failed'] as $code => $expected) {
            $GLOBALS['order']->status = 'pending';
            $GLOBALS['mandate_transport']->status = $code;
            try {
                $gateway->bluem_mandates_callback();
                self::fail('Expected prompt');
            } catch (\MandateTestStop $stop) {
                self::assertSame($expected, $GLOBALS['order']->status);
                self::assertSame($code, end($GLOBALS['mandate_updates'])['status']);
                self::assertArrayNotHasKey('payload', $GLOBALS);
            }
        }
    }

    public function testInvalidRedirectOrFailedInsertPreservesCart(): void
    {
        $gateway = new \MandateGatewayFixture();
        $GLOBALS['mandate_transport']->redirect = 'javascript:invalid';
        self::assertSame('failure', $gateway->process_payment(12)['result']);
        self::assertArrayNotHasKey('mandate_created', $GLOBALS);
        $GLOBALS['mandate_transport']->redirect = 'https://portal.invalid/sign';
        $GLOBALS['mandate_insert_result'] = -1;
        self::assertSame('failure', $gateway->process_payment(12)['result']);
        self::assertFalse($GLOBALS['woocommerce']->cart->empty);
        self::assertSame([], $GLOBALS['order']->meta);
    }

    public function testShortcodeUsesHostedSelectionWithRealSdk(): void
    {
        $level = ob_get_level();
        $diagnostics = new BluemMandateDiagnostics();
        try {
            bluem_mandate_shortcode_execute_request($diagnostics);
        } catch (\MandateTestStop $stop) {
            self::assertSame('https://portal.invalid/sign', $stop->getMessage());
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
        $request = $GLOBALS['mandate_transport']->requests[0]->EMandateTransactionRequest;
        self::assertFalse(isset($request->DebtorWallet));
        self::assertStringContainsString('mandate_shortcode_callback', (string) $request->MerchantReturnURL);
        $GLOBALS['mandate_record'] = (object) ($GLOBALS['mandate_created'] + ['id' => 1, 'status' => 'Open']);
        try {
            bluem_mandate_shortcode_callback_request($diagnostics);
        } catch (\MandateTestStop $stop) {
            self::assertStringContainsString('result=true', $stop->getMessage());
        }
        self::assertSame('BUNQNL2A', json_decode($GLOBALS['mandate_updates'][1]['payload'])->report->DebtorBankID);
    }

    public function testWebhookChecksLimitAndPersistsReportWithoutBrowserReturn(): void
    {
        $gateway = new \MandateGatewayFixture();
        $apply = new \ReflectionMethod($gateway, 'applyMandateWebhook');
        $order = $GLOBALS['order'];
        $record = (object) ['id' => 1];
        $status = new \SimpleXMLElement('<EMandateStatus><MandateID>41</MandateID><Status>New</Status></EMandateStatus>');
        $apply->invoke($gateway, $order, $record, $status);
        self::assertSame('pending', $order->status);
        $status->Status = 'Success';
        $status->AcceptanceReport->MaxAmount = '10.00';
        $status->AcceptanceReport->DebtorBankID = 'BUNQNL2A';
        $apply->invoke($gateway, $order, $record, $status);
        self::assertSame('pending', $order->status);
        unset($status->AcceptanceReport->MaxAmount);
        $apply->invoke($gateway, $order, $record, $status);
        self::assertSame('processing', $order->status);
        self::assertSame('BUNQNL2A', (string) $GLOBALS['payload']['report']->DebtorBankID);
        $status->Status = 'Expired';
        $apply->invoke($gateway, $order, $record, $status);
        self::assertSame('processing', $order->status);
    }
}
