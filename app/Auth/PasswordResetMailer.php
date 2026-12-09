<?php

declare(strict_types=1);

namespace Rivora\Auth;

use Closure;

final class PasswordResetMailer
{
    /** @var Closure(string, string, string, string): bool */
    private Closure $transport;

    /**
     * @param callable(string, string, string, string): bool|null $transport
     */
    public function __construct(
        private readonly string $fromAddress,
        private readonly string $fromName = 'Rivora',
        ?callable $transport = null
    ) {
        $this->transport = $transport !== null
            ? Closure::fromCallable($transport)
            : static fn(string $to, string $subject, string $body, string $headers): bool =>
                mail($to, $subject, $body, $headers);
    }

    public static function fromEnvironment(): self
    {
        $fromAddress = getenv('RIVORA_MAIL_FROM');
        $fromName = getenv('RIVORA_MAIL_FROM_NAME');

        return new self(
            $fromAddress === false ? '' : trim($fromAddress),
            $fromName === false ? 'Rivora' : trim($fromName)
        );
    }

    public function isConfigured(): bool
    {
        return filter_var($this->fromAddress, FILTER_VALIDATE_EMAIL) !== false;
    }

    public function send(string $recipient, string $resetUrl): bool
    {
        $scheme = parse_url($resetUrl, PHP_URL_SCHEME);
        if (
            !$this->isConfigured()
            || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
            || filter_var($resetUrl, FILTER_VALIDATE_URL) === false
            || !in_array(strtolower((string)$scheme), ['http', 'https'], true)
        ) {
            return false;
        }

        $fromName = preg_replace('/[^A-Za-z0-9 ._-]/', '', $this->fromName) ?: 'Rivora';
        $headers = implode("\r\n", [
            "From: {$fromName} <{$this->fromAddress}>",
            "Reply-To: {$this->fromAddress}",
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
        ]);
        $body = "Someone requested a password reset for your Rivora account.\n\n"
            . "Use this link within 30 minutes to choose a new password:\n{$resetUrl}\n\n"
            . "If you did not request this, you can ignore this email.\n";

        return ($this->transport)($recipient, 'Reset your Rivora password', $body, $headers);
    }
}
