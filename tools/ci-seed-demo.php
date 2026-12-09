<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (getenv('RIVORA_CI_SEED_DEMO') !== '1' || getenv('RIVORA_MIGRATION_DB_NAME') !== 'rivora_test') {
    fwrite(STDERR, "This helper only creates synthetic fixtures in the explicitly enabled rivora_test database.\n");
    exit(2);
}

$host = (string)(getenv('RIVORA_MIGRATION_DB_HOST') ?: '127.0.0.1');
$port = (int)(getenv('RIVORA_MIGRATION_DB_PORT') ?: 3306);
$user = (string)(getenv('RIVORA_MIGRATION_DB_USER') ?: '');
$password = (string)(getenv('RIVORA_MIGRATION_DB_PASSWORD') ?: '');
if ($user !== 'rivora_migrator' || $password === '') {
    fwrite(STDERR, "Synthetic fixtures require the isolated Rivora migration account.\n");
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

    if ((int)$pdo->query("SELECT COUNT(*) FROM discussions WHERE slug LIKE 'ci-pagination-%'")->fetchColumn() !== 0) {
        throw new RuntimeException('CI pagination fixtures already exist; refusing to duplicate them.');
    }

    $pdo->beginTransaction();
    try {
        $createUser = $pdo->prepare(
            'INSERT INTO users (full_name, username, email, password_hash) VALUES (?, ?, ?, ?)'
        );
        $demoUsers = [];
        foreach ([1 => 'CI Demo Member One', 2 => 'CI Demo Member Two'] as $number => $fullName) {
            $createUser->execute([
                $fullName,
                'ci_demo_' . $number,
                'ci-demo-' . $number . '@example.invalid',
                password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
            ]);
            $demoUsers[] = (int)$pdo->lastInsertId();
        }

        $categoryRows = $pdo->query(
            "SELECT slug, id FROM categories WHERE slug IN ('general', 'learning', 'technology')"
        )->fetchAll(PDO::FETCH_KEY_PAIR);
        if (count($categoryRows) !== 3) {
            throw new RuntimeException('The three CI fixture categories are not available.');
        }

        $discussionInsert = $pdo->prepare(
            'INSERT INTO discussions (user_id, category_id, title, slug, content, created_at) ' .
            'VALUES (?, ?, ?, ?, ?, ?)'
        );
        $replyInsert = $pdo->prepare(
            'INSERT INTO replies (discussion_id, user_id, parent_reply_id, content, created_at) ' .
            'VALUES (?, ?, ?, ?, ?)'
        );
        $voteInsert = $pdo->prepare(
            'INSERT INTO discussion_votes (user_id, discussion_id, vote_type) VALUES (?, ?, ?)'
        );
        $bookmarkInsert = $pdo->prepare(
            'INSERT INTO bookmarks (user_id, discussion_id) VALUES (?, ?)'
        );

        for ($number = 1; $number <= 25; $number++) {
            $categorySlug = $number <= 13 ? 'general' : ($number <= 19 ? 'learning' : 'technology');
            $authorId = $demoUsers[($number - 1) % count($demoUsers)];
            $timestamp = gmdate('Y-m-d H:i:s', time() - ((25 - $number) * 86400));
            $discussionInsert->execute([
                $authorId,
                $categoryRows[$categorySlug],
                'CI pagination demonstration ' . sprintf('%02d', $number),
                'ci-pagination-' . sprintf('%02d', $number),
                'Synthetic CI fixture content for discussion ' . $number . '. It never enters rivora_db.',
                $timestamp,
            ]);
            $discussionId = (int)$pdo->lastInsertId();

            if ($number % 4 !== 0) {
                $replyCount = 1 + ($number % 3);
                for ($replyNumber = 1; $replyNumber <= $replyCount; $replyNumber++) {
                    $replyInsert->execute([
                        $discussionId,
                        $demoUsers[($number + $replyNumber) % count($demoUsers)],
                        null,
                        'Synthetic CI reply ' . $replyNumber . ' for fixture ' . $number . '.',
                        $timestamp,
                    ]);
                }
            }

            if ($number % 3 === 0) {
                $voteInsert->execute([$demoUsers[0], $discussionId, 1]);
            }
            if ($number % 5 === 0) {
                $voteInsert->execute([$demoUsers[1], $discussionId, -1]);
            }
            if ($number % 2 === 0) {
                $bookmarkInsert->execute([$demoUsers[0], $discussionId]);
            }
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    fwrite(STDOUT, "Created 25 synthetic CI discussions across three categories in rivora_test.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Synthetic CI fixture setup stopped: ' . $exception->getMessage() . "\n");
    exit(1);
}
