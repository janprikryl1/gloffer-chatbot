<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Http;

final class Request
{
    public string $method;
    public string $path;
    /** @var array<string, string> */
    public array $query;
    /** @var array<string, string> lower-cased names */
    public array $headers;
    public string $body;
    public string $remoteAddr;

    /**
     * @param array<string, string> $query
     * @param array<string, string> $headers
     */
    public function __construct(string $method, string $path, array $query = [], array $headers = [], string $body = '', string $remoteAddr = '')
    {
        $this->remoteAddr = $remoteAddr;
        $this->method = strtoupper($method);
        $this->path = '/' . trim($path, '/');
        $this->query = $query;
        $this->headers = array_change_key_case($headers, CASE_LOWER);
        $this->body = $body;
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (strncmp($key, 'HTTP_', 5) === 0) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $value;
            }
        }
        if (!isset($headers['authorization']) && function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) {
                if (strcasecmp((string) $name, 'Authorization') === 0) {
                    $headers['authorization'] = (string) $value;
                }
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $query = array_map('strval', array_filter($_GET, 'is_scalar'));
        return new self((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $path, $query, $headers, (string) file_get_contents('php://input'), (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function cookie(string $name): ?string
    {
        foreach (explode(';', $this->header('cookie') ?? '') as $pair) {
            $parts = explode('=', trim($pair), 2);
            if (count($parts) === 2 && $parts[0] === $name) {
                return urldecode($parts[1]);
            }
        }
        return null;
    }

    public function clientIp(): string
    {
        return $this->header('x-real-ip') ?? $this->remoteAddr;
    }

    public function isHttps(): bool
    {
        return strtolower($this->header('x-forwarded-proto') ?? '') === 'https';
    }

    public function originUrl(): string
    {
        $scheme = $this->isHttps() ? 'https' : 'http';
        $host = $this->header('x-forwarded-host') ?? $this->header('host') ?? 'localhost';
        return $scheme . '://' . $host;
    }

    /** @return array<string, mixed>|null null when the body is not a JSON object */
    public function json(): ?array
    {
        if (trim($this->body) === '') {
            return [];
        }
        $data = json_decode($this->body, true);
        return is_array($data) ? $data : null;
    }
}
