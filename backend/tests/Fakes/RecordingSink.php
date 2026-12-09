<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tests\Fakes;

use Comparyo\AiChat\Chat\ChatEventSink;

final class RecordingSink implements ChatEventSink
{
    /** @var list<array{event: string, data: array<string, mixed>}> */
    public array $events = [];

    public function send(string $event, array $data): void
    {
        $this->events[] = ['event' => $event, 'data' => $data];
    }

    /** @return list<array<string, mixed>> */
    public function of(string $event): array
    {
        return array_values(array_map(
            static fn (array $e): array => $e['data'],
            array_filter($this->events, static fn (array $e): bool => $e['event'] === $event)
        ));
    }

    public function text(): string
    {
        return implode('', array_column($this->of('delta'), 'text'));
    }
}
