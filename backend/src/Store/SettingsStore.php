<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Store;

use PDO;

final class SettingsStore
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function load(): Settings
    {
        $settings = new Settings();
        $known = $settings->toArray();
        $stored = [];
        foreach ($this->pdo->query('SELECT key, value FROM settings')->fetchAll() as $row) {
            if (!array_key_exists($row['key'], $known)) {
                continue;
            }
            $stored[$row['key']] = json_decode($row['value'], true);
        }
        // A value that no longer validates (e.g. a range was narrowed) falls back to the default.
        foreach ($stored as $key => $value) {
            $settings->apply([$key => $value]);
        }
        return $settings;
    }

    public function save(Settings $settings): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO settings (key, value) VALUES (:k, :v) ON CONFLICT(key) DO UPDATE SET value = excluded.value');
        foreach ($settings->toArray() as $key => $value) {
            $stmt->execute(['k' => $key, 'v' => json_encode($value)]);
        }
    }
}
