<?php

declare(strict_types=1);

namespace Unit;

use Bluem\BluemPHP\Transport\HttpTransportResponse;
use Bluem\Wordpress\Testing\BluemAcceptanceHttpTransport;
use ErrorException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BluemAcceptanceHttpTransportTest extends TestCase
{
    public function testMockPaymentStatusRequestDoesNotEmitDeprecations(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        self::assertIsString($address);

        $log = tempnam(sys_get_temp_dir(), 'bluem-mock-');
        self::assertIsString($log);
        $server = proc_open(
            [PHP_BINARY, '-S', $address, '-t', dirname(__DIR__, 2) . '/docker/mock-bluem'],
            [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
            $pipes
        );

        try {
            self::assertIsResource($server);
            fclose($pipes[0]);

            $ready = false;
            for ($attempt = 0; $attempt < 50; ++$attempt) {
                $connection = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
                if (is_resource($connection)) {
                    fclose($connection);
                    $ready = true;
                    break;
                }
                if (!proc_get_status($server)['running']) {
                    break;
                }
                usleep(100000);
            }
            self::assertTrue($ready, 'Local mock did not start: ' . file_get_contents($log));

            $transport = new BluemAcceptanceHttpTransport('http://' . $address . '/');
            $response = $this->sendWithoutDeprecations($transport);

            self::assertSame(200, $response->statusCode);
            self::assertStringContainsString('<TransactionID>ACCEPTANCEPENDING1</TransactionID>', $response->body);
            self::assertStringContainsString('<Status>Pending</Status>', $response->body);
        } finally {
            if (is_resource($server)) {
                proc_terminate($server);
                proc_close($server);
            }
            unlink($log);
        }
    }

    public function testInvalidMockEndpointStillRaisesTransportErrorWithoutDeprecation(): void
    {
        $transport = new BluemAcceptanceHttpTransport('unsupported-scheme://127.0.0.1/');

        $this->expectException(RuntimeException::class);
        $this->sendWithoutDeprecations($transport);
    }

    private function sendWithoutDeprecations(BluemAcceptanceHttpTransport $transport): HttpTransportResponse
    {
        // PHPUnit reports deprecations but need not fail on them. Make the
        // regression fail explicitly if the deprecated call returns.
        set_error_handler(
            static function (int $severity, string $message, string $file, int $line): bool {
                throw new ErrorException($message, 0, $severity, $file, $line);
            },
            E_DEPRECATED | E_USER_DEPRECATED
        );

        try {
            return $transport->send(
                'unsupported-scheme://127.0.0.1/',
                ['Content-Type: application/xml; type=PSX'],
                '<TransactionID>ACCEPTANCEPENDING1</TransactionID>'
            );
        } finally {
            restore_error_handler();
        }
    }
}
