<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tests;

use Comparyo\AiChat\Http\Api;
use Comparyo\AiChat\Http\Request;
use Comparyo\AiChat\Tests\Fakes\FakeClaudeClient;
use Comparyo\AiChat\Tests\Fakes\RecordingSink;
use PHPUnit\Framework\TestCase;

final class ApiTest extends TestCase
{
    private function api(?FakeClaudeClient $claude = null, ?RecordingSink $sink = null): Api
    {
        $sink = $sink ?? new RecordingSink();
        return new Api(TestServices::create($claude), static fn () => $sink);
    }

    public function testStatus(): void
    {
        $response = $this->api()->handle(new Request('GET', '/api/status'));

        self::assertSame(200, $response->status);
        self::assertTrue($response->data['db']['ok']);
        self::assertSame(PHP_VERSION, $response->data['php_version']);
        self::assertArrayNotHasKey('api_key', $response->data);
    }

    public function testUnknownRouteAndWrongMethod(): void
    {
        self::assertSame(404, $this->api()->handle(new Request('GET', '/api/nothing'))->status);
        $wrong = $this->api()->handle(new Request('POST', '/api/status'));
        self::assertSame(405, $wrong->status);
        self::assertSame('GET', $wrong->headers['Allow']);
        self::assertSame(405, $this->api()->handle(new Request('GET', '/mcp'))->status);
    }

    public function testForeignOriginIsRejected(): void
    {
        $response = $this->api()->handle(new Request('POST', '/mcp', [], ['Origin' => 'https://evil.example', 'Host' => 'localhost:8080'], '{}'));
        self::assertSame(403, $response->status);

        $same = $this->api()->handle(new Request('GET', '/api/status', [], ['Origin' => 'http://comparyo.example:8080', 'Host' => 'comparyo.example:8080']));
        self::assertSame(200, $same->status);
    }

    public function testRunTool(): void
    {
        $response = $this->api()->handle(new Request('POST', '/api/tools/search_products/run', [], [], '{"query":"závěs","category":"Závěsy","limit":1}'));

        self::assertSame(200, $response->status);
        self::assertFalse($response->data['is_error']);
        self::assertSame(1, $response->data['result']['count']);
        self::assertSame(404, $this->api()->handle(new Request('POST', '/api/tools/nope/run', [], [], '{}'))->status);
        self::assertSame(400, $this->api()->handle(new Request('POST', '/api/tools/get_product/run', [], [], '[1'))->status);
    }

    public function testSettingsValidation(): void
    {
        $api = $this->api();
        $bad = $api->handle(new Request('PUT', '/api/settings', [], [], '{"max_tokens": 5, "effort": "turbo", "temperature": 1}'));
        self::assertSame(422, $bad->status);
        self::assertSame(['max_tokens', 'effort', 'temperature'], array_keys($bad->data['fields']));

        $good = $api->handle(new Request('PUT', '/api/settings', [], [], '{"model": "claude-haiku-5-5", "daily_message_limit": 50}'));
        self::assertSame(200, $good->status);
        self::assertSame('claude-haiku-5-5', $api->handle(new Request('GET', '/api/settings'))->data['settings']['model']);
    }

    public function testSourceWhitelist(): void
    {
        $api = $this->api();
        $files = $api->handle(new Request('GET', '/api/source'))->data['files'];
        self::assertContains('src/Tools/SearchProducts.php', $files);
        self::assertContains('prompts/system_prompt.md', $files);

        $ok = $api->handle(new Request('GET', '/api/source', ['file' => 'src/Catalog/PdoCatalogRepository.php']));
        self::assertSame(200, $ok->status);
        self::assertStringContainsString('SELECT', $ok->data['content']);

        foreach (['../.env', '.env', '/etc/passwd', dirname(__DIR__) . '/bootstrap.php', 'src/Tools/../../bootstrap.php', 'src/Config.php', 'src/Tools/../Config.php'] as $file) {
            self::assertSame(404, $api->handle(new Request('GET', '/api/source', ['file' => $file]))->status, $file);
        }
    }

    public function testChatStreamsAndStoresConversation(): void
    {
        $sink = new RecordingSink();
        $claude = new FakeClaudeClient([
            FakeClaudeClient::response([['tool' => 'search_products', 'id' => 'tu_1', 'input' => ['category' => 'Závěsy', 'query' => 'závěs']]], 'tool_use'),
            FakeClaudeClient::response([['text' => 'Mám dva závěsy.']], 'end_turn'),
        ]);
        $services = TestServices::create($claude);
        $api = new Api($services, static fn () => $sink);

        $response = $api->handle(new Request('POST', '/api/chat', [], [], '{"message":"Najdi závěs"}'));
        self::assertTrue($response->streamed);

        $events = array_column($sink->events, 'event');
        self::assertSame('conversation', $events[0]);
        self::assertSame('done', end($events));
        self::assertContains('tool', $events);
        self::assertContains('tool_result', $events);
        $done = $sink->of('done')[0];
        self::assertSame('end_turn', $done['stop_reason']);
        self::assertGreaterThan(0, $done['cost']);

        $id = $sink->of('conversation')[0]['id'];
        $detail = $api->handle(new Request('GET', "/api/conversations/$id"))->data;
        self::assertSame(['user', 'assistant'], array_column($detail['messages'], 'role'));
        self::assertSame('search_products', $detail['messages'][1]['tool_calls'][0]['name']);
        self::assertSame(1, $api->handle(new Request('GET', '/api/conversations'))->data['total']);

        self::assertSame(200, $api->handle(new Request('DELETE', "/api/conversations/$id"))->status);
        self::assertSame(404, $api->handle(new Request('GET', "/api/conversations/$id"))->status);
    }

    public function testChatDailyLimit(): void
    {
        $sink = new RecordingSink();
        $services = TestServices::create(new FakeClaudeClient([]));
        $api = new Api($services, static fn () => $sink);
        $api->handle(new Request('PUT', '/api/settings', [], [], '{"daily_message_limit": 1}'));
        $services->conversations->addUserMessage($services->conversations->resolve(null), 'první');

        $api->handle(new Request('POST', '/api/chat', [], [], '{"message":"druhá"}'));
        self::assertSame('daily_limit', $sink->of('error')[0]['code']);
    }

    public function testChatRejectsEmptyMessage(): void
    {
        self::assertSame(400, $this->api()->handle(new Request('POST', '/api/chat', [], [], '{"message":"  "}'))->status);
    }

    public function testApiErrorIsReportedAndStored(): void
    {
        $sink = new RecordingSink();
        $claude = new FakeClaudeClient([new \Comparyo\AiChat\Claude\ClaudeApiException('HTTP 401', 401, 'authentication_error')]);
        $services = TestServices::create($claude);
        (new Api($services, static fn () => $sink))->handle(new Request('POST', '/api/chat', [], [], '{"message":"ahoj"}'));

        self::assertStringContainsString('API klíč', $sink->of('error')[0]['message']);
        self::assertSame('chat', $services->errors->last()['source']);
    }
}
