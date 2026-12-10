<?php

declare(strict_types=1);

namespace Rivora\Tests\Integration;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ConcurrentDiscussionWritesTest extends TestCase
{
    private PDO $pdo;
    private int $userId;
    private int $discussionId;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RIVORA_TEST_DB_NAME') !== 'rivora_test') {
            self::markTestSkipped('Concurrent writes require the isolated rivora_test database.');
        }

        $host = (string)(getenv('RIVORA_TEST_DB_HOST') ?: '127.0.0.1');
        $port = (int)(getenv('RIVORA_TEST_DB_PORT') ?: 3306);
        $user = (string)(getenv('RIVORA_TEST_DB_USER') ?: '');
        $password = (string)(getenv('RIVORA_TEST_DB_PASSWORD') ?: '');
        if ($user === '' || $password === '') {
            self::markTestSkipped('Isolated database credentials are not configured.');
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
        $this->token = bin2hex(random_bytes(6));
        $categoryId = (int)$this->pdo->query(
            "SELECT id FROM categories WHERE slug = 'general'"
        )->fetchColumn();
        self::assertGreaterThan(0, $categoryId);

        $statement = $this->pdo->prepare(
            'INSERT INTO users (full_name, username, email, password_hash) VALUES (?, ?, ?, ?)'
        );
        $statement->execute([
            'Concurrent Write Test',
            'cw_' . $this->token,
            'cw+' . $this->token . '@example.invalid',
            password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
        ]);
        $this->userId = (int)$this->pdo->lastInsertId();

        $statement = $this->pdo->prepare(
            'INSERT INTO discussions (user_id, category_id, title, slug, content) VALUES (?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $this->userId,
            $categoryId,
            'Concurrent target ' . $this->token,
            'cw-target-' . $this->token,
            'Synthetic target discussion for isolated concurrency tests.',
        ]);
        $this->discussionId = (int)$this->pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo, $this->userId)) {
            $this->pdo->prepare('DELETE FROM discussions WHERE user_id = ?')->execute([$this->userId]);
            $this->pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
        }

        parent::tearDown();
    }

    public function testConcurrentRetriesCreateSingleVoteBookmarkAndDiscussion(): void
    {
        $workers = 12;
        $this->runWorkers('vote', $workers, (string)$this->userId, (string)$this->discussionId, '1');
        $votes = $this->pdo->prepare(
            'SELECT COUNT(*) AS records, MAX(vote_type) AS vote_type FROM discussion_votes ' .
            'WHERE user_id = ? AND discussion_id = ?'
        );
        $votes->execute([$this->userId, $this->discussionId]);
        self::assertSame(['records' => 1, 'vote_type' => 1], array_map('intval', $votes->fetch()));

        $this->runWorkers('bookmark', $workers, (string)$this->userId, (string)$this->discussionId, '1');
        $bookmarks = $this->pdo->prepare(
            'SELECT COUNT(*) FROM bookmarks WHERE user_id = ? AND discussion_id = ?'
        );
        $bookmarks->execute([$this->userId, $this->discussionId]);
        self::assertSame(1, (int)$bookmarks->fetchColumn());

        $submissionToken = bin2hex(random_bytes(32));
        $this->runWorkers(
            'discussion',
            $workers,
            (string)$this->userId,
            (string)$this->pdo->query("SELECT id FROM categories WHERE slug = 'general'")->fetchColumn(),
            $submissionToken
        );
        $discussion = $this->pdo->prepare(
            'SELECT COUNT(*) AS records, MIN(id) AS discussion_id FROM discussions ' .
            'WHERE user_id = ? AND submission_key = ?'
        );
        $discussion->execute([$this->userId, hash('sha256', $submissionToken)]);
        $result = array_map('intval', $discussion->fetch());
        self::assertSame(1, $result['records']);
        self::assertGreaterThan(0, $result['discussion_id']);
    }

    private function runWorkers(string $operation, int $count, string $firstId, string $secondId, string $value): void
    {
        $gate = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'rivora-write-' . bin2hex(random_bytes(8)) . '.ready';
        $workerPath = __DIR__ . DIRECTORY_SEPARATOR . 'fixtures' . DIRECTORY_SEPARATOR . 'concurrent-write-worker.php';
        $environment = getenv();
        if (!is_array($environment)) {
            throw new RuntimeException('Could not read the test process environment.');
        }
        $processes = [];

        try {
            for ($index = 0; $index < $count; $index++) {
                $pipes = [];
                $process = proc_open(
                    [PHP_BINARY, $workerPath, $operation, $firstId, $secondId, $value, $gate, (string)$index],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes,
                    null,
                    $environment
                );
                if (!is_resource($process)) {
                    throw new RuntimeException('Could not start a concurrent integration worker.');
                }
                fclose($pipes[0]);
                $processes[] = ['process' => $process, 'pipes' => $pipes, 'index' => $index];
            }

            $deadline = microtime(true) + 15;
            do {
                $ready = 0;
                foreach ($processes as $worker) {
                    if (is_file($gate . '.' . $worker['index'])) {
                        $ready++;
                    }
                }
                if ($ready === $count || microtime(true) >= $deadline) {
                    break;
                }
                usleep(10000);
            } while (true);

            if ($ready !== $count) {
                throw new RuntimeException("Only {$ready} of {$count} workers reached the concurrency barrier.");
            }
            file_put_contents($gate, 'go', LOCK_EX);

            foreach ($processes as $worker) {
                $stdout = stream_get_contents($worker['pipes'][1]);
                $stderr = stream_get_contents($worker['pipes'][2]);
                fclose($worker['pipes'][1]);
                fclose($worker['pipes'][2]);
                $exitCode = proc_close($worker['process']);
                self::assertSame(0, $exitCode, 'Concurrent worker failed: ' . trim((string)$stderr));
                self::assertNotSame('', trim((string)$stdout), 'Concurrent worker returned no result.');
            }
        } finally {
            if (!is_file($gate)) {
                file_put_contents($gate, 'stop', LOCK_EX);
            }
            foreach ($processes as $worker) {
                foreach ([1, 2] as $pipeIndex) {
                    if (isset($worker['pipes'][$pipeIndex]) && is_resource($worker['pipes'][$pipeIndex])) {
                        fclose($worker['pipes'][$pipeIndex]);
                    }
                }
                if (is_resource($worker['process'])) {
                    proc_terminate($worker['process']);
                    proc_close($worker['process']);
                }
                @unlink($gate . '.' . $worker['index']);
            }
            @unlink($gate);
        }
    }
}
