<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Store;

use PDO;

final class ConversationStore
{
    private const TIMEZONE = 'Europe/Prague';

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function resolve(?string $conversationId): string
    {
        if ($conversationId !== null && preg_match('/^[a-f0-9]{32}$/', $conversationId)) {
            $stmt = $this->pdo->prepare('SELECT 1 FROM conversations WHERE id = :id');
            $stmt->execute(['id' => $conversationId]);
            if ($stmt->fetchColumn() !== false) {
                return $conversationId;
            }
        }
        $id = bin2hex(random_bytes(16));
        $now = Database::now();
        $this->pdo->prepare('INSERT INTO conversations (id, created_at, updated_at) VALUES (:id, :c, :u)')
            ->execute(['id' => $id, 'c' => $now, 'u' => $now]);
        return $id;
    }

    /** @return list<array{role: string, content: string}> last $limit messages, oldest first */
    public function history(string $conversationId, int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT role, content FROM messages WHERE conversation_id = :c ORDER BY id DESC LIMIT :l');
        $stmt->bindValue(':c', $conversationId);
        $stmt->bindValue(':l', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return array_reverse($stmt->fetchAll());
    }

    public function addUserMessage(string $conversationId, string $content): void
    {
        $this->insert($conversationId, ['role' => 'user', 'content' => $content]);
    }

    /** @param array<string, mixed> $record keys of the messages table */
    public function addAssistantMessage(string $conversationId, string $content, array $record): void
    {
        foreach (['stop_details', 'tool_calls', 'fallback'] as $jsonColumn) {
            if (isset($record[$jsonColumn]) && !is_string($record[$jsonColumn])) {
                $record[$jsonColumn] = json_encode($record[$jsonColumn], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
            }
        }
        $this->insert($conversationId, ['role' => 'assistant', 'content' => $content] + $record);
    }

    /** @param array<string, mixed> $row */
    private function insert(string $conversationId, array $row): void
    {
        $allowed = ['role', 'content', 'model', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_creation_tokens',
            'cost', 'latency_ms', 'stop_reason', 'stop_details', 'thinking', 'tool_calls', 'tool_rounds', 'fallback', 'error'];
        $row = array_intersect_key($row, array_flip($allowed));
        $row['conversation_id'] = $conversationId;
        $row['created_at'] = Database::now();
        $columns = array_keys($row);
        $sql = sprintf('INSERT INTO messages (%s) VALUES (:%s)', implode(', ', $columns), implode(', :', $columns));
        $this->pdo->prepare($sql)->execute($row);
        $this->pdo->prepare('UPDATE conversations SET updated_at = :u WHERE id = :id')
            ->execute(['u' => $row['created_at'], 'id' => $conversationId]);
    }

    public function userMessagesToday(): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM messages WHERE role = 'user' AND created_at >= :since");
        $stmt->execute(['since' => self::startOfTodayUtc()]);
        return (int) $stmt->fetchColumn();
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM conversations')->fetchColumn();
    }

    /** @return list<array<string, mixed>> */
    public function list(int $limit, int $offset): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT c.id, c.created_at, c.updated_at,
                (SELECT content FROM messages m WHERE m.conversation_id = c.id AND m.role = 'user' ORDER BY m.id LIMIT 1) AS first_question,
                COUNT(m.id) AS message_count,
                COALESCE(SUM(m.input_tokens), 0) AS input_tokens,
                COALESCE(SUM(m.output_tokens), 0) AS output_tokens,
                COALESCE(SUM(m.cache_read_tokens), 0) AS cache_read_tokens,
                COALESCE(SUM(m.cache_creation_tokens), 0) AS cache_creation_tokens,
                COALESCE(SUM(m.cost), 0) AS cost,
                SUM(CASE WHEN m.error IS NOT NULL THEN 1 ELSE 0 END) AS errors,
                MAX(m.model) AS model
            FROM conversations c
            LEFT JOIN messages m ON m.conversation_id = c.id
            GROUP BY c.id
            ORDER BY c.updated_at DESC
            LIMIT :l OFFSET :o
            SQL);
        $stmt->bindValue(':l', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':o', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return array_map(static function (array $row): array {
            foreach (['message_count', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_creation_tokens', 'errors'] as $key) {
                $row[$key] = (int) $row[$key];
            }
            $row['cost'] = (float) $row['cost'];
            $row['first_question'] = $row['first_question'] === null ? null : mb_substr($row['first_question'], 0, 200);
            return $row;
        }, $stmt->fetchAll());
    }

    /** @return array<string, mixed>|null */
    public function detail(string $conversationId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, created_at, updated_at FROM conversations WHERE id = :id');
        $stmt->execute(['id' => $conversationId]);
        $conversation = $stmt->fetch();
        if ($conversation === false) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM messages WHERE conversation_id = :id ORDER BY id');
        $stmt->execute(['id' => $conversationId]);
        $conversation['messages'] = array_map(static function (array $row): array {
            unset($row['conversation_id']);
            foreach (['id', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_creation_tokens', 'latency_ms', 'tool_rounds'] as $key) {
                $row[$key] = $row[$key] === null ? null : (int) $row[$key];
            }
            $row['cost'] = $row['cost'] === null ? null : (float) $row['cost'];
            foreach (['stop_details', 'tool_calls', 'fallback'] as $key) {
                $row[$key] = $row[$key] === null ? null : json_decode($row[$key], true);
            }
            return $row;
        }, $stmt->fetchAll());
        return $conversation;
    }

    public function delete(string $conversationId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM conversations WHERE id = :id');
        $stmt->execute(['id' => $conversationId]);
        return $stmt->rowCount() > 0;
    }

    public function deleteAll(): int
    {
        $this->pdo->exec('DELETE FROM messages');
        return (int) $this->pdo->exec('DELETE FROM conversations');
    }

    /** @return array<string, mixed> */
    public function usage(int $days): array
    {
        $since = (new \DateTimeImmutable('today -' . ($days - 1) . ' days', new \DateTimeZone(self::TIMEZONE)))
            ->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        $stmt = $this->pdo->prepare("SELECT created_at, role, input_tokens, output_tokens, cache_read_tokens, cache_creation_tokens, cost FROM messages WHERE created_at >= :s");
        $stmt->execute(['s' => $since]);

        $zone = new \DateTimeZone(self::TIMEZONE);
        $daily = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = (new \DateTimeImmutable("today -$i days", $zone))->format('Y-m-d');
            $daily[$day] = ['day' => $day, 'questions' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'cache_read_tokens' => 0, 'cache_creation_tokens' => 0, 'cost' => 0.0];
        }
        foreach ($stmt->fetchAll() as $row) {
            $day = (new \DateTimeImmutable($row['created_at']))->setTimezone($zone)->format('Y-m-d');
            if (!isset($daily[$day])) {
                continue;
            }
            if ($row['role'] === 'user') {
                $daily[$day]['questions']++;
                continue;
            }
            foreach (['input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_creation_tokens'] as $key) {
                $daily[$day][$key] += (int) $row[$key];
            }
            $daily[$day]['cost'] += (float) $row['cost'];
        }

        $totals = ['questions' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'cache_read_tokens' => 0, 'cache_creation_tokens' => 0, 'cost' => 0.0];
        foreach ($daily as $day) {
            foreach ($totals as $key => $_) {
                $totals[$key] += $day[$key];
            }
        }
        $inputAll = $totals['input_tokens'] + $totals['cache_read_tokens'] + $totals['cache_creation_tokens'];
        $totals['cache_share'] = $inputAll > 0 ? $totals['cache_read_tokens'] / $inputAll : 0.0;
        $today = end($daily) ?: null;

        return ['days' => $days, 'totals' => $totals, 'today' => $today, 'daily' => array_values($daily)];
    }

    private static function startOfTodayUtc(): string
    {
        return (new \DateTimeImmutable('today', new \DateTimeZone(self::TIMEZONE)))
            ->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
