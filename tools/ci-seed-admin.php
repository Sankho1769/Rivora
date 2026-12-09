<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (getenv('RIVORA_CI_SEED_ADMIN') !== '1' || getenv('RIVORA_MIGRATION_DB_NAME') !== 'rivora_test') {
    fwrite(STDERR, "This helper only seeds the explicit isolated rivora_test database.\n");
    exit(2);
}

$host = (string)(getenv('RIVORA_MIGRATION_DB_HOST') ?: '127.0.0.1');
$port = (int)(getenv('RIVORA_MIGRATION_DB_PORT') ?: 3306);
$user = (string)(getenv('RIVORA_MIGRATION_DB_USER') ?: '');
$password = (string)(getenv('RIVORA_MIGRATION_DB_PASSWORD') ?: '');
$adminPassword = (string)(getenv('RIVORA_CI_ADMIN_PASSWORD') ?: '');
if ($user !== 'rivora_migrator' || $password === '' || $adminPassword === '') {
    fwrite(STDERR, "The synthetic admin seed requires only the CI migration account and an ephemeral password.\n");
    exit(2);
}

try {
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname=rivora_test;charset=utf8mb4",
        $user,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'rivora_test') {
        throw new RuntimeException('Connected database is not the isolated rivora_test database.');
    }
    $statement = $pdo->prepare(
        'INSERT INTO users (full_name, username, email, password_hash, role) VALUES (?, ?, ?, ?, ?)'
    );
    $statement->execute([
        'Rivora CI Administrator',
        'ci_admin',
        'ci-admin@example.invalid',
        password_hash($adminPassword, PASSWORD_DEFAULT),
        'admin',
    ]);
    fwrite(STDOUT, "Seeded a synthetic administrator into isolated rivora_test.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Synthetic admin seed stopped: ' . $exception->getMessage() . "\n");
    exit(1);
}
