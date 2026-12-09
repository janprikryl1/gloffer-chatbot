<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Debug;

use Comparyo\AiChat\Chat\ChatService;
use Comparyo\AiChat\Claude\ClaudeApiException;
use Comparyo\AiChat\Claude\ClaudeClient;
use Comparyo\AiChat\Claude\MessageAccumulator;
use Comparyo\AiChat\Store\Settings;

/** One tiny request with the chat's own parameters (tools, thinking, effort, fallback), so a model is known to work before it is saved. */
final class ModelTester
{
    private ClaudeClient $client;
    private ChatService $chat;

    public function __construct(ClaudeClient $client, ChatService $chat)
    {
        $this->client = $client;
        $this->chat = $chat;
    }

    /** @return array<string, mixed> */
    public function test(Settings $settings): array
    {
        $started = microtime(true);
        $request = $this->chat->baseRequest($settings);
        $body = $request['body'];
        $body['max_tokens'] = min($settings->maxTokens, 2048);
        $body['messages'] = [['role' => 'user', 'content' => 'Toto je test připojení. Nepoužívej nástroje a odpověz jen slovem OK.']];
        $accumulator = new MessageAccumulator();
        try {
            $this->client->stream($body, static function (array $event) use ($accumulator): void {
                $accumulator->add($event);
            }, $request['betas']);
            $message = $accumulator->message();
            $answer = '';
            foreach ($message['content'] ?? [] as $block) {
                if (($block['type'] ?? '') === 'text') {
                    $answer .= $block['text'];
                }
            }
            $usage = $message['usage'] ?? [];
            $model = (string) ($message['model'] ?? $settings->model);
            return [
                'ok' => true,
                'model' => $model,
                'ms' => (int) round((microtime(true) - $started) * 1000),
                'answer' => mb_substr(trim($answer), 0, 200),
                'stop_reason' => $message['stop_reason'] ?? null,
                'usage' => $usage,
                'cost' => ModelCatalog::cost($model, (int) ($usage['input_tokens'] ?? 0), (int) ($usage['output_tokens'] ?? 0), (int) ($usage['cache_read_input_tokens'] ?? 0), (int) ($usage['cache_creation_input_tokens'] ?? 0)),
            ];
        } catch (ClaudeApiException $e) {
            return [
                'ok' => false,
                'model' => $settings->model,
                'ms' => (int) round((microtime(true) - $started) * 1000),
                'error' => mb_substr($e->getMessage(), 0, 500),
            ];
        }
    }
}
