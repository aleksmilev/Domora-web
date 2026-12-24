<?php
declare(strict_types=1);

namespace App\Core;

use PDOException;

final class Migrator
{
    public function __construct(
        private Database $db,
        private string $dir,
        private Clock $clock,
    ) {
    }

    /** @return list<string> */
    public function pending(): array
    {
        $this->ensureMigrationsTable();

        $applied = $this->db->column('SELECT file FROM schema_migrations');
        $appliedMap = array_fill_keys($applied, true);

        $files = [];
        foreach (scandir($this->dir) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            if (!str_ends_with($name, '.sql')) {
                continue;
            }
            if (!is_file($this->dir . '/' . $name)) {
                continue;
            }
            if (isset($appliedMap[$name])) {
                continue;
            }
            $files[] = $name;
        }

        natsort($files);
        return array_values($files);
    }

    /** @return list<string> */
    public function migrate(): array
    {
        $applied = [];
        foreach ($this->pending() as $file) {
            $this->applyFile($file);
            $applied[] = $file;
        }
        return $applied;
    }

    private function ensureMigrationsTable(): void
    {
        $this->db->run(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                file VARCHAR(120) NOT NULL PRIMARY KEY,
                applied_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci'
        );
    }

    private function applyFile(string $file): void
    {
        $path = $this->dir . '/' . $file;
        $sql = file_get_contents($path);
        if ($sql === false) {
            throw new \RuntimeException('Cannot read migration file: ' . $file);
        }

        try {
            foreach ($this->splitStatements($sql) as $statement) {
                $this->db->run($statement);
            }
            $this->db->run(
                'INSERT INTO schema_migrations (file, applied_at) VALUES (:file, :at)',
                ['file' => $file, 'at' => $this->clock->nowDb()]
            );
        } catch (PDOException $e) {
            throw new PDOException($file . ': ' . $e->getMessage(), (int) $e->getCode(), $e);
        }
    }

    /** @return list<string> */
    private function splitStatements(string $sql): array
    {
        $lines = preg_split("/\r\n|\n|\r/", $sql) ?: [];
        $chunks = [];
        $current = [];
        foreach ($lines as $line) {
            if ($line === '-- statement') {
                $chunks[] = implode("\n", $current);
                $current = [];
                continue;
            }
            $current[] = $line;
        }
        $chunks[] = implode("\n", $current);

        $statements = [];
        foreach ($chunks as $chunk) {
            $trimmed = trim($chunk);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
        }
        return $statements;
    }
}
