<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Http;

use Comparyo\AiChat\Chat\ChatEventSink;
use Comparyo\AiChat\Chat\SseSink;
use Comparyo\AiChat\Claude\ClaudeApiException;
use Comparyo\AiChat\Debug\ModelCatalog;
use Comparyo\AiChat\Mcp\McpServer;
use Comparyo\AiChat\Services;
use Comparyo\AiChat\Store\Settings;

final class Api
{
    private const MAX_MESSAGE_LENGTH = 2000;
    private const DEV_ORIGINS = ['http://localhost:5173', 'http://127.0.0.1:5173'];

    private Services $s;
    /** @var callable(): ChatEventSink */
    private $sinkFactory;

    /** @param (callable(): ChatEventSink)|null $sinkFactory */
    public function __construct(Services $services, ?callable $sinkFactory = null)
    {
        $this->s = $services;
        $this->sinkFactory = $sinkFactory ?? static fn (): ChatEventSink => SseSink::start();
    }

    public function handle(Request $request): Response
    {
        $origin = $request->header('origin');
        if ($origin !== null && strncmp($request->path, '/oauth/', 7) !== 0 && !$this->originAllowed($origin, $request->header('x-forwarded-host') ?? $request->header('host'))) {
            return Response::error(403, 'Origin není povolen.');
        }
        $cors = $origin !== null && in_array($origin, self::DEV_ORIGINS, true)
            ? ['Access-Control-Allow-Origin' => $origin, 'Vary' => 'Origin']
            : [];
        if ($request->method === 'OPTIONS') {
            return new Response(204, null, $cors + [
                'Access-Control-Allow-Methods' => 'GET, POST, PUT, DELETE, OPTIONS',
                'Access-Control-Allow-Headers' => 'Content-Type, Accept, Authorization, MCP-Protocol-Version, Mcp-Method, Mcp-Name',
                'Access-Control-Max-Age' => '600',
            ]);
        }
        if ($cors !== [] && !headers_sent()) {
            foreach ($cors as $name => $value) {
                header("$name: $value");
            }
        }
        if (!self::isPublic($request) && !$this->s->auth->isAuthenticated($request)) {
            return $request->path === '/mcp'
                ? new Response(401, ['error' => 'Chybí nebo nesedí heslo. Pošlete hlavičku Authorization: Bearer <heslo>.'], [
                    'WWW-Authenticate' => sprintf('Bearer realm="gloffer", resource_metadata="%s/.well-known/oauth-protected-resource"', $request->originUrl()),
                ])
                : Response::error(401, 'Nejste přihlášeni.', ['code' => 'unauthorized']);
        }
        try {
            return $this->router()->dispatch($request);
        } catch (\Throwable $e) {
            $this->s->errors->record('api ' . $request->path, sprintf('%s in %s:%d', $e->getMessage(), $e->getFile(), $e->getLine()));
            return Response::error(500, 'Interní chyba serveru.');
        }
    }

    private static function isPublic(Request $request): bool
    {
        return in_array($request->path, [
            '/api/health',
            '/api/auth',
            '/api/login',
            '/api/logout',
            '/.well-known/oauth-protected-resource',
            '/.well-known/oauth-protected-resource/mcp',
            '/.well-known/oauth-authorization-server',
            '/.well-known/openid-configuration',
            '/oauth/register',
            '/oauth/authorize',
            '/oauth/token',
        ], true);
    }

    private function originAllowed(string $origin, ?string $host): bool
    {
        $originHost = parse_url($origin, PHP_URL_HOST);
        if (!is_string($originHost)) {
            return false;
        }
        if (in_array($originHost, ['localhost', '127.0.0.1', '[::1]', '::1'], true)) {
            return true;
        }
        $originPort = parse_url($origin, PHP_URL_PORT);
        $hostWithPort = $originHost . ($originPort !== null ? ':' . $originPort : '');
        return $host !== null && (strcasecmp($host, $hostWithPort) === 0 || strcasecmp($host, $originHost) === 0);
    }

    private function router(): Router
    {
        $r = new Router();
        $r->add('GET', '/api/health', fn (): Response => Response::json(['ok' => true]));
        $r->add('GET', '/api/auth', fn (Request $q): Response => Response::json([
            'required' => $this->s->auth->enabled(),
            'authenticated' => $this->s->auth->isAuthenticated($q),
        ]));
        $r->add('POST', '/api/login', fn (Request $q): Response => $this->login($q));
        $r->add('POST', '/api/logout', fn (Request $q): Response => new Response(200, ['ok' => true], ['Set-Cookie' => $this->s->auth->clearCookie($q)]));
        $r->add('GET', '/api/status', fn (): Response => $this->status());
        $r->add('GET', '/api/settings', fn (): Response => $this->getSettings());
        $r->add('PUT', '/api/settings', fn (Request $q): Response => $this->putSettings($q));
        $r->add('POST', '/api/settings/test', fn (Request $q): Response => $this->testSettings($q));
        $r->add('GET', '/api/models', fn (): Response => $this->models());
        $r->add('GET', '/api/tools', fn (): Response => $this->tools());
        $r->add('POST', '/api/tools/{name}/run', fn (Request $q, array $p): Response => $this->runTool($q, $p['name']));
        $r->add('POST', '/api/chat', fn (Request $q): Response => $this->chat($q));
        $r->add('GET', '/api/conversations', fn (Request $q): Response => $this->conversations($q));
        $r->add('DELETE', '/api/conversations', fn (): Response => Response::json(['deleted' => $this->s->conversations->deleteAll()]));
        $r->add('GET', '/api/conversations/{id}', fn (Request $q, array $p): Response => $this->conversation($p['id']));
        $r->add('DELETE', '/api/conversations/{id}', fn (Request $q, array $p): Response => $this->s->conversations->delete($p['id'])
            ? Response::json(['deleted' => 1]) : Response::error(404, 'Konverzace neexistuje.'));
        $r->add('GET', '/api/usage', fn (Request $q): Response => Response::json($this->s->conversations->usage(self::intQuery($q, 'days', 30, 1, 365))));
        $r->add('GET', '/api/mcp-log', fn (Request $q): Response => Response::json(['calls' => $this->s->mcpLog->recent(self::intQuery($q, 'limit', 100, 1, 500))]));
        $r->add('POST', '/mcp', fn (Request $q): Response => $this->mcp($q));
        $r->add('GET', '/mcp', fn (): Response => new Response(405, null, ['Allow' => 'POST']));
        $r->add('DELETE', '/mcp', fn (): Response => new Response(405, null, ['Allow' => 'POST']));
        $r->add('GET', '/.well-known/oauth-protected-resource', fn (Request $q): Response => $this->s->oauth->protectedResourceMetadata($q));
        $r->add('GET', '/.well-known/oauth-protected-resource/mcp', fn (Request $q): Response => $this->s->oauth->protectedResourceMetadata($q));
        $r->add('GET', '/.well-known/oauth-authorization-server', fn (Request $q): Response => $this->s->oauth->authorizationServerMetadata($q));
        $r->add('GET', '/.well-known/openid-configuration', fn (Request $q): Response => $this->s->oauth->authorizationServerMetadata($q));
        $r->add('POST', '/oauth/register', fn (Request $q): Response => $this->s->oauth->register($q));
        $r->add('GET', '/oauth/authorize', fn (Request $q): Response => $this->s->oauth->authorizeForm($q));
        $r->add('POST', '/oauth/authorize', fn (Request $q): Response => $this->s->oauth->authorizeSubmit($q));
        $r->add('POST', '/oauth/token', fn (Request $q): Response => $this->s->oauth->token($q));
        return $r;
    }

    private function login(Request $request): Response
    {
        if (!$this->s->auth->enabled()) {
            return Response::json(['ok' => true]);
        }
        $input = $request->json();
        $password = is_array($input) && is_string($input['password'] ?? null) ? $input['password'] : '';
        $result = $this->s->auth->login($request, $password);
        if (isset($result['retry_after'])) {
            return new Response(429, ['error' => 'Příliš mnoho pokusů. Zkuste to znovu za 15 minut.'], ['Retry-After' => (string) $result['retry_after']]);
        }
        if (!$result['ok']) {
            return Response::error(401, 'Nesprávné heslo.');
        }
        return new Response(200, ['ok' => true], ['Set-Cookie' => $this->s->auth->sessionCookie($request)]);
    }

    private function status(): Response
    {
        $db = ['ok' => false, 'error' => null] + $this->s->dbInfo;
        $started = microtime(true);
        try {
            if ($this->s->pingCatalog !== null) {
                ($this->s->pingCatalog)();
            }
            $db['ok'] = true;
        } catch (\Throwable $e) {
            $db['error'] = self::dbErrorMessage($e);
        }
        $db['ms'] = (int) round((microtime(true) - $started) * 1000);
        $settings = $this->s->settings->load();

        return Response::json([
            'ok' => $db['ok'] && $this->s->apiKeyConfigured,
            'db' => $db,
            'api_key_configured' => $this->s->apiKeyConfigured,
            'php_version' => PHP_VERSION,
            'model' => $settings->model,
            'effort' => $settings->effort,
            'conversations' => $this->s->conversations->count(),
            'messages_today' => $this->s->conversations->userMessagesToday(),
            'daily_message_limit' => $settings->dailyMessageLimit,
            'mcp_protocol_versions' => McpServer::supportedVersions(),
            'last_error' => $this->s->errors->last(),
        ]);
    }

    private static function dbErrorMessage(\Throwable $e): string
    {
        $message = $e->getMessage();
        if (stripos($message, 'timed out') !== false || stripos($message, 'connect') !== false || stripos($message, 'Connection refused') !== false) {
            return 'Databáze katalogu není dostupná. Server je přístupný jen ze školní sítě nebo přes VPN. (' . mb_substr($message, 0, 200) . ')';
        }
        return mb_substr($message, 0, 300);
    }

    private function getSettings(): Response
    {
        $defaults = new Settings();
        return Response::json([
            'settings' => $this->s->settings->load()->toArray(),
            'defaults' => $defaults->toArray(),
            'ranges' => Settings::ranges(),
            'efforts' => Settings::EFFORTS,
            'fallback_models' => Settings::FALLBACK_MODELS,
        ]);
    }

    private function putSettings(Request $request): Response
    {
        $input = $request->json();
        if ($input === null) {
            return Response::error(400, 'Tělo požadavku musí být JSON objekt.');
        }
        $settings = $this->s->settings->load();
        $errors = $settings->apply($input);
        if ($errors !== []) {
            return Response::error(422, 'Nastavení obsahuje neplatné hodnoty.', ['fields' => $errors]);
        }
        $this->s->settings->save($settings);
        return Response::json(['settings' => $settings->toArray()]);
    }

    private function testSettings(Request $request): Response
    {
        $input = $request->json();
        if ($input === null) {
            return Response::error(400, 'Tělo požadavku musí být JSON objekt.');
        }
        $save = ($input['save'] ?? false) === true;
        unset($input['save']);
        $settings = $this->s->settings->load();
        $errors = $settings->apply($input);
        if ($errors !== []) {
            return Response::error(422, 'Nastavení obsahuje neplatné hodnoty.', ['fields' => $errors]);
        }
        $test = $this->s->modelTester->test($settings);
        $saved = false;
        if ($save && $test['ok']) {
            $this->s->settings->save($settings);
            $saved = true;
        }
        return Response::json(['test' => $test, 'saved' => $saved, 'settings' => $saved ? $settings->toArray() : $this->s->settings->load()->toArray()]);
    }

    private function models(): Response
    {
        $current = $this->s->settings->load()->model;
        $models = [];
        $error = null;
        try {
            if ($this->s->models === null) {
                throw new ClaudeApiException('Models API is not available', null, 'configuration_error');
            }
            $models = $this->s->models->available();
        } catch (ClaudeApiException $e) {
            $error = $e->errorType() === 'configuration_error'
                ? 'Seznam modelů nelze načíst: chybí ANTHROPIC_API_KEY.'
                : 'Seznam modelů se nepodařilo načíst z Anthropic API: ' . mb_substr($e->getMessage(), 0, 200);
        }
        return Response::json(['current' => $current, 'models' => $models, 'prices' => ModelCatalog::prices(), 'error' => $error]);
    }

    private function tools(): Response
    {
        $tools = [];
        foreach ($this->s->tools->all() as $tool) {
            $tools[] = [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'input_schema' => \Comparyo\AiChat\Tools\ToolRegistry::schemaFor($tool),
                'status_label' => $tool->statusLabel(),
            ];
        }
        return Response::json(['tools' => $tools]);
    }

    private function runTool(Request $request, string $name): Response
    {
        if ($this->s->tools->get($name) === null) {
            return Response::error(404, "Nástroj \"$name\" neexistuje.");
        }
        $input = $request->json();
        if ($input === null) {
            return Response::error(400, 'Vstup musí být JSON objekt.');
        }
        $outcome = $this->s->tools->execute($name, $input);
        return Response::json(['tool' => $name, 'input' => $input === [] ? new \stdClass() : $input, 'result' => $outcome['result'], 'is_error' => $outcome['is_error'], 'duration_ms' => $outcome['duration_ms']]);
    }

    private function chat(Request $request): Response
    {
        $input = $request->json();
        $message = is_array($input) && is_string($input['message'] ?? null) ? trim($input['message']) : '';
        if ($message === '' || mb_strlen($message) > self::MAX_MESSAGE_LENGTH) {
            return Response::error(400, 'Zpráva musí mít 1 až ' . self::MAX_MESSAGE_LENGTH . ' znaků.');
        }
        $conversationId = is_string($input['conversation_id'] ?? null) ? $input['conversation_id'] : null;

        @set_time_limit(300);
        ignore_user_abort(true);
        $sink = ($this->sinkFactory)();
        $settings = $this->s->settings->load();

        if ($this->s->conversations->userMessagesToday() >= $settings->dailyMessageLimit) {
            $sink->send('error', ['code' => 'daily_limit', 'message' => "Dnešní limit {$settings->dailyMessageLimit} zpráv pro ukázkový chat je vyčerpán. Zkuste to prosím zítra."]);
            return Response::streamed();
        }

        $conversationId = $this->s->conversations->resolve($conversationId);
        $sink->send('conversation', ['id' => $conversationId]);
        $history = $this->s->conversations->history($conversationId, $settings->historyMessages);
        $this->s->conversations->addUserMessage($conversationId, $message);

        $started = microtime(true);
        $result = null;
        try {
            $result = $this->s->chat->respond($message, $history, $settings, $sink);
            $latency = (int) round((microtime(true) - $started) * 1000);
            $cost = ModelCatalog::cost($result->model, $result->inputTokens, $result->outputTokens, $result->cacheReadTokens, $result->cacheCreationTokens);
            $this->s->conversations->addAssistantMessage($conversationId, $result->text, $result->usage() + [
                'model' => $result->model,
                'cost' => $cost,
                'latency_ms' => $latency,
                'stop_reason' => $result->stopReason,
                'stop_details' => $result->stopDetails,
                'thinking' => $result->thinking === '' ? null : $result->thinking,
                'tool_calls' => $result->toolCalls,
                'tool_rounds' => $result->toolRounds,
                'fallback' => $result->fallbacks === [] ? null : $result->fallbacks,
            ]);
            $sink->send('done', [
                'conversation_id' => $conversationId,
                'model' => $result->model,
                'stop_reason' => $result->stopReason,
                'usage' => $result->usage(),
                'cost' => $cost,
                'latency_ms' => $latency,
                'tool_rounds' => $result->toolRounds,
                'requests' => $result->requests,
                'fallback' => $result->fallbacks === [] ? null : $result->fallbacks,
            ]);
        } catch (\Throwable $e) {
            $userMessage = $e instanceof ClaudeApiException ? $e->userMessage() : 'Omlouváme se, při zpracování dotazu došlo k chybě.';
            $this->s->errors->record('chat', $e->getMessage());
            $this->s->conversations->addAssistantMessage($conversationId, '', [
                'model' => $settings->model,
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'error' => mb_substr($e->getMessage(), 0, 1000),
            ]);
            $sink->send('error', ['code' => $e instanceof ClaudeApiException ? $e->errorType() : 'internal_error', 'message' => $userMessage]);
        }
        return Response::streamed();
    }

    private function conversations(Request $request): Response
    {
        $limit = self::intQuery($request, 'limit', 50, 1, 200);
        $offset = self::intQuery($request, 'offset', 0, 0, 1000000);
        return Response::json([
            'conversations' => $this->s->conversations->list($limit, $offset),
            'total' => $this->s->conversations->count(),
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    private function conversation(string $id): Response
    {
        $detail = preg_match('/^[a-f0-9]{32}$/', $id) ? $this->s->conversations->detail($id) : null;
        return $detail === null ? Response::error(404, 'Konverzace neexistuje.') : Response::json($detail);
    }

    private function mcp(Request $request): Response
    {
        $result = $this->s->mcp->handle($request->headers, $request->body);
        return new Response($result['status'], $result['body']);
    }

    private static function intQuery(Request $request, string $key, int $default, int $min, int $max): int
    {
        $value = $request->query[$key] ?? null;
        if ($value === null || !preg_match('/^\d+$/', $value)) {
            return $default;
        }
        return max($min, min($max, (int) $value));
    }
}
