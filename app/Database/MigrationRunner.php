<?php

declare(strict_types=1);

namespace Rivora\Database;

use PDO;
use RuntimeException;

final class MigrationRunner
{
    /** @return array{applied: list<string>, skipped: list<string>} */
    public static function run(PDO $pdo, string $databaseName, string $directory, bool $allowExistingDatabase): array
    {
        if (!in_array($databaseName, ['rivora_db', 'rivora_test'], true)) {
            throw new RuntimeException('Migration target must be rivora_db or the isolated rivora_test database.');
        }

        if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $databaseName) {
            throw new RuntimeException('Connected database does not match the requested Rivora migration target.');
        }

        $lockName = 'rivora_migrations_' . $databaseName;
        $lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
        $lock->execute([$lockName]);
        if ((int)$lock->fetchColumn() !== 1) {
            throw new RuntimeException('Could not acquire the Rivora migration lock.');
        }

        try {
            $tables = self::tableNames($pdo);
            $hasHistory = in_array('schema_migrations', $tables, true);
            $applicationTables = array_values(array_diff($tables, ['schema_migrations']));
            $historyHasAppliedRows = $hasHistory
                && (int)$pdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn() > 0;
            if ($applicationTables !== [] && !$historyHasAppliedRows && !$allowExistingDatabase) {
                throw new RuntimeException(
                    'The target contains existing tables. Set ' .
                    'RIVORA_MIGRATION_ALLOW_EXISTING_DB=1 only after a verified backup.'
                );
            }

            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS schema_migrations (' .
                'version VARCHAR(64) NOT NULL PRIMARY KEY,' .
                'name VARCHAR(190) NOT NULL,' .
                'checksum CHAR(64) NOT NULL,' .
                'applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP' .
                ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );

            $files = glob(rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*.sql') ?: [];
            sort($files, SORT_STRING);
            if ($files === []) {
                throw new RuntimeException('No SQL migrations were found.');
            }

            $applied = [];
            $skipped = [];
            foreach ($files as $file) {
                $baseName = basename($file);
                if (!preg_match('/^(\d{3,})_([a-z0-9_]+)\.sql$/', $baseName, $matches)) {
                    throw new RuntimeException('Invalid migration filename: ' . $baseName);
                }

                $version = $matches[1];
                $checksum = hash_file('sha256', $file);
                if (!is_string($checksum)) {
                    throw new RuntimeException('Could not calculate migration checksum: ' . $baseName);
                }

                $lookup = $pdo->prepare('SELECT checksum FROM schema_migrations WHERE version = ?');
                $lookup->execute([$version]);
                $existingChecksum = $lookup->fetchColumn();
                if ($existingChecksum !== false) {
                    if (!hash_equals((string)$existingChecksum, $checksum)) {
                        throw new RuntimeException('An applied migration was modified: ' . $baseName);
                    }
                    $skipped[] = $baseName;
                    continue;
                }

                $sql = file_get_contents($file);
                if ($sql === false) {
                    throw new RuntimeException('Could not read migration: ' . $baseName);
                }
                foreach (SqlStatementSplitter::split($sql) as $statement) {
                    $pdo->exec($statement);
                }

                $record = $pdo->prepare(
                    'INSERT INTO schema_migrations (version, name, checksum) VALUES (?, ?, ?)'
                );
                $record->execute([$version, $baseName, $checksum]);
                $applied[] = $baseName;
            }

            return ['applied' => $applied, 'skipped' => $skipped];
        } finally {
            $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
    }

    /** @return list<string> */
    private static function tableNames(PDO $pdo): array
    {
        $rows = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM);
        return array_map(static fn (array $row): string => (string)$row[0], $rows);
    }
}
