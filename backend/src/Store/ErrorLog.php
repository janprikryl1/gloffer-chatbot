<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Store;

use PDO;

final class ErrorLog
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function record(string $source, string $message): void
    {
        error_log("[gloffer-chatbot] $source: $message");
        try {
            $this->pdo->prepare('INSERT INTO app_errors (created_at, source, message) VALUES (:t, :s, :m)')
                ->execute(['t' => Database::now(), 's' => $source, 'm' => mb_substr($message, 0, 2000)]);
            $this->pdo->exec('DELETE FROM app_errors WHERE id <= (SELECT MAX(id) - 500 FROM app_errors)');
        } catch (\Throwable $e) {
            error_log('[gloffer-chatbot] error log unavailable: ' . $e->getMessage());
        }
    }

    /** @return array{created_at: string, source: string, message: string}|null */
    public function last(): ?array
    {
        $row = $this->pdo->query('SELECT created_at, source, message FROM app_errors ORDER BY id DESC LIMIT 1')->fetch();
        return $row === false ? null : $row;
    }
}
