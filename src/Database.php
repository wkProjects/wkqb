<?php

declare(strict_types=1);

namespace Wkqb;

use PDO;
use PDOStatement;
use Pdo\Mysql;

/**
 * Thin convenience layer over PDO. Every query goes through a prepared
 * statement, so values are never interpolated into SQL.
 */
final class Database
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, string> $env
     */
    public static function fromEnv(array $env): self
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $env['DB_HOST'] ?? 'localhost',
            (int) ($env['DB_PORT'] ?? 3306),
            $env['DB_NAME'] ?? '',
        );

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        $host = $env['DB_HOST'] ?? 'localhost';
        if (($env['DB_USE_SSL'] ?? '0') === '1' && !in_array($host, ['127.0.0.1', 'localhost'], true)) {
            $options[Mysql::ATTR_SSL_CA] = $env['DB_SSL_CA_FILE'] ?? '/etc/ssl/certs/ca-certificates.crt';
            $options[Mysql::ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }

        return new self(new PDO($dsn, $env['DB_USER'] ?? '', $env['DB_PASS'] ?? '', $options));
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * @param array<int|string, mixed> $params
     */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return $statement;
    }

    /**
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     */
    public function fetch(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<int|string, mixed> $params
     * @return list<array<mixed>> the rows as column => value
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        $rows = [];
        foreach ($this->run($sql, $params)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }
        return $rows;
    }

    /**
     * @param array<int|string, mixed> $params
     */
    public function fetchValue(string $sql, array $params = []): mixed
    {
        $value = $this->run($sql, $params)->fetchColumn();

        return $value === false ? null : $value;
    }

    /**
     * @param array<int|string, mixed> $params
     */
    public function exists(string $sql, array $params = []): bool
    {
        return $this->fetchValue($sql, $params) !== null;
    }

    /**
     * @template T
     * @param callable(self): T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $callback($this);
            $this->pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
