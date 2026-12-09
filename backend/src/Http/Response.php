<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Http;

final class Response
{
    public int $status;
    /** @var mixed */
    public $data;
    /** @var array<string, string> */
    public array $headers;
    /** True when the handler already wrote the body itself (SSE). */
    public bool $streamed = false;

    /**
     * @param mixed $data JSON-serialisable; null for an empty body
     * @param array<string, string> $headers
     */
    public function __construct(int $status, $data = null, array $headers = [])
    {
        $this->status = $status;
        $this->data = $data;
        $this->headers = $headers;
    }

    /** @param mixed $data */
    public static function json($data, int $status = 200): self
    {
        return new self($status, $data);
    }

    public static function error(int $status, string $message, array $extra = []): self
    {
        return new self($status, ['error' => $message] + $extra);
    }

    public static function streamed(): self
    {
        $response = new self(200);
        $response->streamed = true;
        return $response;
    }

    public function send(): void
    {
        if ($this->streamed) {
            return;
        }
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header("$name: $value");
        }
        if ($this->data === null) {
            return;
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($this->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }
}
