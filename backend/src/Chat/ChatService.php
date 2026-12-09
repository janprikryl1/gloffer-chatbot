<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Chat;

use Comparyo\AiChat\Claude\ClaudeClient;
use Comparyo\AiChat\Claude\MessageAccumulator;
use Comparyo\AiChat\Store\Settings;
use Comparyo\AiChat\Tools\ToolRegistry;

/**
 * One answer: streams the reply to the sink and runs the tool loop. While the
 * model stops with `tool_use`, the requested tools run here and all their
 * results go back in one user message. After the round limit the next request
 * forbids tools (tool_choice none), so the model answers with what it has.
 */
final class ChatService
{
    public const FALLBACK_BETA = 'server-side-fallback-2026-07-01';
    private const DEBUG_RESULT_LIMIT = 30000;
    private const REFUSAL_TEXT = 'Na tento dotaz bohužel nemohu odpovědět. Zkuste se prosím zeptat jinak, třeba na konkrétní typ produktu.';

    private ClaudeClient $client;
    private ToolRegistry $tools;
    private PromptBuilder $prompts;

    public function __construct(ClaudeClient $client, ToolRegistry $tools, PromptBuilder $prompts)
    {
        $this->client = $client;
        $this->tools = $tools;
        $this->prompts = $prompts;
    }

    /**
     * The request exactly as the chat sends it, without messages. Shared with the
     * model test and the prompt preview so all three stay identical.
     *
     * @return array{body: array<string, mixed>, betas: list<string>}
     */
    public function baseRequest(Settings $settings, ?\DateTimeInterface $now = null): array
    {
        $body = [
            'model' => $settings->model,
            'max_tokens' => $settings->maxTokens,
            'system' => $this->prompts->systemBlocks($now ?? new \DateTimeImmutable('now', new \DateTimeZone('Europe/Prague'))),
            'tools' => $this->tools->apiDefinitions(),
            'thinking' => ['type' => 'adaptive', 'display' => 'summarized'],
            'output_config' => ['effort' => $settings->effort],
        ];
        $betas = [];
        if ($settings->usesFallback()) {
            $body['fallbacks'] = 'default';
            $betas[] = self::FALLBACK_BETA;
        }
        return ['body' => $body, 'betas' => $betas];
    }

    /** @param list<array{role: string, content: string}> $history earlier messages, oldest first */
    public function respond(string $message, array $history, Settings $settings, ChatEventSink $sink): ChatResult
    {
        $result = new ChatResult();
        $result->model = $settings->model;
        $messages = self::mergeSameRole(array_merge(self::normalizeHistory($history), [['role' => 'user', 'content' => $message]]));
        $request = $this->baseRequest($settings);

        while (true) {
            $body = $request['body'];
            $body['messages'] = self::withLastMessageCached($messages);
            if ($result->toolRounds >= $settings->maxToolRounds) {
                $body['tool_choice'] = ['type' => 'none'];
            }

            $accumulator = new MessageAccumulator();
            $roundText = '';
            $textBeforeRound = $result->text;
            $this->client->stream($body, function (array $event) use ($accumulator, $sink, $result, &$roundText): void {
                $accumulator->add($event);
                $this->forward($event, $sink, $result, $roundText);
            }, $request['betas']);

            $response = $accumulator->message();
            $result->requests++;
            $result->model = (string) ($response['model'] ?? $result->model);
            $result->addUsage($response['usage'] ?? []);
            $result->stopReason = $response['stop_reason'] ?? null;
            $content = $response['content'] ?? [];

            if ($result->stopReason === 'refusal') {
                $result->stopDetails = is_array($response['stop_details'] ?? null) ? $response['stop_details'] : null;
                $this->appendText($result, $sink, ($result->text === '' ? '' : "\n\n") . self::REFUSAL_TEXT);
                break;
            }
            // With max_tokens the last tool input may be cut off; tools run only after a clean tool_use stop.
            if ($result->stopReason !== 'tool_use' || $result->toolRounds >= $settings->maxToolRounds) {
                break;
            }

            // Text written before a tool call is the model thinking aloud ("only 15 here…"); the customer gets only the final answer.
            if ($roundText !== '') {
                $result->text = $textBeforeRound;
                $result->thinking .= "\n[Mezitext před voláním nástroje] " . trim($roundText) . "\n";
                $sink->send('replace', ['text' => $result->text]);
            }

            $result->toolRounds++;
            $messages[] =['role' => 'assistant', 'content' => self::toRequestBlocks($content)];
            $messages[] = ['role' => 'user', 'content' => $this->runTools(self::blocksAfterLastFallback($content), $result, $sink)];
        }

        if (trim($result->text) === '') {
            $this->appendText($result, $sink, $result->stopReason === 'max_tokens'
                ? 'Odpověď se nevešla do limitu tokenů. Zkuste prosím dotaz zúžit.'
                : 'Omlouvám se, odpověď se nepodařilo sestavit. Zkuste to prosím znovu.');
        }
        return $result;
    }

    /** @param array<string, mixed> $event */
    private function forward(array $event, ChatEventSink $sink, ChatResult $result, string &$roundText): void
    {
        $type = $event['type'] ?? '';
        if ($type === 'message_start') {
            $roundText = '';
            return;
        }
        if ($type === 'content_block_start') {
            $block = $event['content_block'] ?? [];
            if (($block['type'] ?? '') === 'tool_use') {
                $name = (string) ($block['name'] ?? '');
                $tool = $this->tools->get($name);
                $sink->send('tool', ['id' => (string) ($block['id'] ?? ''), 'name' => $name, 'label' => $tool !== null ? $tool->statusLabel() : 'Pracuji…', 'status' => 'requested']);
            } elseif (($block['type'] ?? '') === 'fallback') {
                $fallback = ['from' => $block['from']['model'] ?? null, 'to' => $block['to']['model'] ?? null];
                $result->fallbacks[] = $fallback;
                $sink->send('thinking', ['text' => "\n[Odpověď převzal záložní model " . ($fallback['to'] ?? '?') . "]\n"]);
            }
            return;
        }
        if ($type !== 'content_block_delta') {
            return;
        }
        $delta = $event['delta'] ?? [];
        if (($delta['type'] ?? '') === 'thinking_delta' && ($delta['thinking'] ?? '') !== '') {
            $result->thinking .= $delta['thinking'];
            $sink->send('thinking', ['text' => $delta['thinking']]);
        } elseif (($delta['type'] ?? '') === 'text_delta' && ($delta['text'] ?? '') !== '') {
            if ($roundText === '' && $result->text !== '') {
                $this->appendText($result, $sink, "\n\n");
            }
            $roundText .= $delta['text'];
            $this->appendText($result, $sink, $delta['text']);
        }
    }

    private function appendText(ChatResult $result, ChatEventSink $sink, string $text): void
    {
        $result->text .= $text;
        $sink->send('delta', ['text' => $text]);
    }

    /**
     * @param list<array<string, mixed>> $content
     * @return list<array<string, mixed>>
     */
    private function runTools(array $content, ChatResult $result, ChatEventSink $sink): array
    {
        $toolResults = [];
        foreach ($content as $block) {
            if (($block['type'] ?? '') !== 'tool_use') {
                continue;
            }
            $id = (string) $block['id'];
            $name = (string) ($block['name'] ?? '');
            $input = $block['input'] ?? [];
            $sink->send('tool', ['id' => $id, 'name' => $name, 'input' => $input === [] ? new \stdClass() : $input, 'status' => 'running', 'label' => $this->tools->get($name) !== null ? $this->tools->get($name)->statusLabel() : 'Pracuji…']);

            if (isset($block['input_error'])) {
                $outcome = ['content' => json_encode(['error' => 'Vstup nástroje nebyl platný JSON. Zavolej nástroj znovu se správným vstupem.'], JSON_UNESCAPED_UNICODE), 'is_error' => true, 'result' => ['error' => 'INVALID_JSON'], 'duration_ms' => 0];
            } else {
                $outcome = $this->tools->execute($name, $input);
            }

            $debugResult = strlen($outcome['content']) <= self::DEBUG_RESULT_LIMIT ? $outcome['result'] : ['truncated' => mb_substr($outcome['content'], 0, 2000) . '…'];
            $call = ['id' => $id, 'round' => $result->toolRounds, 'name' => $name, 'input' => $input, 'is_error' => $outcome['is_error'], 'duration_ms' => $outcome['duration_ms'], 'result' => $debugResult];
            $result->toolCalls[] = $call;
            $sink->send('tool_result', $call);

            $toolResults[] = ['type' => 'tool_result', 'tool_use_id' => $id, 'content' => $outcome['content'], 'is_error' => $outcome['is_error']];
        }
        return $toolResults;
    }

    /**
     * Response blocks -> request blocks for the next round of the same answer.
     * Thinking and fallback blocks go back unchanged. After a mid-output
     * fallback, thinking and tool_use blocks before the last fallback block are
     * dropped, as the API requires, while the fallback block stays in place.
     *
     * @param list<array<string, mixed>> $content
     * @return list<array<string, mixed>>
     */
    public static function toRequestBlocks(array $content): array
    {
        $lastFallback = -1;
        foreach ($content as $i => $block) {
            if (($block['type'] ?? '') === 'fallback') {
                $lastFallback = $i;
            }
        }
        $blocks = [];
        foreach ($content as $i => $block) {
            $type = $block['type'] ?? '';
            $beforeFallback = $i < $lastFallback;
            if ($type === 'text') {
                if (($block['text'] ?? '') !== '') {
                    $blocks[] = ['type' => 'text', 'text' => $block['text']];
                }
            } elseif ($type === 'tool_use') {
                if (!$beforeFallback) {
                    $input = $block['input'] ?? [];
                    $blocks[] = ['type' => 'tool_use', 'id' => (string) $block['id'], 'name' => (string) $block['name'], 'input' => $input === [] ? new \stdClass() : $input];
                }
            } elseif ($type === 'thinking' || $type === 'redacted_thinking') {
                if (!$beforeFallback) {
                    $blocks[] = $block;
                }
            } elseif ($type === 'fallback') {
                $blocks[] = $block;
            }
        }
        return $blocks;
    }

    /**
     * @param list<array<string, mixed>> $content
     * @return list<array<string, mixed>>
     */
    private static function blocksAfterLastFallback(array $content): array
    {
        $start = 0;
        foreach ($content as $i => $block) {
            if (($block['type'] ?? '') === 'fallback') {
                $start = $i + 1;
            }
        }
        return array_slice($content, $start);
    }

    /**
     * @param list<array{role: string, content: string}> $history
     * @return list<array{role: string, content: string}>
     */
    private static function normalizeHistory(array $history): array
    {
        $messages = [];
        foreach ($history as $item) {
            $role = $item['role'] ?? '';
            $content = trim((string) ($item['content'] ?? ''));
            if (!in_array($role, ['user', 'assistant'], true) || $content === '' || ($messages === [] && $role === 'assistant')) {
                continue;
            }
            $messages[] = ['role' => $role, 'content' => $content];
        }
        return $messages;
    }

    /**
     * A failed answer leaves two user messages in a row; roles must alternate.
     *
     * @param list<array{role: string, content: string}> $messages
     * @return list<array{role: string, content: string}>
     */
    private static function mergeSameRole(array $messages): array
    {
        $merged = [];
        foreach ($messages as $message) {
            $last = count($merged) - 1;
            if ($last >= 0 && $merged[$last]['role'] === $message['role']) {
                $merged[$last]['content'] .= "\n\n" . $message['content'];
                continue;
            }
            $merged[] = $message;
        }
        return $merged;
    }

    /**
     * Second cache breakpoint on the newest block, so each round of the tool
     * loop reads the previous rounds from cache.
     *
     * @param list<array<string, mixed>> $messages
     * @return list<array<string, mixed>>
     */
    private static function withLastMessageCached(array $messages): array
    {
        $last = count($messages) - 1;
        if ($last < 0) {
            return $messages;
        }
        $content = $messages[$last]['content'];
        if (is_string($content)) {
            $messages[$last]['content'] = [['type' => 'text', 'text' => $content, 'cache_control' => ['type' => 'ephemeral']]];
        } elseif (is_array($content) && $content !== []) {
            $content[count($content) - 1]['cache_control'] = ['type' => 'ephemeral'];
            $messages[$last]['content'] = $content;
        }
        return $messages;
    }
}
