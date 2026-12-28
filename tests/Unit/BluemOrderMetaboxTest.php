<?php

namespace Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BluemOrderMetaboxTest extends TestCase
{
    protected function setUp(): void
    {
        require dirname(__DIR__) . '/Support/OrderMetaboxBootstrap.php';
        $GLOBALS['wpdb'] = new class {
            public string $prefix = 'test_';
            public array $links = [];
            public function show_errors() {}
            public function prepare($sql, $id) { return [$sql, (int) $id]; }
            public function get_results($query): array
            {
                [$sql, $id] = $query;
                if (str_contains($sql, 'bluem_requests_links')) {
                    return $id === 42 ? $this->links : [];
                }

                return $id === 17 ? [(object) [
                    'id' => 17, 'type' => 'payments', 'payload' => '{}',
                    'description' => 'Payment', 'transaction_id' => 'tx<17>',
                    'timestamp' => '2026-12-28 12:00:00', 'status' => 'Success',
                ]] : [];
            }
        };
    }

    private function render(string $screen, object $order): string
    {
        [$title, $callback] = $GLOBALS['bluem_test_boxes'][$screen];
        self::assertSame('Bluem request(s)', $title);
        ob_start();
        try {
            $callback($order);
            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    public function testLegacyOrderShowsValidTransactionAlongsideUnavailableRequest(): void
    {
        $post = (object) ['ID' => 42];
        bluem_legacy_order_requests_metabox('shop_order', $post);
        $GLOBALS['wpdb']->links = [(object) ['request_id' => 16], (object) ['request_id' => 17]];
        $html = $this->render('shop_order', $post);
        self::assertStringContainsString('Linked request #16 could not be loaded.', $html);
        self::assertStringContainsString('tx&lt;17&gt;', $html);
    }

    public function testHposDistinguishesUnavailableRequestsFromAnEmptyOrder(): void
    {
        $order = new class {
            public function get_id(): int { return 42; }
        };
        bluem_order_requests_metabox($order);
        $screen = 'woocommerce_page_wc-orders';
        self::assertSame('No requests yet', $this->render($screen, $order));
        $GLOBALS['wpdb']->links = [(object) ['request_id' => 16]];
        $html = $this->render($screen, $order);
        self::assertStringContainsString('Linked request #16 could not be loaded.', $html);
        self::assertStringNotContainsString('No requests yet', $html);
    }
}
