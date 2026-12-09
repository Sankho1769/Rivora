<?php

declare(strict_types=1);

namespace Rivora\Tests\Unit;

require_once __DIR__ . '/../../vendor/autoload.php';

use PHPUnit\Framework\TestCase;
use Rivora\Security\SessionPolicy;

final class SessionPolicyTest extends TestCase
{
    public function testSessionRemainsActiveWithinBothLimits(): void
    {
        self::assertFalse(SessionPolicy::isExpired([
            'last_activity_at' => 900,
            'authenticated_at' => 100,
        ], 1000, 1800, 28800));
    }

    public function testIdleTimeoutExpiresAnInactiveSession(): void
    {
        self::assertTrue(SessionPolicy::isExpired([
            'last_activity_at' => 100,
            'authenticated_at' => 90,
        ], 1901, 1800, 28800));
    }

    public function testAbsoluteTimeoutExpiresAnActiveSession(): void
    {
        self::assertTrue(SessionPolicy::isExpired([
            'last_activity_at' => 28700,
            'authenticated_at' => 100,
        ], 28901, 1800, 28800));
    }

    public function testGuestSessionUsesOnlyTheIdleTimeout(): void
    {
        self::assertFalse(SessionPolicy::isExpired(['last_activity_at' => 19000], 20000, 1800, 28800));
    }
}
