<?php

declare(strict_types=1);

namespace Rivora\Security;

final class SessionPolicy
{
    /** @param array<string, mixed> $session */
    public static function isExpired(array $session, int $now, int $idleTimeout, int $absoluteTimeout): bool
    {
        if (isset($session['last_activity_at']) && $now - (int)$session['last_activity_at'] > $idleTimeout) {
            return true;
        }

        return isset($session['authenticated_at'])
            && $now - (int)$session['authenticated_at'] > $absoluteTimeout;
    }
}
