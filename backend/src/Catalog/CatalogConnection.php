<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Catalog;

use PDO;
use PDOException;

/**
 * The `bakalarka` database belongs to other students and shares its server
 * with other databases, while the DB user from .env has full privileges.
 * Hence: read-only session, a 5 s cap on every statement and a guard that
 * refuses anything but SELECT before it reaches the server.
 */
final class CatalogConnection
{
    public const MAX_EXECUTION_MS = 5000;
    private const MYSQL_QUERY_INTERRUPTED = 3024;

    private string $dsn;
    private string $user;
    private string $password;
    private ?PDO $pdo = null;

    public function __construct(string $dsn, string $user, string $password)
    {
        $this->dsn = $dsn;
        $this->user = $user;
        $this->password = $password;
    }

    /**
     * @param list<scalar> $params
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $params = []): array
    {
        self::assertReadOnly($sql);
        try {
            $stmt = $this->pdo()->prepare($sql);
            foreach (array_values($params) as $i => $value) {
                $stmt->bindValue($i + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === self::MYSQL_QUERY_INTERRUPTED) {
                throw new CatalogException(CatalogException::TIMEOUT, 'Catalog query exceeded max_execution_time', $e);
            }
            throw new CatalogException(CatalogException::UNAVAILABLE, 'Catalog query failed: ' . $e->getMessage(), $e);
        }
    }

    public static function assertReadOnly(string $sql): void
    {
        if (!preg_match('/^\s*SELECT\s/i', $sql) || strpos($sql, ';') !== false) {
            throw new \LogicException('Only single SELECT statements may be sent to the catalog database.');
        }
    }

    public function ping(): void
    {
        $this->select('SELECT 1');
    }

    private function pdo(): PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }
        try {
            $pdo = new PDO($this->dsn, $this->user, $this->password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            $pdo->exec('SET SESSION TRANSACTION READ ONLY');
            $pdo->exec('SET SESSION max_execution_time = ' . self::MAX_EXECUTION_MS);
        } catch (PDOException $e) {
            throw new CatalogException(CatalogException::UNAVAILABLE, 'Cannot connect to the catalog database: ' . $e->getMessage(), $e);
        }
        return $this->pdo = $pdo;
    }
}
