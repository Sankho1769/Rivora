<?php

declare(strict_types=1);

namespace Rivora\Discussions;

use InvalidArgumentException;
use PDO;
use PDOException;

final class DiscussionWrites
{
    public static function setBookmark(PDO $pdo, int $userId, int $discussionId, bool $saved): bool
    {
        if ($saved) {
            $statement = $pdo->prepare(
                'INSERT INTO bookmarks (user_id, discussion_id) VALUES (?, ?) ' .
                'ON DUPLICATE KEY UPDATE discussion_id = VALUES(discussion_id)'
            );
            $statement->execute([$userId, $discussionId]);
        } else {
            $statement = $pdo->prepare('DELETE FROM bookmarks WHERE user_id = ? AND discussion_id = ?');
            $statement->execute([$userId, $discussionId]);
        }

        $statement = $pdo->prepare('SELECT 1 FROM bookmarks WHERE user_id = ? AND discussion_id = ?');
        $statement->execute([$userId, $discussionId]);

        return $statement->fetchColumn() !== false;
    }

    public static function setVote(PDO $pdo, int $userId, int $discussionId, int $vote): int
    {
        if (!in_array($vote, [-1, 0, 1], true)) {
            throw new InvalidArgumentException('Vote must be -1, 0, or 1.');
        }

        if ($vote === 0) {
            $statement = $pdo->prepare('DELETE FROM discussion_votes WHERE user_id = ? AND discussion_id = ?');
            $statement->execute([$userId, $discussionId]);
        } else {
            $statement = $pdo->prepare(
                'INSERT INTO discussion_votes (user_id, discussion_id, vote_type) VALUES (?, ?, ?) ' .
                'ON DUPLICATE KEY UPDATE vote_type = VALUES(vote_type)'
            );
            $statement->execute([$userId, $discussionId, $vote]);
        }

        $statement = $pdo->prepare('SELECT vote_type FROM discussion_votes WHERE user_id = ? AND discussion_id = ?');
        $statement->execute([$userId, $discussionId]);
        $current = $statement->fetchColumn();

        return $current === false ? 0 : (int)$current;
    }

    /** @return array{id: int, slug: string, created: bool} */
    public static function create(
        PDO $pdo,
        int $userId,
        int $categoryId,
        string $title,
        string $slug,
        string $content,
        string $submissionToken
    ): array {
        if (!preg_match('/^[a-f0-9]{64}$/i', $submissionToken)) {
            throw new InvalidArgumentException('A valid discussion submission token is required.');
        }

        $submissionKey = hash('sha256', strtolower($submissionToken));
        try {
            $statement = $pdo->prepare(
                'INSERT INTO discussions (user_id, category_id, title, slug, content, submission_key) ' .
                'VALUES (?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([$userId, $categoryId, $title, $slug, $content, $submissionKey]);

            return ['id' => (int)$pdo->lastInsertId(), 'slug' => $slug, 'created' => true];
        } catch (PDOException $exception) {
            if ((string)$exception->getCode() !== '23000') {
                throw $exception;
            }

            $statement = $pdo->prepare(
                'SELECT id, slug FROM discussions WHERE user_id = ? AND submission_key = ? LIMIT 1'
            );
            $statement->execute([$userId, $submissionKey]);
            $existing = $statement->fetch(PDO::FETCH_ASSOC);
            if (!is_array($existing)) {
                throw $exception;
            }

            return ['id' => (int)$existing['id'], 'slug' => (string)$existing['slug'], 'created' => false];
        }
    }
}
