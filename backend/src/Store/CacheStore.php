<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Store;

use PDO;

final class CacheStore
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * @template T
     * @param callable(): T $compute
     * @return T
     */
    public function remember(string $key, int $ttlSeconds, callable $compute)
    {
        $stmt = $this->pdo->prepare('SELECT value FROM cache WHERE key = :k AND expires_at > :now');
        $stmt->execute(['k' => $key, 'now' => time()]);
        $value = $stmt->fetchColumn();
        if ($value !== false) {
            return unserialize((string) $value, ['allowed_classes' => false]);
        }
        $result = $compute();
        $this->pdo->prepare('INSERT INTO cache (key, value, expires_at) VALUES (:k, :v, :e) ON CONFLICT(key) DO UPDATE SET value = excluded.value, expires_at = excluded.expires_at')
            ->execute(['k' => $key, 'v' => serialize($result), 'e' => time() + $ttlSeconds]);
        return $result;
    }

    public function clear(): void
    {
        $this->pdo->exec('DELETE FROM cache');
    }
}
