<?php

declare(strict_types=1);

namespace Rivora\Tests\Unit;

require_once __DIR__ . '/../../vendor/autoload.php';

use PHPUnit\Framework\TestCase;
use Rivora\Support\StructuredLogger;

final class StructuredLoggerTest extends TestCase
{
    public function testRecordIncludesOnlyAllowlistedDiagnosticContext(): void
    {
        $GLOBALS['rivora_request_id'] = str_repeat('a', 32);

        try {
            $record = StructuredLogger::record('error', 'database.connection_failed', [
                'exception_type' => 'PDOException',
                'sqlstate' => 'HY000',
                'password' => 'never-log-this',
                'message' => 'sensitive database message',
            ]);

            self::assertSame('error', $record['level']);
            self::assertSame('database.connection_failed', $record['event']);
            self::assertSame(str_repeat('a', 32), $record['request_id']);
            self::assertSame(['exception_type' => 'PDOException', 'sqlstate' => 'HY000'], $record['context']);
            self::assertStringNotContainsString('never-log-this', json_encode($record));
            self::assertStringNotContainsString('sensitive database message', json_encode($record));
        } finally {
            unset($GLOBALS['rivora_request_id']);
        }
    }

    public function testInvalidRequestIdsAndEventNamesAreNotCopiedIntoRecords(): void
    {
        $GLOBALS['rivora_request_id'] = 'invalid-id';
        try {
            $record = StructuredLogger::record('unexpected', "bad\nevent", ['status' => 200]);

            self::assertSame('error', $record['level']);
            self::assertSame('application.event', $record['event']);
            self::assertArrayNotHasKey('request_id', $record);
            self::assertSame(['status' => 200], $record['context']);
        } finally {
            unset($GLOBALS['rivora_request_id']);
        }
    }
}
