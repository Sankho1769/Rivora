<?php

declare(strict_types=1);

namespace Rivora\Tests\Integration;

use PHPUnit\Framework\TestCase;

final class HealthEndpointTest extends TestCase
{
    public function testReadinessReportsDatabaseFailureAndRecoverySafely(): void
    {
        if (getenv('RIVORA_TEST_DB_NAME') !== 'rivora_test') {
            self::markTestSkipped('Health integration tests require the isolated rivora_test database.');
        }

        $databaseVariables = [
            'RIVORA_DB_HOST',
            'RIVORA_DB_PORT',
            'RIVORA_DB_NAME',
            'RIVORA_DB_USER',
            'RIVORA_DB_PASSWORD',
        ];
        $originalEnvironment = [];
        foreach ($databaseVariables as $name) {
            $originalEnvironment[$name] = getenv($name);
        }

        $logPath = tempnam(sys_get_temp_dir(), 'rivora-health-');
        if ($logPath === false) {
            self::fail('Could not create an isolated health-test log.');
        }
        $originalErrorLog = ini_get('error_log');
        ini_set('error_log', $logPath);
        $_SERVER['REQUEST_METHOD'] = 'GET';

        try {
            $healthyPort = (string)(getenv('RIVORA_DB_PORT') ?: '3306');
            putenv('RIVORA_DB_PORT=1');
            $unavailable = $this->requestHealth();
            self::assertSame(503, $unavailable['http_status']);
            self::assertSame('unavailable', $unavailable['body']['status']);
            self::assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $unavailable['body']['request_id']);

            putenv('RIVORA_DB_PORT=' . $healthyPort);
            $recovered = $this->requestHealth();
            self::assertSame(200, $recovered['http_status']);
            self::assertSame('ok', $recovered['body']['status']);
            self::assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $recovered['body']['request_id']);

            $logs = file_get_contents($logPath) ?: '';
            self::assertStringContainsString('"event":"database.connection_failed"', $logs);
            self::assertStringContainsString('"event":"database.health_check_failed"', $logs);
            self::assertStringNotContainsString('C:\\xampp\\', $logs);
            $password = (string)(getenv('RIVORA_DB_PASSWORD') ?: '');
            if ($password !== '') {
                self::assertFalse(
                    str_contains($logs, $password),
                    'Health logs must not contain the database password.'
                );
            }
        } finally {
            foreach ($originalEnvironment as $name => $value) {
                putenv($value === false ? $name : $name . '=' . $value);
            }
            if ($originalErrorLog !== false) {
                ini_set('error_log', $originalErrorLog);
            }
            unset($_SERVER['REQUEST_METHOD']);
            unlink($logPath);
        }
    }

    /**
     * @return array{http_status: int|false, body: array<string, mixed>}
     */
    private function requestHealth(): array
    {
        ob_start();
        include __DIR__ . '/../../health.php';
        $body = json_decode((string)ob_get_clean(), true);

        return [
            'http_status' => http_response_code(),
            'body' => is_array($body) ? $body : [],
        ];
    }
}
