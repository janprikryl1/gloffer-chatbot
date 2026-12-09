<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Claude;

/**
 * Raw HTTP instead of anthropic-ai/sdk: every SDK release requires PHP >= 8.1,
 * the target hosting runs PHP 8.0.
 */
final class CurlClaudeClient implements ClaudeClient
{
    public const BASE_URL = 'https://api.anthropic.com/v1';
    public const API_VERSION = '2026-10-21';

    private string $apiKey;
    private int $timeoutSeconds;
    private int $maxRetries;
    private string $baseUrl;

    public function __construct(string $apiKey, int $timeoutSeconds = 120, int $maxRetries = 2, string $baseUrl = self::BASE_URL)
    {
        $this->apiKey = $apiKey;
        $this->timeoutSeconds = $timeoutSeconds;
        $this->maxRetries = $maxRetries;
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function stream(array $body, callable $onEvent, array $betas = []): void
    {
        $this->requireKey();
        $body['stream'] = true;
        $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $attempt = 0;
        while (true) {
            $emitted = false;
            $retryAfter = null;
            try {
                $this->attempt($payload, $betas, static function (array $event) use ($onEvent, &$emitted): void {
                    $emitted = true;
                    $onEvent($event);
                }, $retryAfter);
                return;
            } catch (ClaudeApiException $e) {
                // A retry after the first streamed event would duplicate text already shown to the user.
                if ($emitted || !$e->isRetryable() || $attempt >= $this->maxRetries) {
                    throw $e;
                }
                $attempt++;
                sleep(max(1, min(10, $retryAfter ?? (2 ** ($attempt - 1)))));
            }
        }
    }

    /**
     * @return array<string, mixed>
     * @throws ClaudeApiException
     */
    public function get(string $path): array
    {
        $this->requireKey();
        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => $this->headers([], 'application/json'),
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            throw new ClaudeApiException("cURL error: $error", null, 'connection_error');
        }
        $data = json_decode((string) $body, true);
        if ($status !== 200 || !is_array($data)) {
            $type = is_array($data) ? (string) ($data['error']['type'] ?? 'api_error') : 'api_error';
            throw new ClaudeApiException("HTTP $status: " . substr((string) $body, 0, 300), $status, $type);
        }
        return $data;
    }

    private function requireKey(): void
    {
        if ($this->apiKey === '') {
            throw new ClaudeApiException('ANTHROPIC_API_KEY is not configured', null, 'configuration_error');
        }
    }

    /**
     * @param list<string> $betas
     * @return list<string>
     */
    private function headers(array $betas, string $accept): array
    {
        $headers = [
            'content-type: application/json',
            'accept: ' . $accept,
            'x-api-key: ' . $this->apiKey,
            'anthropic-version: ' . self::API_VERSION,
        ];
        if ($betas !== []) {
            $headers[] = 'anthropic-beta: ' . implode(',', $betas);
        }
        return $headers;
    }

    /**
     * @param list<string> $betas
     * @param callable(array<string, mixed>): void $onEvent
     */
    private function attempt(string $payload, array $betas, callable $onEvent, ?int &$retryAfter): void
    {
        $retryAfter = null;
        $status = 0;
        $errorBody = '';
        $callbackError = null;
        $parser = new SseParser(static function (array $event) use ($onEvent): void {
            if (($event['type'] ?? '') === 'error') {
                $type = (string) ($event['error']['type'] ?? 'api_error');
                throw new ClaudeApiException('Stream error: ' . ($event['error']['message'] ?? $type), null, $type);
            }
            if (($event['type'] ?? '') !== 'ping') {
                $onEvent($event);
            }
        });

        $ch = curl_init($this->baseUrl . '/messages');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => $this->headers($betas, 'text/event-stream'),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $header) use (&$status, &$retryAfter): int {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $m)) {
                    $status = (int) $m[1];
                } elseif (stripos($header, 'retry-after:') === 0) {
                    $value = trim(substr($header, 12));
                    $retryAfter = is_numeric($value) ? (int) ceil((float) $value) : null;
                }
                return strlen($header);
            },
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$status, &$errorBody, &$callbackError, $parser): int {
                if ($status >= 200 && $status < 300) {
                    try {
                        $parser->feed($chunk);
                    } catch (\Throwable $e) {
                        // Returning a short count makes cURL abort the transfer with CURLE_WRITE_ERROR.
                        $callbackError = $e;
                        return 0;
                    }
                } elseif (strlen($errorBody) < 65536) {
                    $errorBody .= $chunk;
                }
                return strlen($chunk);
            },
        ]);

        $ok = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($callbackError !== null) {
            throw $callbackError;
        }
        if ($ok === false || $errno !== 0) {
            $type = $errno === CURLE_OPERATION_TIMEDOUT ? 'timeout' : 'connection_error';
            throw new ClaudeApiException("cURL error $errno: $error", null, $type);
        }
        if ($status < 200 || $status >= 300) {
            $decoded = json_decode($errorBody, true);
            $type = is_array($decoded) ? (string) ($decoded['error']['type'] ?? 'api_error') : 'api_error';
            $message = is_array($decoded) ? (string) ($decoded['error']['message'] ?? '') : substr($errorBody, 0, 500);
            throw new ClaudeApiException("HTTP $status $type: $message", $status, $type);
        }
        $parser->finish();
    }
}
