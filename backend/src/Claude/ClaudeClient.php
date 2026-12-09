<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Claude;

interface ClaudeClient
{
    /**
     * @param array<string, mixed> $body request body in wire format; `stream: true` is added by the implementation
     * @param callable(array<string, mixed>): void $onEvent called with every decoded SSE event, in order
     * @param list<string> $betas values of the anthropic-beta header
     * @throws ClaudeApiException
     */
    public function stream(array $body, callable $onEvent, array $betas = []): void;
}
