<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tests\Fakes;

use Comparyo\AiChat\Claude\ClaudeApiException;
use Comparyo\AiChat\Claude\ClaudeClient;

/** Replays scripted responses as stream events and records every request. */
final class FakeClaudeClient implements ClaudeClient
{
    /** @var list<list<array<string, mixed>>|ClaudeApiException> */
    private array $script;
    /** @var list<array{body: array<string, mixed>, betas: list<string>}> */
    public array $requests = [];

    /** @param list<list<array<string, mixed>>|ClaudeApiException> $script */
    public function __construct(array $script)
    {
        $this->script = $script;
    }

    public function stream(array $body, callable $onEvent, array $betas = []): void
    {
        $this->requests[] = ['body' => $body, 'betas' => $betas];
        $next = array_shift($this->script);
        if ($next === null) {
            throw new \LogicException('FakeClaudeClient: no scripted response left');
        }
        if ($next instanceof ClaudeApiException) {
            throw $next;
        }
        foreach ($next as $event) {
            $onEvent($event);
        }
    }

    /**
     * Builds the stream events of one response. Blocks use a compact form:
     * ['text' => '...'], ['thinking' => '...'], ['tool' => name, 'id' => ..., 'input' => array|raw string],
     * ['fallback' => ['from' => model, 'to' => model]].
     *
     * @param list<array<string, mixed>> $blocks
     * @param array<string, mixed>|null $stopDetails
     * @return list<array<string, mixed>>
     */
    public static function response(array $blocks, string $stopReason, ?array $stopDetails = null, string $model = 'claude-opus-5-5'): array
    {
        $events = [['type' => 'message_start', 'message' => [
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => $model, 'content' => [],
            'usage' => ['input_tokens' => 100, 'output_tokens' => 1, 'cache_read_input_tokens' => 50, 'cache_creation_input_tokens' => 10],
        ]]];
        foreach ($blocks as $index => $block) {
            if (isset($block['text'])) {
                $events[] = ['type' => 'content_block_start', 'index' => $index, 'content_block' => ['type' => 'text', 'text' => '']];
                $events[] = ['type' => 'content_block_delta', 'index' => $index, 'delta' => ['type' => 'text_delta', 'text' => $block['text']]];
            } elseif (isset($block['thinking'])) {
                $events[] = ['type' => 'content_block_start', 'index' => $index, 'content_block' => ['type' => 'thinking', 'thinking' => '', 'signature' => '']];
                $events[] = ['type' => 'content_block_delta', 'index' => $index, 'delta' => ['type' => 'thinking_delta', 'thinking' => $block['thinking']]];
                $events[] = ['type' => 'content_block_delta', 'index' => $index, 'delta' => ['type' => 'signature_delta', 'signature' => 'sig-' . $index]];
            } elseif (isset($block['tool'])) {
                $events[] = ['type' => 'content_block_start', 'index' => $index, 'content_block' => ['type' => 'tool_use', 'id' => $block['id'], 'name' => $block['tool'], 'input' => new \stdClass()]];
                $json = is_string($block['input']) ? $block['input'] : json_encode($block['input']);
                $events[] = ['type' => 'content_block_delta', 'index' => $index, 'delta' => ['type' => 'input_json_delta', 'partial_json' => $json]];
            } elseif (isset($block['fallback'])) {
                $events[] = ['type' => 'content_block_start', 'index' => $index, 'content_block' => [
                    'type' => 'fallback', 'from' => ['model' => $block['fallback']['from']], 'to' => ['model' => $block['fallback']['to']],
                ]];
            }
            $events[] = ['type' => 'content_block_stop', 'index' => $index];
        }
        $events[] = ['type' => 'message_delta', 'delta' => ['stop_reason' => $stopReason, 'stop_details' => $stopDetails], 'usage' => ['output_tokens' => 20]];
        $events[] = ['type' => 'message_stop'];
        return $events;
    }
}
