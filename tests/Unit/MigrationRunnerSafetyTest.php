<?php

declare(strict_types=1);

namespace Rivora\Tests\Unit;

require_once __DIR__ . '/../../vendor/autoload.php';

use PDO;
use PHPUnit\Framework\TestCase;
use Rivora\Database\MigrationRunner;
use RuntimeException;

final class MigrationRunnerSafetyTest extends TestCase
{
    public function testRejectsUnrelatedDatabaseBeforeOpeningAConnection(): void
    {
        $pdo = new class extends PDO {
            public function __construct()
            {
            }
        };

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Migration target must be rivora_db or the isolated rivora_test database.');
        MigrationRunner::run($pdo, 'unrelated_database', __DIR__, false);
    }
}
