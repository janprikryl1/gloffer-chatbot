<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Store;

final class Settings
{
    public const EFFORTS = ['low', 'medium', 'high', 'xhigh', 'max'];
    /** Models with server-side fallback on refusals; Haiku 5.5 has none. */
    public const FALLBACK_MODELS = ['claude-opus-5-5', 'claude-sonnet-5-5', 'claude-fable-5-2', 'claude-fable-5-1', 'claude-opus-5'];

    public string $model = 'claude-opus-5-5';
    public string $effort = 'low';
    public int $maxTokens = 16000;
    public int $maxToolRounds = 5;
    public int $historyMessages = 10;
    public bool $fallbackEnabled = true;
    public int $dailyMessageLimit = 200;

    /** @return array<string, array{min: int, max: int}> */
    public static function ranges(): array
    {
        return [
            'max_tokens' => ['min' => 1024, 'max' => 64000],
            'max_tool_rounds' => ['min' => 1, 'max' => 10],
            'history_messages' => ['min' => 0, 'max' => 50],
            'daily_message_limit' => ['min' => 1, 'max' => 100000],
        ];
    }

    public function usesFallback(): bool
    {
        return $this->fallbackEnabled && in_array($this->model, self::FALLBACK_MODELS, true);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'model' => $this->model,
            'effort' => $this->effort,
            'max_tokens' => $this->maxTokens,
            'max_tool_rounds' => $this->maxToolRounds,
            'history_messages' => $this->historyMessages,
            'fallback_enabled' => $this->fallbackEnabled,
            'daily_message_limit' => $this->dailyMessageLimit,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string> field => error message; empty when valid
     */
    public function apply(array $input): array
    {
        $errors = [];
        foreach ($input as $key => $value) {
            switch ($key) {
                case 'model':
                    if (!is_string($value) || !preg_match('/^[a-z0-9][a-z0-9.\-]{2,63}$/', $value)) {
                        $errors[$key] = 'Neplatné ID modelu.';
                    } else {
                        $this->model = $value;
                    }
                    break;
                case 'effort':
                    if (!in_array($value, self::EFFORTS, true)) {
                        $errors[$key] = 'Effort musí být jedna z hodnot: ' . implode(', ', self::EFFORTS) . '.';
                    } else {
                        $this->effort = $value;
                    }
                    break;
                case 'fallback_enabled':
                    if (!is_bool($value)) {
                        $errors[$key] = 'Musí být true nebo false.';
                    } else {
                        $this->fallbackEnabled = $value;
                    }
                    break;
                case 'max_tokens':
                case 'max_tool_rounds':
                case 'history_messages':
                case 'daily_message_limit':
                    $range = self::ranges()[$key];
                    if (!is_int($value) || $value < $range['min'] || $value > $range['max']) {
                        $errors[$key] = "Celé číslo v rozsahu {$range['min']}–{$range['max']}.";
                        break;
                    }
                    $property = lcfirst(str_replace('_', '', ucwords($key, '_')));
                    $this->{$property} = $value;
                    break;
                default:
                    $errors[$key] = 'Neznámé nastavení.';
            }
        }
        return $errors;
    }
}
