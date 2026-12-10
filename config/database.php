<?php
declare(strict_types=1);

/*
 * Optional local override: create config/local.php (ignored by git) and return
 * ['host' => ..., 'port' => ..., 'name' => ..., 'user' => ..., 'password' => ...].
 * Environment variables RIVORA_DB_HOST/PORT/NAME/USER/PASSWORD take precedence.
 */
$local = is_file(__DIR__ . '/local.php') ? require __DIR__ . '/local.php' : [];
$read = static function (string $key, string $env, mixed $default) use ($local): mixed {
    $value = getenv($env);
    return $value !== false ? $value : ($local[$key] ?? $default);
};

$host = (string)$read('host', 'RIVORA_DB_HOST', '127.0.0.1');
$port = (int)$read('port', 'RIVORA_DB_PORT', 3306);
$name = (string)$read('name', 'RIVORA_DB_NAME', 'rivora_db');
$user = (string)$read('user', 'RIVORA_DB_USER', 'rivora_app');
$password = (string)$read('password', 'RIVORA_DB_PASSWORD', '');

require_once __DIR__ . '/../app/Support/StructuredLogger.php';

try {
    return new PDO(
        "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
        ]
    );
} catch (PDOException $exception) {
    \Rivora\Support\StructuredLogger::write(
        'error',
        'database.connection_failed',
        \Rivora\Support\StructuredLogger::exceptionContext($exception)
    );
    if (defined('RIVORA_HEALTH_CHECK') && RIVORA_HEALTH_CHECK === true) {
        throw $exception;
    }
    http_response_code(503);
    if (PHP_SAPI !== 'cli') {
        header('Content-Type: text/html; charset=UTF-8');
    }
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Rivora setup</title><body style="font:16px system-ui;background:#fff8ed;color:#302719;padding:3rem;max-width:42rem;margin:auto"><h1>Rivora needs its database</h1><p>Start MySQL in XAMPP and verify the connection settings.</p><p>For a new empty database only, use <code>database/schema.sql</code>. For an existing database, follow the backup and migration guidance in the README. Do not import the legacy SQL export over existing data.</p></body></html>';
    exit;
}
