<?php

declare(strict_types=1);

namespace Comparyo\AiChat;

final class Config
{
    private const KEYS = ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'ANTHROPIC_API_KEY', 'APP_PASSWORD'];

    /** @var array<string, string> */
    private array $values;
    private string $backendDir;
    private string $dataDir;

    /** @param array<string, string> $values */
    public function __construct(array $values, string $backendDir, string $dataDir)
    {
        $this->values = $values;
        $this->backendDir = rtrim($backendDir, '/\\');
        $this->dataDir = rtrim($dataDir, '/\\');
    }

    /** Real environment variables (Docker env_file) win over the .env file used in local development. */
    public static function load(string $envFile, string $backendDir): self
    {
        $file = is_readable($envFile) ? self::parse((string) file_get_contents($envFile)) : [];
        $values = [];
        foreach (self::KEYS as $key) {
            $env = getenv($key);
            $values[$key] = $env !== false && $env !== '' ? $env : ($file[$key] ?? '');
        }
        // Only the container sets APP_DATA_DIR; guessing "/data" would hit an unrelated C:\data on Windows.
        $dataDir = getenv('APP_DATA_DIR') ?: dirname($backendDir) . '/data';
        return new self($values, $backendDir, $dataDir);
    }

    /** @return array<string, string> */
    public static function parse(string $content): array
    {
        $values = [];
        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $value = trim($value);
            if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && substr($value, -1) === $value[0]) {
                $value = substr($value, 1, -1);
            }
            $values[trim($key)] = $value;
        }
        return $values;
    }

    public function get(string $key): string
    {
        return $this->values[$key] ?? '';
    }

    public function apiKey(): string
    {
        return $this->get('ANTHROPIC_API_KEY');
    }

    public function appPassword(): string
    {
        return $this->get('APP_PASSWORD');
    }

    public function dbDsn(): string
    {
        return sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $this->get('DB_HOST'), $this->get('DB_PORT') ?: '3306', $this->get('DB_NAME'));
    }

    public function dbConfigured(): bool
    {
        return $this->get('DB_HOST') !== '' && $this->get('DB_NAME') !== '' && $this->get('DB_USER') !== '';
    }

    public function backendDir(): string
    {
        return $this->backendDir;
    }

    public function promptDir(): string
    {
        return $this->backendDir . '/prompts';
    }

    public function sqlitePath(): string
    {
        return $this->dataDir . '/app.sqlite';
    }
}
