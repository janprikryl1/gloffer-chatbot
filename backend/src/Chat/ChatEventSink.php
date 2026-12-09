<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Chat;

interface ChatEventSink
{
    /** @param array<string, mixed> $data */
    public function send(string $event, array $data): void;
}
