<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tests;

use Comparyo\AiChat\Chat\ChatService;
use Comparyo\AiChat\Store\Settings;
use Comparyo\AiChat\Tests\Fakes\FakeClaudeClient;
use Comparyo\AiChat\Tests\Fakes\RecordingSink;
use PHPUnit\Framework\TestCase;

final class ChatServiceTest extends TestCase
{
    private function respond(FakeClaudeClient $claude, ?Settings $settings = null, array $history = []): array
    {
        $services = TestServices::create($claude);
        $sink = new RecordingSink();
        $result = $services->chat->respond('Najdi závěs', $history, $settings ?? new Settings(), $sink);
        return [$result, $sink];
    }

    public function testAnswersWithoutTools(): void
    {
        $claude = new FakeClaudeClient([FakeClaudeClient::response([['thinking' => 'Jednoduchá otázka.'], ['text' => 'Dobrý den.']], 'end_turn')]);
        [$result, $sink] = $this->respond($claude);

        self::assertSame('Dobrý den.', $result->text);
        self::assertSame('Dobrý den.', $sink->text());
        self::assertSame('Jednoduchá otázka.', $result->thinking);
        self::assertSame('end_turn', $result->stopReason);
        self::assertCount(1, $claude->requests);
    }

    public function testRequestFollowsModelRules(): void
    {
        $claude = new FakeClaudeClient([FakeClaudeClient::response([['text' => 'OK']], 'end_turn')]);
        $this->respond($claude);
        $body = $claude->requests[0]['body'];

        self::assertSame('claude-haiku-5-5', $body['model']);
        self::assertSame(['type' => 'adaptive', 'display' => 'summarized'], $body['thinking']);
        self::assertSame(['effort' => 'low'], $body['output_config']);
        self::assertSame(16000, $body['max_tokens']);
        foreach (['temperature', 'top_p', 'top_k', 'tool_choice'] as $forbidden) {
            self::assertArrayNotHasKey($forbidden, $body);
        }
        self::assertSame(['type' => 'ephemeral'], $body['system'][0]['cache_control']);
        self::assertArrayNotHasKey('cache_control', $body['system'][1]);
        self::assertStringContainsString('Dnešní datum', $body['system'][1]['text']);
        self::assertSame(['list_categories', 'get_category_filters', 'search_products', 'get_product', 'compare_products'], array_column($body['tools'], 'name'));
        foreach ($body['tools'] as $tool) {
            self::assertTrue($tool['eager_input_streaming']);
            self::assertFalse($tool['input_schema']['additionalProperties']);
        }
    }

    public function testOpusGetsServerSideFallback(): void
    {
        $settings = new Settings();
        $settings->model = 'claude-opus-5-5';
        $claude = new FakeClaudeClient([FakeClaudeClient::response([['text' => 'OK']], 'end_turn')]);
        $this->respond($claude, $settings);

        self::assertSame('default', $claude->requests[0]['body']['fallbacks']);
        self::assertSame([ChatService::FALLBACK_BETA], $claude->requests[0]['betas']);
    }

    public function testHaikuGetsNoServerSideFallback(): void
    {
        $settings = new Settings();
        $settings->model = 'claude-haiku-5-5';
        $claude = new FakeClaudeClient([FakeClaudeClient::response([['text' => 'OK']], 'end_turn', null, 'claude-haiku-5-5')]);
        $this->respond($claude, $settings);

        self::assertArrayNotHasKey('fallbacks', $claude->requests[0]['body']);
        self::assertSame([], $claude->requests[0]['betas']);
    }

    public function testFallbackCanBeDisabled(): void
    {
        $settings = new Settings();
        $settings->model = 'claude-opus-5-5';
        $settings->fallbackEnabled = false;
        $claude = new FakeClaudeClient([FakeClaudeClient::response([['text' => 'OK']], 'end_turn')]);
        $this->respond($claude, $settings);

        self::assertArrayNotHasKey('fallbacks', $claude->requests[0]['body']);
    }

    public function testRunsAllToolsAndReturnsResultsInOneUserMessage(): void
    {
        $claude = new FakeClaudeClient([
            FakeClaudeClient::response([
                ['thinking' => 'Hledám.'],
                ['tool' => 'list_categories', 'id' => 'tu_1', 'input' => ['query' => 'závěsy']],
                ['tool' => 'search_products', 'id' => 'tu_2', 'input' => ['query' => 'zatemňovací', 'category' => 'Závěsy']],
            ], 'tool_use'),
            FakeClaudeClient::response([['text' => 'Našel jsem dva závěsy.']], 'end_turn'),
        ]);
        [$result, $sink] = $this->respond($claude);

        self::assertSame(1, $result->toolRounds);
        self::assertCount(2, $claude->requests);
        $messages = $claude->requests[1]['body']['messages'];
        $assistant = $messages[count($messages) - 2];
        $toolResults = $messages[count($messages) - 1];

        self::assertSame('assistant', $assistant['role']);
        self::assertSame(['type' => 'thinking', 'thinking' => 'Hledám.', 'signature' => 'sig-0'], $assistant['content'][0]);
        self::assertSame('user', $toolResults['role']);
        self::assertCount(2, $toolResults['content']);
        self::assertSame(['tu_1', 'tu_2'], array_column($toolResults['content'], 'tool_use_id'));
        self::assertSame([false, false], array_column($toolResults['content'], 'is_error'));
        self::assertSame(['type' => 'ephemeral'], $toolResults['content'][1]['cache_control']);

        $search = json_decode($toolResults['content'][1]['content'], true);
        self::assertSame(2, $search['count']);
        self::assertNull($search['products'][0]['price']);
        self::assertCount(2, $sink->of('tool_result'));
        self::assertSame('Našel jsem dva závěsy.', $result->text);
    }

    public function testTextBeforeToolCallIsRetracted(): void
    {
        $claude = new FakeClaudeClient([
            FakeClaudeClient::response([
                ['text' => 'Závěsů je jen 15, zkusím nadřazenou kategorii.'],
                ['tool' => 'list_categories', 'id' => 'tu_1', 'input' => ['query' => 'závěsy']],
            ], 'tool_use'),
            FakeClaudeClient::response([['text' => 'Našel jsem dva závěsy.']], 'end_turn'),
        ]);
        [$result, $sink] = $this->respond($claude);

        self::assertSame('Našel jsem dva závěsy.', $result->text);
        self::assertSame([['text' => '']], $sink->of('replace'));
        self::assertStringContainsString('zkusím nadřazenou kategorii', $result->thinking);
        $assistant = $claude->requests[1]['body']['messages'][1];
        self::assertSame('text', $assistant['content'][0]['type']);
    }

    public function testToolErrorIsReturnedAsErrorResult(): void
    {
        $claude = new FakeClaudeClient([
            FakeClaudeClient::response([['tool' => 'search_products', 'id' => 'tu_1', 'input' => ['category' => 'Závěsy', 'user_id' => 1]]], 'tool_use'),
            FakeClaudeClient::response([['text' => 'Omlouvám se.']], 'end_turn'),
        ]);
        [$result] = $this->respond($claude);

        $toolResult = end($claude->requests[1]['body']['messages'])['content'][0];
        self::assertTrue($toolResult['is_error']);
        self::assertStringContainsString('Neznámý parametr', $toolResult['content']);
        self::assertTrue($result->toolCalls[0]['is_error']);
    }

    public function testInvalidToolJsonIsNotExecuted(): void
    {
        $catalog = new Fakes\FakeCatalogRepository();
        $claude = new FakeClaudeClient([
            FakeClaudeClient::response([['tool' => 'search_products', 'id' => 'tu_1', 'input' => '{"category": "Záv']], 'tool_use'),
            FakeClaudeClient::response([['text' => 'Zkusím znovu.']], 'end_turn'),
        ]);
        $services = TestServices::create($claude, $catalog);
        $services->chat->respond('x', [], new Settings(), new RecordingSink());

        $toolResult = end($claude->requests[1]['body']['messages'])['content'][0];
        self::assertTrue($toolResult['is_error']);
        self::assertStringContainsString('platný JSON', $toolResult['content']);
        self::assertSame([], $catalog->searches);
    }

    public function testRoundLimitForbidsFurtherTools(): void
    {
        $settings = new Settings();
        $settings->maxToolRounds = 1;
        $claude = new FakeClaudeClient([
            FakeClaudeClient::response([['tool' => 'list_categories', 'id' => 'tu_1', 'input' => []]], 'tool_use'),
            FakeClaudeClient::response([['text' => 'Hotovo.']], 'end_turn'),
        ]);
        [$result] = $this->respond($claude, $settings);

        self::assertArrayNotHasKey('tool_choice', $claude->requests[0]['body']);
        self::assertSame(['type' => 'none'], $claude->requests[1]['body']['tool_choice']);
        self::assertSame(1, $result->toolRounds);
    }

    public function testMaxTokensDoesNotRunTools(): void
    {
        $catalog = new Fakes\FakeCatalogRepository();
        $claude = new FakeClaudeClient([
            FakeClaudeClient::response([['tool' => 'search_products', 'id' => 'tu_1', 'input' => ['category' => 'Závěsy', 'query' => 'závěs']]], 'max_tokens'),
        ]);
        $services = TestServices::create($claude, $catalog);
        $sink = new RecordingSink();
        $result = $services->chat->respond('x', [], new Settings(), $sink);

        self::assertCount(1, $claude->requests);
        self::assertSame([], $catalog->searches);
        self::assertSame('max_tokens', $result->stopReason);
        self::assertStringContainsString('limitu', $result->text);
    }

    public function testRefusalShowsPoliteMessageAndKeepsStopDetails(): void
    {
        $details = ['type' => 'refusal', 'category' => 'cyber', 'explanation' => null];
        $claude = new FakeClaudeClient([
            FakeClaudeClient::response([['tool' => 'list_categories', 'id' => 'tu_1', 'input' => []]], 'refusal', $details),
        ]);
        [$result, $sink] = $this->respond($claude);

        self::assertCount(1, $claude->requests);
        self::assertSame([], $result->toolCalls);
        self::assertSame('refusal', $result->stopReason);
        self::assertSame($details, $result->stopDetails);
        self::assertStringContainsString('nemohu odpovědět', $sink->text());
    }

    public function testHistoryIsTextOnlyAndStartsWithUser(): void
    {
        $claude = new FakeClaudeClient([FakeClaudeClient::response([['text' => 'OK']], 'end_turn')]);
        $history = [
            ['role' => 'assistant', 'content' => 'Osiřelá odpověď'],
            ['role' => 'user', 'content' => 'První dotaz'],
            ['role' => 'assistant', 'content' => 'První odpověď'],
            ['role' => 'user', 'content' => 'Nezodpovězený dotaz'],
        ];
        $this->respond($claude, null, $history);
        $messages = $claude->requests[0]['body']['messages'];

        self::assertSame(['user', 'assistant', 'user'], array_column($messages, 'role'));
        self::assertSame('První dotaz', $messages[0]['content']);
        self::assertStringContainsString('Nezodpovězený dotaz', $messages[2]['content'][0]['text']);
        self::assertStringContainsString('Najdi závěs', $messages[2]['content'][0]['text']);
    }

    public function testMidOutputFallbackDropsBlocksBeforeBoundary(): void
    {
        $content = [
            ['type' => 'thinking', 'thinking' => 'a', 'signature' => 's1'],
            ['type' => 'text', 'text' => 'Částečná odpověď'],
            ['type' => 'tool_use', 'id' => 'tu_old', 'name' => 'list_categories', 'input' => []],
            ['type' => 'fallback', 'from' => ['model' => 'claude-opus-5-5'], 'to' => ['model' => 'claude-opus-5']],
            ['type' => 'thinking', 'thinking' => 'b', 'signature' => 's2'],
            ['type' => 'tool_use', 'id' => 'tu_new', 'name' => 'list_categories', 'input' => ['query' => 'x']],
        ];
        $blocks = ChatService::toRequestBlocks($content);

        self::assertSame(['text', 'fallback', 'thinking', 'tool_use'], array_column($blocks, 'type'));
        self::assertSame('tu_new', $blocks[3]['id']);
    }

    public function testFallbackDuringToolLoopRunsOnlyToolsAfterBoundary(): void
    {
        $catalog = new Fakes\FakeCatalogRepository();
        $claude = new FakeClaudeClient([
            FakeClaudeClient::response([
                ['tool' => 'search_products', 'id' => 'tu_old', 'input' => ['category' => 'Závěsy', 'query' => 'starý']],
                ['fallback' => ['from' => 'claude-opus-5-5', 'to' => 'claude-opus-5']],
                ['tool' => 'search_products', 'id' => 'tu_new', 'input' => ['category' => 'Závěsy', 'query' => 'závěs']],
            ], 'tool_use', null, 'claude-opus-5'),
            FakeClaudeClient::response([['text' => 'Hotovo.']], 'end_turn', null, 'claude-opus-5'),
        ]);
        $services = TestServices::create($claude, $catalog);
        $result = $services->chat->respond('x', [], new Settings(), new RecordingSink());

        self::assertCount(1, $catalog->searches);
        self::assertSame(['závěs'], $catalog->searches[0]['words']);
        self::assertSame([['from' => 'claude-opus-5-5', 'to' => 'claude-opus-5']], $result->fallbacks);
        self::assertSame('claude-opus-5', $result->model);
        $toolResults = end($claude->requests[1]['body']['messages'])['content'];
        self::assertSame(['tu_new'], array_column($toolResults, 'tool_use_id'));
    }

    public function testCatalogOutageBecomesReadableToolError(): void
    {
        $catalog = new Fakes\FakeCatalogRepository();
        $catalog->failWith = new \Comparyo\AiChat\Catalog\CatalogException('unavailable', 'Connection refused');
        $claude = new FakeClaudeClient([
            FakeClaudeClient::response([['tool' => 'list_categories', 'id' => 'tu_1', 'input' => []]], 'tool_use'),
            FakeClaudeClient::response([['text' => 'Katalog je nedostupný.']], 'end_turn'),
        ]);
        $services = TestServices::create($claude, $catalog);
        $services->chat->respond('x', [], new Settings(), new RecordingSink());

        $toolResult = end($claude->requests[1]['body']['messages'])['content'][0];
        self::assertTrue($toolResult['is_error']);
        self::assertStringContainsString('nedostupný', $toolResult['content']);
    }
}
