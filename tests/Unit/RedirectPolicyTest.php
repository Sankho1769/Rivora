<?php

declare(strict_types=1);

namespace Rivora\Tests\Unit;

require_once __DIR__ . '/../../vendor/autoload.php';

use PHPUnit\Framework\TestCase;
use Rivora\Security\RedirectPolicy;

final class RedirectPolicyTest extends TestCase
{
    public function testAllowsLocalRelativeDestinations(): void
    {
        self::assertSame('thread.php?slug=good-question', RedirectPolicy::localDestination(
            'thread.php?slug=good-question',
            '/Rivora'
        ));
    }

    public function testRemovesTheApplicationBasePath(): void
    {
        self::assertSame('profile/index.php?u=maya', RedirectPolicy::localDestination(
            '/Rivora/profile/index.php?u=maya',
            '/Rivora'
        ));
    }

    public function testRejectsExternalAndProtocolRelativeDestinations(): void
    {
        self::assertSame('index.php', RedirectPolicy::localDestination('https://example.org', '/Rivora'));
        self::assertSame('index.php', RedirectPolicy::localDestination('//example.org/path', '/Rivora'));
        self::assertSame('index.php', RedirectPolicy::localDestination('javascript:alert(1)', '/Rivora'));
    }

    public function testRejectsHeaderInjection(): void
    {
        self::assertSame(
            'index.php',
            RedirectPolicy::localDestination("index.php\r\nLocation: https://example.org", '/Rivora')
        );
    }
}
