<?php

declare(strict_types=1);

namespace Rivora\Tests\Unit;

require_once __DIR__ . '/../../vendor/autoload.php';

use PHPUnit\Framework\TestCase;
use Rivora\Auth\PasswordResetMailer;

final class PasswordResetMailerTest extends TestCase
{
    public function testSendsPlainTextResetInstructionsThroughConfiguredTransport(): void
    {
        $sent = null;
        $mailer = new PasswordResetMailer(
            'no-reply@example.test',
            'Rivora',
            static function (string $to, string $subject, string $body, string $headers) use (&$sent): bool {
                $sent = [$to, $subject, $body, $headers];
                return true;
            }
        );

        self::assertTrue($mailer->isConfigured());
        self::assertTrue($mailer->send('member@example.test', 'https://rivora.example.test/reset?token=abc'));
        self::assertSame('member@example.test', $sent[0]);
        self::assertSame('Reset your Rivora password', $sent[1]);
        self::assertStringContainsString('https://rivora.example.test/reset?token=abc', $sent[2]);
        self::assertStringContainsString('From: Rivora <no-reply@example.test>', $sent[3]);
        self::assertStringContainsString('Content-Type: text/plain; charset=UTF-8', $sent[3]);
    }

    public function testRejectsInvalidRecipientsAndNonHttpResetUrls(): void
    {
        $calls = 0;
        $mailer = new PasswordResetMailer(
            'no-reply@example.test',
            'Rivora',
            static function () use (&$calls): bool {
                $calls++;
                return true;
            }
        );

        self::assertFalse($mailer->send('not-an-email', 'https://rivora.example.test/reset'));
        self::assertFalse($mailer->send('member@example.test', 'javascript:alert(1)'));
        self::assertSame(0, $calls);
    }

    public function testMissingSenderConfigurationDisablesDelivery(): void
    {
        $mailer = new PasswordResetMailer('');

        self::assertFalse($mailer->isConfigured());
        self::assertFalse($mailer->send('member@example.test', 'https://rivora.example.test/reset'));
    }

    public function testConfiguredDisplayNameCannotInjectAdditionalHeaders(): void
    {
        $headers = '';
        $mailer = new PasswordResetMailer(
            'no-reply@example.test',
            "Rivora\r\nBcc: attacker@example.test",
            static function (string $to, string $subject, string $body, string $messageHeaders) use (&$headers): bool {
                $headers = $messageHeaders;
                return true;
            }
        );

        self::assertTrue($mailer->send('member@example.test', 'https://rivora.example.test/reset'));
        self::assertStringNotContainsString("\r\nBcc:", $headers);
    }
}
