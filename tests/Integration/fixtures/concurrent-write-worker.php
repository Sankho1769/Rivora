<?php

declare(strict_types=1);

use Rivora\Discussions\DiscussionWrites;

require dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

[$script, $operation, $firstId, $secondId, $value, $gate, $index] = $argv;
$ready = $gate . '.' . $index;
file_put_contents($ready, 'ready', LOCK_EX);
$deadline = microtime(true) + 20;
while (!is_file($gate) && microtime(true) < $deadline) {
    usleep(10000);
}
if (!is_file($gate)) {
    fwrite(STDERR, "Concurrency barrier timed out.\n");
    exit(2);
}

$host = (string)(getenv('RIVORA_TEST_DB_HOST') ?: '127.0.0.1');
$port = (int)(getenv('RIVORA_TEST_DB_PORT') ?: 3306);
$user = (string)(getenv('RIVORA_TEST_DB_USER') ?: '');
$password = (string)(getenv('RIVORA_TEST_DB_PASSWORD') ?: '');
$pdo = new PDO(
    "mysql:host={$host};port={$port};dbname=rivora_test;charset=utf8mb4",
    $user,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);

if ($operation === 'vote') {
    $result = DiscussionWrites::setVote($pdo, (int)$firstId, (int)$secondId, (int)$value);
} elseif ($operation === 'bookmark') {
    $result = DiscussionWrites::setBookmark($pdo, (int)$firstId, (int)$secondId, $value === '1');
} elseif ($operation === 'discussion') {
    $result = DiscussionWrites::create(
        $pdo,
        (int)$firstId,
        (int)$secondId,
        'Concurrent submission ' . substr(hash('sha256', $value), 0, 12),
        'concurrent-submission-' . substr(hash('sha256', $value), 0, 16),
        'Synthetic concurrent discussion submission for isolated integration tests.',
        $value
    );
} else {
    fwrite(STDERR, "Unknown concurrent write operation.\n");
    exit(2);
}

fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR) . "\n");
