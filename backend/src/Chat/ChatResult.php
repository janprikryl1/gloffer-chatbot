<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Chat;

final class ChatResult
{
    public string $text = '';
    public string $model = '';
    public int $toolRounds = 0;
    public ?string $stopReason = null;
    /** @var array<string, mixed>|null */
    public ?array $stopDetails = null;
    public string $thinking = '';
    /** @var list<array<string, mixed>> */
    public array $toolCalls = [];
    /** @var list<array{from: ?string, to: ?string}> */
    public array $fallbacks = [];
    public int $inputTokens = 0;
    public int $outputTokens = 0;
    public int $cacheReadTokens = 0;
    public int $cacheCreationTokens = 0;
    public int $requests = 0;

    /** @param array<string, mixed> $usage */
    public function addUsage(array $usage): void
    {
        // usage.iterations lists every attempt of a server-side fallback; top-level usage only the serving one.
        $parts = isset($usage['iterations']) && is_array($usage['iterations']) && $usage['iterations'] !== [] ? $usage['iterations'] : [$usage];
        foreach ($parts as $part) {
            $this->inputTokens += (int) ($part['input_tokens'] ?? 0);
            $this->outputTokens += (int) ($part['output_tokens'] ?? 0);
            $this->cacheReadTokens += (int) ($part['cache_read_input_tokens'] ?? 0);
            $this->cacheCreationTokens += (int) ($part['cache_creation_input_tokens'] ?? 0);
        }
    }

    /** @return array<string, int> */
    public function usage(): array
    {
        return [
            'input_tokens' => $this->inputTokens,
            'output_tokens' => $this->outputTokens,
            'cache_read_tokens' => $this->cacheReadTokens,
            'cache_creation_tokens' => $this->cacheCreationTokens,
        ];
    }
}
