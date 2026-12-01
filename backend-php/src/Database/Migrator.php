<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;

final class Migrator
{
    public function __construct(private readonly PDO $pdo, private readonly string $directory)
    {
    }

    public function run(): array
    {
        $lock = $this->pdo->prepare('SELECT GET_LOCK(:name, 10)');
        $database = (string) $this->pdo->query('SELECT DATABASE()')->fetchColumn();
        $lockName = 'goqii_migrate_' . substr(hash('sha256', $database), 0, 48);
        $lock->execute(['name' => $lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('Could not acquire migration lock.');
        }
        try {
            return $this->apply();
        } finally {
            $release = $this->pdo->prepare('SELECT RELEASE_LOCK(:name)');
            $release->execute(['name' => $lockName]);
        }
    }

    private function apply(): array
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
            version VARCHAR(191) NOT NULL PRIMARY KEY,
            checksum CHAR(64) NOT NULL,
            applied_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $applied = $this->pdo->query('SELECT version, checksum FROM schema_migrations')->fetchAll(PDO::FETCH_KEY_PAIR);
        $files = glob($this->directory . '/*.sql') ?: [];
        sort($files, SORT_STRING);
        $completed = [];
        foreach ($files as $file) {
            $version = basename($file);
            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new RuntimeException('Cannot read migration: ' . $version);
            }
            $checksum = hash('sha256', $sql);
            if (isset($applied[$version])) {
                if (!hash_equals($applied[$version], $checksum)) {
                    throw new RuntimeException('Applied migration was modified: ' . $version);
                }
                continue;
            }
            // Each file is one DDL statement. MySQL DDL implicitly commits.
            $this->pdo->exec($sql);
            $insert = $this->pdo->prepare('INSERT INTO schema_migrations (version, checksum) VALUES (?, ?)');
            $insert->execute([$version, $checksum]);
            $completed[] = $version;
        }
        return $completed;
    }
}
