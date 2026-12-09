<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Claude;

final class SseParser
{
    private string $buffer = '';
    /** @var list<string> */
    private array $dataLines = [];
    /** @var callable(array<string, mixed>): void */
    private $onEvent;

    /** @param callable(array<string, mixed>): void $onEvent */
    public function __construct(callable $onEvent)
    {
        $this->onEvent = $onEvent;
    }

    public function feed(string $chunk): void
    {
        $this->buffer .= $chunk;
        while (($pos = strpos($this->buffer, "\n")) !== false) {
            $line = rtrim(substr($this->buffer, 0, $pos), "\r");
            $this->buffer = (string) substr($this->buffer, $pos + 1);
            $this->line($line);
        }
    }

    public function finish(): void
    {
        if ($this->buffer !== '') {
            $this->line(rtrim($this->buffer, "\r"));
            $this->buffer = '';
        }
        $this->dispatch();
    }

    private function line(string $line): void
    {
        if ($line === '') {
            $this->dispatch();
            return;
        }
        if ($line[0] === ':') {
            return;
        }
        // `event:` lines are skipped: every data payload carries its own "type".
        if (strncmp($line, 'data:', 5) === 0) {
            $this->dataLines[] = ltrim(substr($line, 5), ' ');
        }
    }

    private function dispatch(): void
    {
        if ($this->dataLines === []) {
            return;
        }
        $data = implode("\n", $this->dataLines);
        $this->dataLines = [];
        $event = json_decode($data, true);
        if (!is_array($event) || !isset($event['type'])) {
            throw new ClaudeApiException('Unparseable stream event: ' . substr($data, 0, 200), null, 'api_error');
        }
        ($this->onEvent)($event);
    }
}
