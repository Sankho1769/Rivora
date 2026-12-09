<?php

declare(strict_types=1);

namespace Rivora\Security;

final class RedirectPolicy
{
    public static function localDestination(string $path, string $baseUrl, string $fallback = 'index.php'): string
    {
        if (
            $path === ''
            || str_starts_with($path, '//')
            || str_starts_with($path, '\\\\')
            || preg_match('/[\r\n]/', $path)
            || preg_match('/^[a-z][a-z0-9+.-]*:/i', $path)
        ) {
            return $fallback;
        }

        $baseUrl = rtrim($baseUrl, '/');
        if ($baseUrl !== '' && ($path === $baseUrl || str_starts_with($path, $baseUrl . '/'))) {
            $path = substr($path, strlen($baseUrl));
        }

        return ltrim($path, '/') ?: $fallback;
    }
}
