<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Debug;

use Comparyo\AiChat\Claude\CurlClaudeClient;

final class ModelCatalog
{
    /**
     * USD per million tokens [input, output, cache read], Claude API list prices as of 2026-11.
     * Cache writes are estimated at 1.25x input (5-minute cache). Used only for cost estimates.
     */
    private const PRICES = [
        'claude-haiku-5-5' => [0.10, 0.50, 0.01],
        'claude-haiku-4-5' => [1.00, 5.00, 0.10],
        'claude-sonnet-5-5' => [2.00, 10.00, 0.10],
        'claude-sonnet-5' => [2.00, 10.00, 0.20],
        'claude-sonnet-4-6' => [3.00, 15.00, 0.30],
        'claude-opus-5-5' => [4.00, 20.00, 0.20],
        'claude-opus-5' => [5.00, 25.00, 0.50],
        'claude-opus-4-8' => [5.00, 25.00, 0.50],
        'claude-opus-4-7' => [5.00, 25.00, 0.50],
        'claude-opus-4-6' => [5.00, 25.00, 0.50],
        'claude-fable-5-2' => [8.00, 40.00, 0.20],
        'claude-fable-5-1' => [10.00, 50.00, 0.25],
        'claude-fable-5' => [10.00, 50.00, 0.25],
    ];

    private CurlClaudeClient $client;

    public function __construct(CurlClaudeClient $client)
    {
        $this->client = $client;
    }

    /** @return array{input: float, output: float, cache_read: float, cache_write: float}|null */
    public static function price(string $model): ?array
    {
        $price = self::PRICES[$model] ?? null;
        return $price === null ? null : ['input' => $price[0], 'output' => $price[1], 'cache_read' => $price[2], 'cache_write' => $price[0] * 1.25];
    }

    /** @return array<string, array{input: float, output: float, cache_read: float, cache_write: float}> */
    public static function prices(): array
    {
        $all = [];
        foreach (array_keys(self::PRICES) as $model) {
            $all[$model] = self::price($model);
        }
        return $all;
    }

    public static function cost(string $model, int $input, int $output, int $cacheRead, int $cacheWrite): ?float
    {
        $price = self::price($model);
        if ($price === null) {
            return null;
        }
        return ($input * $price['input'] + $output * $price['output'] + $cacheRead * $price['cache_read'] + $cacheWrite * $price['cache_write']) / 1000000;
    }

    /** @return list<array{id: string, display_name: string, created_at: ?string, max_input_tokens: ?int, price: ?array<string, float>}> */
    public function available(): array
    {
        $data = $this->client->get('/models?limit=100');
        $models = [];
        foreach ($data['data'] ?? [] as $model) {
            if (!is_array($model) || !is_string($model['id'] ?? null)) {
                continue;
            }
            $models[] = [
                'id' => $model['id'],
                'display_name' => (string) ($model['display_name'] ?? $model['id']),
                'created_at' => $model['created_at'] ?? null,
                'max_input_tokens' => isset($model['max_input_tokens']) ? (int) $model['max_input_tokens'] : null,
                'price' => self::price($model['id']),
            ];
        }
        return $models;
    }
}
