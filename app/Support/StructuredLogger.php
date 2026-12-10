<?php

declare(strict_types=1);

namespace Rivora\Support;

use Throwable;

final class StructuredLogger
{
    /**
     * @param array<string, mixed> $context
     */
    public static function write(string $level, string $event, array $context = []): void
    {
        $record = self::record($level, $event, $context);
        $encoded = json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        error_log($encoded !== false ? $encoded : '{"level":"error","event":"logger.encoding_failed"}');
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public static function record(string $level, string $event, array $context = []): array
    {
        $safeLevel = in_array($level, ['debug', 'info', 'notice', 'warning', 'error'], true) ? $level : 'error';
        $safeEvent = preg_match('/\A[a-zA-Z0-9_.-]{1,80}\z/', $event) === 1 ? $event : 'application.event';
        $safeContext = [];

        foreach (['status', 'duration_ms', 'method', 'exception_type', 'sqlstate'] as $key) {
            if (!array_key_exists($key, $context)) {
                continue;
            }

            $value = $context[$key];
            if ($key === 'status' && is_int($value) && $value >= 100 && $value <= 599) {
                $safeContext[$key] = $value;
            } elseif (
                $key === 'duration_ms'
                && (is_int($value) || is_float($value))
                && is_finite((float)$value)
                && $value >= 0
            ) {
                $safeContext[$key] = round((float)$value, 2);
            } elseif ($key === 'method' && is_string($value) && preg_match('/\A[A-Z]{1,10}\z/', $value) === 1) {
                $safeContext[$key] = $value;
            } elseif (
                $key === 'exception_type'
                && is_string($value)
                && preg_match('/\A[A-Za-z_\\\\][A-Za-z0-9_\\\\]{0,119}\z/', $value) === 1
            ) {
                $safeContext[$key] = $value;
            } elseif ($key === 'sqlstate' && is_string($value) && preg_match('/\A[A-Z0-9]{5}\z/', $value) === 1) {
                $safeContext[$key] = $value;
            }
        }

        $requestId = $GLOBALS['rivora_request_id'] ?? null;
        $record = [
            'timestamp_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'level' => $safeLevel,
            'event' => $safeEvent,
            'context' => $safeContext,
        ];
        if (is_string($requestId) && preg_match('/\A[a-f0-9]{32}\z/', $requestId) === 1) {
            $record['request_id'] = $requestId;
        }

        return $record;
    }

    /**
     * @return array{exception_type: string, sqlstate?: string}
     */
    public static function exceptionContext(Throwable $exception): array
    {
        $context = ['exception_type' => get_class($exception)];
        if ($exception instanceof \PDOException) {
            $sqlState = $exception->errorInfo[0] ?? $exception->getCode();
            if (is_string($sqlState) && preg_match('/\A[A-Z0-9]{5}\z/', $sqlState) === 1) {
                $context['sqlstate'] = $sqlState;
            }
        }

        return $context;
    }
}
