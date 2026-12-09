<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Claude;

/**
 * Folds stream events into the final message. With eager input streaming the
 * API does not validate tool input, so a block whose JSON does not decode gets
 * `input_error` instead of running with a truncated input.
 */
final class MessageAccumulator
{
    /** @var array<string, mixed>|null */
    private ?array $message = null;
    /** @var array<int, string> */
    private array $jsonBuffers = [];

    /** @param array<string, mixed> $event */
    public function add(array $event): void
    {
        $type = $event['type'] ?? '';
        if ($type === 'message_start') {
            $this->message = $event['message'] ?? [];
            $this->message['content'] = [];
            return;
        }
        if ($this->message === null) {
            return;
        }
        switch ($type) {
            case 'content_block_start':
                $index = (int) $event['index'];
                $block = $event['content_block'] ?? [];
                if (in_array($block['type'] ?? '', ['tool_use', 'server_tool_use'], true)) {
                    $this->jsonBuffers[$index] = '';
                }
                $this->message['content'][$index] = $block;
                break;

            case 'content_block_delta':
                $this->delta((int) $event['index'], $event['delta'] ?? []);
                break;

            case 'content_block_stop':
                $index = (int) $event['index'];
                if (array_key_exists($index, $this->jsonBuffers)) {
                    $raw = trim($this->jsonBuffers[$index]);
                    $decoded = $raw === '' ? [] : json_decode($raw, true);
                    if (is_array($decoded)) {
                        $this->message['content'][$index]['input'] = $decoded;
                    } else {
                        $this->message['content'][$index]['input'] = [];
                        $this->message['content'][$index]['input_error'] = 'Tool input is not valid JSON';
                    }
                    unset($this->jsonBuffers[$index]);
                }
                break;

            case 'message_delta':
                foreach (['stop_reason', 'stop_sequence', 'stop_details'] as $key) {
                    if (array_key_exists($key, $event['delta'] ?? [])) {
                        $this->message[$key] = $event['delta'][$key];
                    }
                }
                foreach (($event['usage'] ?? []) as $key => $value) {
                    if ($value !== null) {
                        $this->message['usage'][$key] = $value;
                    }
                }
                break;
        }
    }

    /** @param array<string, mixed> $delta */
    private function delta(int $index, array $delta): void
    {
        $block = &$this->message['content'][$index];
        switch ($delta['type'] ?? '') {
            case 'text_delta':
                $block['text'] = ($block['text'] ?? '') . $delta['text'];
                break;
            case 'input_json_delta':
                $this->jsonBuffers[$index] = ($this->jsonBuffers[$index] ?? '') . ($delta['partial_json'] ?? '');
                break;
            case 'thinking_delta':
                $block['thinking'] = ($block['thinking'] ?? '') . $delta['thinking'];
                break;
            case 'signature_delta':
                $block['signature'] = ($block['signature'] ?? '') . $delta['signature'];
                break;
        }
    }

    /** @return array<string, mixed> */
    public function message(): array
    {
        if ($this->message === null) {
            throw new ClaudeApiException('Stream ended without message_start', null, 'api_error');
        }
        $message = $this->message;
        ksort($message['content']);
        $message['content'] = array_values($message['content']);
        return $message;
    }
}
