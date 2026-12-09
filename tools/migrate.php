<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';

use Rivora\Database\MigrationRunner;

$databaseName = (string)(getenv('RIVORA_MIGRATION_DB_NAME') ?: '');
$user = (string)(getenv('RIVORA_MIGRATION_DB_USER') ?: '');
$password = (string)(getenv('RIVORA_MIGRATION_DB_PASSWORD') ?: '');
$host = (string)(getenv('RIVORA_MIGRATION_DB_HOST') ?: '127.0.0.1');
$port = (int)(getenv('RIVORA_MIGRATION_DB_PORT') ?: 3306);

if (!in_array($databaseName, ['rivora_db', 'rivora_test'], true)) {
    fwrite(STDERR, "Set RIVORA_MIGRATION_DB_NAME to rivora_db or the isolated rivora_test database.\n");
    exit(2);
}
if ($user === '' || $password === '') {
    fwrite(STDERR, "Set the separate RIVORA_MIGRATION_DB_USER and RIVORA_MIGRATION_DB_PASSWORD credentials.\n");
    exit(2);
}
if ($user === 'rivora_app') {
    fwrite(STDERR, "The least-privileged rivora_app account must not run schema migrations.\n");
    exit(2);
}

try {
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$databaseName};charset=utf8mb4",
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    $result = MigrationRunner::run(
        $pdo,
        $databaseName,
        dirname(__DIR__) . '/database/migrations',
        getenv('RIVORA_MIGRATION_ALLOW_EXISTING_DB') === '1'
    );
    foreach ($result['applied'] as $migration) {
        fwrite(STDOUT, 'Applied: ' . $migration . "\n");
    }
    foreach ($result['skipped'] as $migration) {
        fwrite(STDOUT, 'Already applied: ' . $migration . "\n");
    }
    if ($result['applied'] === [] && $result['skipped'] === []) {
        fwrite(STDOUT, "No migrations were available.\n");
    }
} catch (Throwable $exception) {
    fwrite(STDERR, 'Migration stopped safely: ' . $exception->getMessage() . "\n");
    exit(1);
}
