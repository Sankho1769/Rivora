<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');

$composerAutoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
} else {
    require_once __DIR__ . '/../app/Security/RedirectPolicy.php';
    require_once __DIR__ . '/../app/Security/SessionPolicy.php';
}

$https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$idleTimeout = max(300, min(7200, (int)(getenv('RIVORA_SESSION_IDLE_SECONDS') ?: 1800)));
$absoluteTimeout = max($idleTimeout, min(86400, (int)(getenv('RIVORA_SESSION_ABSOLUTE_SECONDS') ?: 28800)));
if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_secure', $https ? '1' : '0');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.gc_maxlifetime', (string)$absoluteTimeout);
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $https,
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}

$now = time();
$sessionExpired = \Rivora\Security\SessionPolicy::isExpired($_SESSION, $now, $idleTimeout, $absoluteTimeout);
if ($sessionExpired) {
    $wasAuthenticated = isset($_SESSION['user_id']);
    $_SESSION = [];
    session_regenerate_id(true);
    if ($wasAuthenticated) {
        $_SESSION['flashes'][] = ['type' => 'info', 'message' => 'Your session expired. Please sign in again.'];
    }
}
$_SESSION['last_activity_at'] = $now;

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");

$pdo = require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
