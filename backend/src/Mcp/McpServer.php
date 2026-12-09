<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Mcp;

use Comparyo\AiChat\Store\McpLogStore;
use Comparyo\AiChat\Tools\ToolRegistry;

/**
 * MCP over Streamable HTTP, stateless, JSON responses only. Dual-era: requests
 * carrying `_meta` protocol version are served per revision 2026-07-28
 * (header validation, server/discover); an `initialize` request selects the
 * handshake-based revisions 2025-03-26 to 2025-11-25. No session ids are minted.
 * Only runs tools over the catalog, never calls the Claude API.
 */
final class McpServer
{
    public const MODERN_VERSION = '2026-07-28';
    public const LEGACY_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];
    public const SERVER_NAME = 'gloffer-catalog';
    public const SERVER_VERSION = '1.0.0';

    private const META_VERSION = 'io.modelcontextprotocol/protocolVersion';
    private const META_CLIENT = 'io.modelcontextprotocol/clientInfo';

    private const PARSE_ERROR = -32700;
    private const INVALID_REQUEST = -32600;
    private const METHOD_NOT_FOUND = -32601;
    private const INVALID_PARAMS = -32602;
    private const HEADER_MISMATCH = -32020;
    private const UNSUPPORTED_VERSION = -32022;

    private ToolRegistry $tools;
    private ?McpLogStore $log;

    public function __construct(ToolRegistry $tools, ?McpLogStore $log = null)
    {
        $this->tools = $tools;
        $this->log = $log;
    }

    /** @return list<string> */
    public static function supportedVersions(): array
    {
        return array_merge([self::MODERN_VERSION], self::LEGACY_VERSIONS);
    }

    public static function instructions(): string
    {
        return 'Katalog produktů srovnávače (vyscrapovaná Heureka, ~2 mil. produktů, hlavně bydlení a knihy). '
            . 'Postup: list_categories -> get_category_filters -> search_products (kategorie je povinná) -> get_product / compare_products. '
            . 'Data jsou jen pro čtení a neúplná; ceny a obchody zatím chybí.';
    }

    /**
     * @param array<string, string> $headers lower-cased names
     * @return array{status: int, body: array<string, mixed>|null}
     */
    public function handle(array $headers, string $rawBody): array
    {
        $started = microtime(true);
        $request = json_decode($rawBody, true);
        if (!is_array($request)) {
            return self::error(400, null, self::PARSE_ERROR, 'Parse error: body is not valid JSON.');
        }
        if ($request === [] || array_keys($request) === range(0, count($request) - 1)) {
            return self::error(400, null, self::INVALID_REQUEST, 'Batch requests are not supported.');
        }
        $method = $request['method'] ?? null;
        if (($request['jsonrpc'] ?? null) !== '2.0' || !is_string($method)) {
            return self::error(400, $request['id'] ?? null, self::INVALID_REQUEST, 'Invalid JSON-RPC request.');
        }
        if (!array_key_exists('id', $request)) {
            return ['status' => 202, 'body' => null];
        }

        $id = $request['id'];
        $params = is_array($request['params'] ?? null) ? $request['params'] : [];
        $meta = is_array($params['_meta'] ?? null) ? $params['_meta'] : [];
        $modernVersion = isset($meta[self::META_VERSION]) && is_string($meta[self::META_VERSION]) ? $meta[self::META_VERSION] : null;
        $headerVersion = $headers['mcp-protocol-version'] ?? null;
        $client = self::clientName($meta[self::META_CLIENT] ?? ($params['clientInfo'] ?? null), $headers['user-agent'] ?? null);

        if ($method === 'initialize') {
            $response = $this->initialize($id, $params);
            $this->record($method, null, null, $started, null, $client, $response['body']['result']['protocolVersion'] ?? null);
            return $response;
        }

        $rejection = $this->validateVersion($id, $method, $params, $modernVersion, $headerVersion, $headers);
        if ($rejection !== null) {
            $this->record($method, null, null, $started, $rejection['body']['error']['message'] ?? 'rejected', $client, $modernVersion ?? $headerVersion);
            return $rejection;
        }
        $modern = $modernVersion !== null;
        $version = $modernVersion ?? $headerVersion ?? self::LEGACY_VERSIONS[2];

        switch ($method) {
            case 'ping':
                $response = self::result($id, $modern ? ['resultType' => 'complete'] : new \stdClass());
                break;
            case 'server/discover':
                $response = self::result($id, $this->discover());
                break;
            case 'tools/list':
                $response = self::result($id, $this->listTools($modern));
                break;
            case 'tools/call':
                return $this->callTool($id, $params, $modern, $started, $client, $version);
            default:
                $response = self::error($modern ? 404 : 200, $id, self::METHOD_NOT_FOUND, "Method not found: $method");
        }
        $this->record($method, null, null, $started, $response['body']['error']['message'] ?? null, $client, $version);
        return $response;
    }

    /**
     * @param mixed $id
     * @param array<string, mixed> $params
     * @return array{status: int, body: array<string, mixed>}
     */
    private function initialize($id, array $params): array
    {
        $requested = is_string($params['protocolVersion'] ?? null) ? $params['protocolVersion'] : '';
        return self::result($id, [
            'protocolVersion' => in_array($requested, self::LEGACY_VERSIONS, true) ? $requested : self::LEGACY_VERSIONS[0],
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => ['name' => self::SERVER_NAME, 'title' => 'Gloffer – katalog produktů', 'version' => self::SERVER_VERSION],
            'instructions' => self::instructions(),
        ]);
    }

    /**
     * @param mixed $id
     * @param array<string, mixed> $params
     * @param array<string, string> $headers
     * @return array{status: int, body: array<string, mixed>}|null
     */
    private function validateVersion($id, string $method, array $params, ?string $modernVersion, ?string $headerVersion, array $headers): ?array
    {
        if ($modernVersion === null) {
            if ($headerVersion === self::MODERN_VERSION) {
                return self::error(400, $id, self::HEADER_MISMATCH, 'Header mismatch: MCP-Protocol-Version is ' . self::MODERN_VERSION . ' but params._meta has no protocol version.');
            }
            if ($headerVersion !== null && !in_array($headerVersion, self::LEGACY_VERSIONS, true)) {
                return self::unsupported($id, $headerVersion);
            }
            return null;
        }
        if (!in_array($modernVersion, [self::MODERN_VERSION], true)) {
            return self::unsupported($id, $modernVersion);
        }
        if ($headerVersion !== $modernVersion) {
            return self::error(400, $id, self::HEADER_MISMATCH, sprintf("Header mismatch: MCP-Protocol-Version header '%s' does not match body value '%s'.", (string) $headerVersion, $modernVersion));
        }
        if (($headers['mcp-method'] ?? null) !== $method) {
            return self::error(400, $id, self::HEADER_MISMATCH, sprintf("Header mismatch: Mcp-Method header '%s' does not match body value '%s'.", (string) ($headers['mcp-method'] ?? ''), $method));
        }
        if ($method === 'tools/call') {
            $name = self::decodeHeader($headers['mcp-name'] ?? null);
            if ($name === null || $name !== ($params['name'] ?? null)) {
                return self::error(400, $id, self::HEADER_MISMATCH, 'Header mismatch: Mcp-Name header is missing or does not match params.name.');
            }
        }
        return null;
    }

    /** @return array<string, mixed> */
    private function discover(): array
    {
        return [
            'resultType' => 'complete',
            'supportedVersions' => self::supportedVersions(),
            'capabilities' => ['tools' => new \stdClass()],
            '_meta' => ['io.modelcontextprotocol/serverInfo' => ['name' => self::SERVER_NAME, 'version' => self::SERVER_VERSION]],
            'instructions' => self::instructions(),
        ];
    }

    /** @return array<string, mixed> */
    public function listTools(bool $modern = true): array
    {
        $tools = [];
        foreach ($this->tools->all() as $tool) {
            $tools[] = [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'inputSchema' => ToolRegistry::schemaFor($tool),
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ];
        }
        return $modern ? ['resultType' => 'complete', 'tools' => $tools] : ['tools' => $tools];
    }

    /**
     * @param mixed $id
     * @param array<string, mixed> $params
     * @return array{status: int, body: array<string, mixed>}
     */
    private function callTool($id, array $params, bool $modern, float $started, ?string $client, string $version): array
    {
        $name = $params['name'] ?? null;
        $arguments = $params['arguments'] ?? [];
        if (!is_string($name) || $this->tools->get($name) === null) {
            $response = self::error(200, $id, self::INVALID_PARAMS, 'Unknown tool: ' . (is_string($name) ? $name : '(missing name)'));
            $this->record('tools/call', is_string($name) ? $name : null, null, $started, $response['body']['error']['message'], $client, $version);
            return $response;
        }
        if (!is_array($arguments)) {
            $response = self::error(200, $id, self::INVALID_PARAMS, 'params.arguments must be an object.');
            $this->record('tools/call', $name, null, $started, $response['body']['error']['message'], $client, $version);
            return $response;
        }

        $outcome = $this->tools->execute($name, $arguments);
        $result = [
            'content' => [['type' => 'text', 'text' => $outcome['content']]],
            'structuredContent' => $outcome['result'],
            'isError' => $outcome['is_error'],
        ];
        if ($modern) {
            $result = ['resultType' => 'complete'] + $result;
        }
        $this->record('tools/call', $name, $arguments, $started, $outcome['is_error'] ? (string) ($outcome['result']['error'] ?? 'error') : null, $client, $version);
        return self::result($id, $result);
    }

    /**
     * @param mixed $id
     * @return array{status: int, body: array<string, mixed>}
     */
    private static function unsupported($id, string $requested): array
    {
        $response = self::error(400, $id, self::UNSUPPORTED_VERSION, 'Unsupported protocol version');
        $response['body']['error']['data'] = ['supported' => self::supportedVersions(), 'requested' => $requested];
        return $response;
    }

    private static function decodeHeader(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (preg_match('/^=\?base64\?(.*)\?=$/', $value, $m)) {
            $decoded = base64_decode($m[1], true);
            return $decoded === false ? null : $decoded;
        }
        return $value;
    }

    /** @param mixed $info */
    private static function clientName($info, ?string $userAgent): ?string
    {
        if (is_array($info) && is_string($info['name'] ?? null)) {
            return $info['name'] . (is_string($info['version'] ?? null) ? ' ' . $info['version'] : '');
        }
        return $userAgent;
    }

    /** @param array<string, mixed>|null $input */
    private function record(string $method, ?string $tool, ?array $input, float $started, ?string $error, ?string $client, ?string $version): void
    {
        if ($this->log === null) {
            return;
        }
        try {
            $this->log->record($method, $tool, $input, (int) round((microtime(true) - $started) * 1000), $error, $client, $version);
        } catch (\Throwable $e) {
            error_log('[gloffer-chatbot] mcp log failed: ' . $e->getMessage());
        }
    }

    /**
     * @param mixed $id
     * @param array<string, mixed>|\stdClass $result
     * @return array{status: int, body: array<string, mixed>}
     */
    private static function result($id, $result): array
    {
        return ['status' => 200, 'body' => ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]];
    }

    /**
     * @param mixed $id
     * @return array{status: int, body: array<string, mixed>}
     */
    private static function error(int $status, $id, int $code, string $message): array
    {
        return ['status' => $status, 'body' => ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]]];
    }
}
