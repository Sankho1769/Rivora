<?php

declare(strict_types=1);

namespace Rivora\Tests\Integration;

use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class DatabaseMigrationTest extends TestCase
{
    private PDO $pdo;
    private string $token;
    private int $userId;
    private int $discussionId;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RIVORA_TEST_DB_NAME') !== 'rivora_test') {
            self::markTestSkipped('Integration tests require the isolated rivora_test database.');
        }

        $host = (string)(getenv('RIVORA_TEST_DB_HOST') ?: '127.0.0.1');
        $port = (int)(getenv('RIVORA_TEST_DB_PORT') ?: 3306);
        $user = (string)(getenv('RIVORA_TEST_DB_USER') ?: '');
        $password = (string)(getenv('RIVORA_TEST_DB_PASSWORD') ?: '');
        if ($user === '' || $password === '') {
            self::markTestSkipped('Integration database credentials are not configured.');
        }

        $this->pdo = new PDO(
            "mysql:host={$host};port={$port};dbname=rivora_test;charset=utf8mb4",
            $user,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $this->token = bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo)) {
            if (isset($this->discussionId)) {
                $this->pdo->prepare('DELETE FROM reports WHERE discussion_id = ?')->execute([$this->discussionId]);
                $this->pdo->prepare('DELETE FROM discussions WHERE id = ?')->execute([$this->discussionId]);
            }
            if (isset($this->userId)) {
                $this->pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
            }
        }

        parent::tearDown();
    }

    public function testInitialMigrationIsRecorded(): void
    {
        $statement = $this->pdo->prepare(
            'SELECT checksum FROM schema_migrations WHERE version = ?'
        );
        $statement->execute(['001']);
        $checksum = $statement->fetchColumn();

        self::assertIsString($checksum);
        self::assertSame(64, strlen($checksum));
    }

    public function testAuthVersionMigrationEnablesSessionRevocation(): void
    {
        $statement = $this->pdo->prepare(
            'SELECT checksum FROM schema_migrations WHERE version = ?'
        );
        $statement->execute(['002']);
        $checksum = $statement->fetchColumn();

        self::assertIsString($checksum);
        self::assertSame(64, strlen($checksum));
        self::assertNotFalse($this->pdo->query("SHOW COLUMNS FROM users LIKE 'auth_version'")->fetch());

        $username = 'auth_version_' . $this->token;
        $this->pdo->prepare(
            'INSERT INTO users (full_name, username, email, password_hash) VALUES (?, ?, ?, ?)'
        )->execute([
            'Rivora Auth Version User',
            $username,
            'auth-version+' . $this->token . '@example.invalid',
            password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT),
        ]);
        $this->userId = (int)$this->pdo->lastInsertId();

        $version = $this->pdo->prepare('SELECT auth_version FROM users WHERE id=?');
        $version->execute([$this->userId]);
        self::assertSame(0, (int)$version->fetchColumn());
    }

    public function testDiscussionSubmissionMigrationAddsIdempotencyKey(): void
    {
        $statement = $this->pdo->prepare(
            'SELECT checksum FROM schema_migrations WHERE version = ?'
        );
        $statement->execute(['003']);
        $checksum = $statement->fetchColumn();

        self::assertIsString($checksum);
        self::assertSame(64, strlen($checksum));
        $column = $this->pdo->query("SHOW COLUMNS FROM discussions LIKE 'submission_key'")->fetch();
        $index = $this->pdo->query(
            "SHOW INDEX FROM discussions WHERE Key_name = 'uq_discussions_user_submission'"
        )->fetch();
        self::assertNotFalse($column);
        self::assertNotFalse($index);
    }

    public function testTransactionRollbackLeavesNoUserRecord(): void
    {
        $username = 'rollback_' . $this->token;
        $this->pdo->beginTransaction();
        $this->pdo->prepare(
            'INSERT INTO users (full_name, username, email, password_hash) VALUES (?, ?, ?, ?)'
        )->execute([
            'Rivora CI Rollback User',
            $username,
            'rollback+' . $this->token . '@example.invalid',
            password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT),
        ]);
        $insideTransaction = $this->pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
        $insideTransaction->execute([$username]);
        self::assertSame(1, (int)$insideTransaction->fetchColumn());
        $this->pdo->rollBack();

        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
        $statement->execute([$username]);
        self::assertSame(0, (int)$statement->fetchColumn());
    }

    public function testCoreRecordsAreVisibleFromAnotherConnectionAndCanBeRemoved(): void
    {
        $categoryId = (int)$this->pdo->query(
            "SELECT id FROM categories WHERE slug = 'general'"
        )->fetchColumn();
        self::assertGreaterThan(0, $categoryId, 'The baseline migration should seed the general category.');

        $statement = $this->pdo->prepare(
            'INSERT INTO users (full_name, username, email, password_hash) VALUES (?, ?, ?, ?)'
        );
        $statement->execute([
            'Rivora CI User',
            'ci_' . $this->token,
            'ci+' . $this->token . '@example.invalid',
            password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT),
        ]);
        $this->userId = (int)$this->pdo->lastInsertId();

        $statement = $this->pdo->prepare(
            'INSERT INTO discussions (user_id, category_id, title, slug, content) VALUES (?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $this->userId,
            $categoryId,
            'CI migration integration ' . $this->token,
            'ci-' . $this->token,
            'Synthetic integration-test content.',
        ]);
        $this->discussionId = (int)$this->pdo->lastInsertId();

        $statement = $this->pdo->prepare(
            'INSERT INTO replies (discussion_id, user_id, content) VALUES (?, ?, ?)'
        );
        $statement->execute([$this->discussionId, $this->userId, 'Integration reply.']);
        $replyId = (int)$this->pdo->lastInsertId();

        $this->pdo->prepare(
            'INSERT INTO discussion_votes (user_id, discussion_id, vote_type) VALUES (?, ?, 1)'
        )->execute([$this->userId, $this->discussionId]);
        $this->pdo->prepare(
            'INSERT INTO bookmarks (user_id, discussion_id) VALUES (?, ?)'
        )->execute([$this->userId, $this->discussionId]);
        $this->pdo->prepare(
            'INSERT INTO reports (reporter_id, discussion_id, reason, description) VALUES (?, ?, ?, ?)'
        )->execute([$this->userId, $this->discussionId, 'other', 'Synthetic CI report.']);
        $this->pdo->prepare(
            'INSERT INTO notifications (user_id, discussion_id, type, message) VALUES (?, ?, ?, ?)'
        )->execute([$this->userId, $this->discussionId, 'reply', 'Synthetic CI notification.']);

        $reader = new PDO(
            'mysql:host=' . (string)(getenv('RIVORA_TEST_DB_HOST') ?: '127.0.0.1') .
            ';port=' . (int)(getenv('RIVORA_TEST_DB_PORT') ?: 3306) .
            ';dbname=rivora_test;charset=utf8mb4',
            (string)getenv('RIVORA_TEST_DB_USER'),
            (string)getenv('RIVORA_TEST_DB_PASSWORD'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        $persisted = $reader->prepare(
            'SELECT ' .
            '(SELECT COUNT(*) FROM users WHERE id = ?) AS users,' .
            '(SELECT COUNT(*) FROM discussions WHERE id = ?) AS discussions,' .
            '(SELECT COUNT(*) FROM replies WHERE id = ?) AS replies,' .
            '(SELECT COUNT(*) FROM discussion_votes WHERE user_id = ? AND discussion_id = ?) AS votes,' .
            '(SELECT COUNT(*) FROM bookmarks WHERE user_id = ? AND discussion_id = ?) AS bookmarks,' .
            '(SELECT COUNT(*) FROM reports WHERE reporter_id = ? AND discussion_id = ?) AS reports,' .
            '(SELECT COUNT(*) FROM notifications WHERE user_id = ? AND discussion_id = ?) AS notifications'
        );
        $persisted->execute([
            $this->userId,
            $this->discussionId,
            $replyId,
            $this->userId,
            $this->discussionId,
            $this->userId,
            $this->discussionId,
            $this->userId,
            $this->discussionId,
            $this->userId,
            $this->discussionId,
        ]);
        $counts = array_map('intval', $persisted->fetch());
        self::assertSame([
            'users' => 1,
            'discussions' => 1,
            'replies' => 1,
            'votes' => 1,
            'bookmarks' => 1,
            'reports' => 1,
            'notifications' => 1,
        ], $counts);

        $this->pdo->prepare('DELETE FROM reports WHERE reporter_id = ?')->execute([$this->userId]);
        $this->pdo->prepare('DELETE FROM discussions WHERE id = ?')->execute([$this->discussionId]);
        $this->pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);

        $remaining = $reader->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $remaining->execute(['ci+' . $this->token . '@example.invalid']);
        self::assertSame(0, (int)$remaining->fetchColumn());
    }

    public function testVoteConstraintPreventsDuplicateRecords(): void
    {
        $categoryId = (int)$this->pdo->query(
            "SELECT id FROM categories WHERE slug = 'general'"
        )->fetchColumn();
        $this->pdo->prepare(
            'INSERT INTO users (full_name, username, email, password_hash) VALUES (?, ?, ?, ?)'
        )->execute([
            'Rivora CI Vote User',
            'vote_' . $this->token,
            'vote+' . $this->token . '@example.invalid',
            password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT),
        ]);
        $this->userId = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare(
            'INSERT INTO discussions (user_id, category_id, title, slug, content) VALUES (?, ?, ?, ?, ?)'
        )->execute([
            $this->userId,
            $categoryId,
            'CI vote uniqueness ' . $this->token,
            'ci-vote-' . $this->token,
            'Synthetic vote uniqueness content.',
        ]);
        $this->discussionId = (int)$this->pdo->lastInsertId();
        $insert = $this->pdo->prepare(
            'INSERT INTO discussion_votes (user_id, discussion_id, vote_type) VALUES (?, ?, 1)'
        );
        $insert->execute([$this->userId, $this->discussionId]);

        try {
            $insert->execute([$this->userId, $this->discussionId]);
            self::fail('A second vote for the same user and discussion should violate the unique key.');
        } catch (PDOException $exception) {
            self::assertSame('23000', $exception->getCode());
        }

        $this->pdo->prepare('DELETE FROM discussions WHERE id = ?')->execute([$this->discussionId]);
        $this->pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
    }
}
