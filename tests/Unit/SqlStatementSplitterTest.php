<?php

declare(strict_types=1);

namespace Rivora\Tests\Unit;

require_once __DIR__ . '/../../vendor/autoload.php';

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rivora\Database\SqlStatementSplitter;

final class SqlStatementSplitterTest extends TestCase
{
    public function testSplitsStatementsWithoutBreakingQuotedSemicolonsOrComments(): void
    {
        $statements = SqlStatementSplitter::split(
            "-- heading\nCREATE TABLE `one` (value VARCHAR(40) DEFAULT 'a;b');\n" .
            "# standalone comment\nINSERT INTO `one` VALUES ('it''s; fine'); /* inline; note */ " .
            "INSERT INTO `one` VALUES ('c\\'d');"
        );

        self::assertCount(3, $statements);
        self::assertStringContainsString("'a;b'", $statements[0]);
        self::assertStringContainsString("'it''s; fine'", $statements[1]);
        self::assertStringContainsString("'c\\'d'", $statements[2]);
    }

    public function testRejectsUnterminatedQuotedValues(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SqlStatementSplitter::split("INSERT INTO sample VALUES ('unfinished);");
    }
}
