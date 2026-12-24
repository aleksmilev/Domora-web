<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use Throwable;

final class Database
{
    private ?PDO $pdo = null;
    private int $transactionDepth = 0;
    private int $queryCount = 0;

    /** @param array<string, mixed> $cfg */
    public function __construct(private array $cfg)
    {
    }

    /** Query counter for tests (Database is final, so no decorator substitute). */
    public function queryCount(): int
    {
        return $this->queryCount;
    }

    public function resetQueryCount(): void
    {
        $this->queryCount = 0;
    }

    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            $host = (string) ($this->cfg['host'] ?? 'localhost');
            $port = (int) ($this->cfg['port'] ?? 3306);
            $name = (string) ($this->cfg['name'] ?? '');
            $user = (string) ($this->cfg['user'] ?? '');
            $pass = (string) ($this->cfg['pass'] ?? '');
            $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
            $this->pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
            $this->pdo->exec("SET time_zone = '+00:00'");
            $this->pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_520_ci");
            $this->pdo->exec(
                "SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'"
            );
        }
        return $this->pdo;
    }

    /** @param array<string, mixed> $params */
    public function one(string $sql, array $params = []): ?array
    {
        $this->queryCount++;
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $params
     * @return list<array<string, mixed>>
     */
    public function all(string $sql, array $params = []): array
    {
        $this->queryCount++;
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * @param array<string, mixed> $params
     * @return list<mixed>
     */
    public function column(string $sql, array $params = []): array
    {
        $this->queryCount++;
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @param array<string, mixed> $params */
    public function scalar(string $sql, array $params = []): mixed
    {
        $this->queryCount++;
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        $value = $stmt->fetchColumn();
        return $value === false ? null : $value;
    }

    /** @param array<string, mixed> $params */
    public function run(string $sql, array $params = []): int
    {
        $this->queryCount++;
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /** @param array<string, mixed> $params */
    public function insert(string $sql, array $params = []): int
    {
        $this->queryCount++;
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        return (int) $this->pdo()->lastInsertId();
    }

    public function transaction(callable $fn): mixed
    {
        if ($this->transactionDepth === 0) {
            $this->pdo()->beginTransaction();
        }
        $this->transactionDepth++;
        try {
            $result = $fn($this);
            $this->transactionDepth--;
            if ($this->transactionDepth === 0) {
                $this->pdo()->commit();
            }
            return $result;
        } catch (Throwable $e) {
            $this->transactionDepth--;
            if ($this->transactionDepth === 0 && $this->pdo()->inTransaction()) {
                $this->pdo()->rollBack();
            }
            throw $e;
        }
    }

    /** Open an outer transaction for integration tests (rolled back in tearDown). */
    public function beginTestTransaction(): void
    {
        if ($this->transactionDepth !== 0) {
            throw new \RuntimeException('Test transaction already open.');
        }
        $this->pdo()->beginTransaction();
        $this->transactionDepth = 1;
    }

    /** Roll back the outer test transaction. */
    public function rollBackTestTransaction(): void
    {
        $this->transactionDepth = 0;
        if ($this->pdo !== null && $this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /**
     * @param list<mixed> $values
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function inList(string $prefix, array $values): array
    {
        if ($values === []) {
            throw new \InvalidArgumentException('inList values must not be empty.');
        }
        $placeholders = [];
        $params = [];
        foreach (array_values($values) as $i => $value) {
            $key = $prefix . $i;
            $placeholders[] = ':' . $key;
            $params[$key] = $value;
        }
        return ['(' . implode(',', $placeholders) . ')', $params];
    }
}
