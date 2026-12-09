<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tests;

use Comparyo\AiChat\Mcp\McpServer;
use Comparyo\AiChat\Services;
use PHPUnit\Framework\TestCase;

final class McpServerTest extends TestCase
{
    private Services $services;

    protected function setUp(): void
    {
        $this->services = TestServices::create();
    }

    private function call(array $request, array $headers = []): array
    {
        return $this->services->mcp->handle(array_change_key_case($headers, CASE_LOWER), (string) json_encode($request));
    }

    private static function modern(string $method, array $params = []): array
    {
        $params['_meta'] = ['io.modelcontextprotocol/protocolVersion' => McpServer::MODERN_VERSION, 'io.modelcontextprotocol/clientInfo' => ['name' => 'test', 'version' => '1']];
        return ['jsonrpc' => '2.0', 'id' => 7, 'method' => $method, 'params' => $params];
    }

    private static function modernHeaders(string $method, ?string $name = null): array
    {
        $headers = ['MCP-Protocol-Version' => McpServer::MODERN_VERSION, 'Mcp-Method' => $method];
        if ($name !== null) {
            $headers['Mcp-Name'] = $name;
        }
        return $headers;
    }

    public function testInitializeNegotiatesLegacyVersion(): void
    {
        $response = $this->call(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'old', 'version' => '1']]]);

        self::assertSame(200, $response['status']);
        self::assertSame('2025-06-18', $response['body']['result']['protocolVersion']);
        self::assertArrayHasKey('tools', $response['body']['result']['capabilities']);
        self::assertSame(McpServer::SERVER_NAME, $response['body']['result']['serverInfo']['name']);

        $unknown = $this->call(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'initialize', 'params' => ['protocolVersion' => '2024-01-01']]);
        self::assertSame('2025-11-25', $unknown['body']['result']['protocolVersion']);
    }

    public function testNotificationIsAccepted(): void
    {
        $response = $this->call(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);
        self::assertSame(202, $response['status']);
        self::assertNull($response['body']);
    }

    public function testToolsListUsesRegistry(): void
    {
        $legacy = $this->call(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list'], ['MCP-Protocol-Version' => '2025-11-25']);
        $tools = $legacy['body']['result']['tools'];

        self::assertSame(['list_categories', 'get_category_filters', 'search_products', 'get_product', 'compare_products'], array_column($tools, 'name'));
        self::assertSame(['category'], $tools[2]['inputSchema']['required']);
        self::assertTrue($tools[0]['annotations']['readOnlyHint']);

        $modern = $this->call(self::modern('tools/list'), self::modernHeaders('tools/list'));
        self::assertSame('complete', $modern['body']['result']['resultType']);
        self::assertCount(5, $modern['body']['result']['tools']);
    }

    public function testToolsCallReturnsTextContent(): void
    {
        $response = $this->call(
            self::modern('tools/call', ['name' => 'get_product', 'arguments' => ['product_id' => 10]]),
            self::modernHeaders('tools/call', 'get_product')
        );
        $result = $response['body']['result'];

        self::assertFalse($result['isError']);
        self::assertSame('text', $result['content'][0]['type']);
        self::assertSame(10, json_decode($result['content'][0]['text'], true)['id']);
        self::assertSame(10, $result['structuredContent']['id']);
    }

    public function testToolsCallValidationErrorIsToolError(): void
    {
        $response = $this->call(['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call', 'params' => ['name' => 'search_products', 'arguments' => ['category' => 'Závěsy', 'user_id' => 1]]]);

        self::assertTrue($response['body']['result']['isError']);
        self::assertStringContainsString('Neznámý parametr', $response['body']['result']['content'][0]['text']);
    }

    public function testUnknownToolIsInvalidParams(): void
    {
        $response = $this->call(['jsonrpc' => '2.0', 'id' => 5, 'method' => 'tools/call', 'params' => ['name' => 'drop_table', 'arguments' => []]]);
        self::assertSame(-32602, $response['body']['error']['code']);
    }

    public function testUnknownMethod(): void
    {
        $legacy = $this->call(['jsonrpc' => '2.0', 'id' => 6, 'method' => 'resources/list']);
        self::assertSame(-32601, $legacy['body']['error']['code']);

        $modern = $this->call(self::modern('prompts/list'), self::modernHeaders('prompts/list'));
        self::assertSame(404, $modern['status']);
        self::assertSame(-32601, $modern['body']['error']['code']);
    }

    public function testModernRequestRequiresMatchingHeaders(): void
    {
        $missing = $this->call(self::modern('tools/list'));
        self::assertSame(400, $missing['status']);
        self::assertSame(-32020, $missing['body']['error']['code']);

        $wrongName = $this->call(
            self::modern('tools/call', ['name' => 'get_product', 'arguments' => ['product_id' => 10]]),
            self::modernHeaders('tools/call', 'search_products')
        );
        self::assertSame(-32020, $wrongName['body']['error']['code']);

        $base64Name = $this->call(
            self::modern('tools/call', ['name' => 'get_product', 'arguments' => ['product_id' => 10]]),
            self::modernHeaders('tools/call', '=?base64?' . base64_encode('get_product') . '?=')
        );
        self::assertArrayHasKey('result', $base64Name['body']);
    }

    public function testUnsupportedVersion(): void
    {
        $request = self::modern('ping');
        $request['params']['_meta']['io.modelcontextprotocol/protocolVersion'] = '2099-01-01';
        $response = $this->call($request, ['MCP-Protocol-Version' => '2099-01-01', 'Mcp-Method' => 'ping']);

        self::assertSame(400, $response['status']);
        self::assertSame(-32022, $response['body']['error']['code']);
        self::assertContains(McpServer::MODERN_VERSION, $response['body']['error']['data']['supported']);
    }

    public function testDiscover(): void
    {
        $response = $this->call(self::modern('server/discover'), self::modernHeaders('server/discover'));
        self::assertSame(McpServer::supportedVersions(), $response['body']['result']['supportedVersions']);
    }

    public function testInvalidJson(): void
    {
        $response = $this->services->mcp->handle([], '{not json');
        self::assertSame(-32700, $response['body']['error']['code']);
    }

    public function testCallsAreLogged(): void
    {
        $this->call(['jsonrpc' => '2.0', 'id' => 8, 'method' => 'tools/call', 'params' => ['name' => 'get_product', 'arguments' => ['product_id' => 999]]]);
        $log = $this->services->mcpLog->recent(10);

        self::assertSame('tools/call', $log[0]['method']);
        self::assertSame('get_product', $log[0]['tool']);
        self::assertSame(['product_id' => 999], $log[0]['input']);
        self::assertStringContainsString('není', (string) $log[0]['error']);
    }
}
