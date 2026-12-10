<?php

declare(strict_types=1);

require_once __DIR__ . '/app/Support/StructuredLogger.php';

$requestId = bin2hex(random_bytes(16));
$GLOBALS['rivora_request_id'] = $requestId;
header('X-Request-ID: ' . $requestId);
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
define('RIVORA_HEALTH_CHECK', true);

try {
    $pdo = require __DIR__ . '/config/database.php';
    $pdo->query('SELECT 1');
    http_response_code(200);
    echo json_encode(['status' => 'ok', 'request_id' => $requestId], JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    \Rivora\Support\StructuredLogger::write(
        'error',
        'database.health_check_failed',
        \Rivora\Support\StructuredLogger::exceptionContext($exception)
    );
    http_response_code(503);
    echo json_encode(['status' => 'unavailable', 'request_id' => $requestId], JSON_UNESCAPED_SLASHES);
}
