<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (getenv('RIVORA_CI_DATABASE_SETUP') !== '1' || getenv('RIVORA_MIGRATION_DB_NAME') !== 'rivora_test') {
    fwrite(STDERR, "This helper only runs with the explicit isolated rivora_test setup flag.\n");
    exit(2);
}

$host = (string)(getenv('RIVORA_MIGRATION_DB_HOST') ?: '127.0.0.1');
$port = (int)(getenv('RIVORA_MIGRATION_DB_PORT') ?: 3306);
$rootPassword = (string)(getenv('RIVORA_CI_ROOT_PASSWORD') ?: '');
$migrationPassword = (string)(getenv('RIVORA_MIGRATION_DB_PASSWORD') ?: '');
$applicationPassword = (string)(getenv('RIVORA_DB_PASSWORD') ?: '');
if ($rootPassword === '' || $migrationPassword === '' || $applicationPassword === '') {
    fwrite(STDERR, "CI database account setup requires temporary root, migration, and app passwords.\n");
    exit(2);
}

try {
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname=rivora_test;charset=utf8mb4",
        'root',
        $rootPassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'rivora_test') {
        throw new RuntimeException('Connected database is not the isolated rivora_test database.');
    }

    $migrationSecret = $pdo->quote($migrationPassword);
    $applicationSecret = $pdo->quote($applicationPassword);
    $pdo->exec("CREATE USER IF NOT EXISTS 'rivora_migrator'@'%' IDENTIFIED BY {$migrationSecret}");
    $pdo->exec('GRANT ALL PRIVILEGES ON rivora_test.* TO \'rivora_migrator\'@\'%\'');
    $pdo->exec("CREATE USER IF NOT EXISTS 'rivora_app'@'%' IDENTIFIED BY {$applicationSecret}");
    $pdo->exec('GRANT SELECT, INSERT, UPDATE, DELETE ON rivora_test.* TO \'rivora_app\'@\'%\'');
    fwrite(STDOUT, "Created isolated CI app and migration accounts with separate grants.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Isolated CI database setup stopped: ' . $exception->getMessage() . "\n");
    exit(1);
}
