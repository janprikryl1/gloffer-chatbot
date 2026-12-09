<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Store;

use PDO;

final class McpLogStore
{
    private const KEEP = 2000;

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** @param array<string, mixed>|null $input */
    public function record(string $method, ?string $tool, ?array $input, int $durationMs, ?string $error, ?string $client, ?string $protocolVersion): void
    {
        $this->pdo->prepare(
            'INSERT INTO mcp_log (created_at, method, tool, input, duration_ms, error, client, protocol_version)
             VALUES (:t, :m, :tool, :i, :d, :e, :c, :v)'
        )->execute([
            't' => Database::now(),
            'm' => mb_substr($method, 0, 100),
            'tool' => $tool,
            'i' => $input === null ? null : mb_substr((string) json_encode($input, JSON_UNESCAPED_UNICODE), 0, 4000),
            'd' => $durationMs,
            'e' => $error === null ? null : mb_substr($error, 0, 1000),
            'c' => $client === null ? null : mb_substr($client, 0, 200),
            'v' => $protocolVersion,
        ]);
        $this->pdo->exec('DELETE FROM mcp_log WHERE id <= (SELECT MAX(id) - ' . self::KEEP . ' FROM mcp_log)');
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $limit): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM mcp_log ORDER BY id DESC LIMIT :l');
        $stmt->bindValue(':l', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $row['id'] = (int) $row['id'];
            $row['duration_ms'] = (int) $row['duration_ms'];
            $row['input'] = $row['input'] === null ? null : json_decode($row['input'], true);
            $rows[] = $row;
        }
        return $rows;
    }
}
