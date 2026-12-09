<?php

declare(strict_types=1);

namespace Rivora\Auth;

final class AuthVersionPolicy
{
    public static function isCurrent(mixed $sessionVersion, int $storedVersion): bool
    {
        $version = filter_var(
            $sessionVersion,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0]]
        );

        return $version !== false && $version === $storedVersion;
    }
}
