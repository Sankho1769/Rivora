<?php

declare(strict_types=1);

namespace Rivora\Tests\Unit;

require_once __DIR__ . '/../../vendor/autoload.php';

use PHPUnit\Framework\TestCase;
use Rivora\Auth\AuthVersionPolicy;

final class AuthVersionPolicyTest extends TestCase
{
    public function testAcceptsTheVersionCapturedAtAuthentication(): void
    {
        self::assertTrue(AuthVersionPolicy::isCurrent(3, 3));
        self::assertTrue(AuthVersionPolicy::isCurrent('3', 3));
    }

    public function testRejectsOldMissingAndMalformedSessionVersions(): void
    {
        self::assertFalse(AuthVersionPolicy::isCurrent(2, 3));
        self::assertFalse(AuthVersionPolicy::isCurrent(null, 0));
        self::assertFalse(AuthVersionPolicy::isCurrent('invalid', 0));
        self::assertFalse(AuthVersionPolicy::isCurrent(-1, 0));
    }
}
