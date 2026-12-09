<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tests;

use Comparyo\AiChat\Http\Api;
use Comparyo\AiChat\Http\Auth;
use Comparyo\AiChat\Http\Request;
use Comparyo\AiChat\Tests\Fakes\RecordingSink;
use PHPUnit\Framework\TestCase;

final class AuthTest extends TestCase
{
    private const MCP_LIST = '{"jsonrpc":"2.0","id":1,"method":"tools/list"}';

    private function api(): Api
    {
        $sink = new RecordingSink();
        return new Api(TestServices::create(null, null, 'tajne-heslo'), static fn () => $sink);
    }

    private static function cookieFrom(array $headers): string
    {
        self::assertArrayHasKey('Set-Cookie', $headers);
        self::assertStringContainsString('HttpOnly', $headers['Set-Cookie']);
        return explode(';', $headers['Set-Cookie'])[0];
    }

    public function testProtectedRoutesNeedLogin(): void
    {
        $api = $this->api();

        self::assertSame(401, $api->handle(new Request('GET', '/api/status'))->status);
        self::assertSame(401, $api->handle(new Request('GET', '/api/conversations'))->status);
        self::assertSame(200, $api->handle(new Request('GET', '/api/health'))->status);
        $auth = $api->handle(new Request('GET', '/api/auth'));
        self::assertSame(['required' => true, 'authenticated' => false], $auth->data);
    }

    public function testLoginSetsCookieThatOpensTheApi(): void
    {
        $api = $this->api();

        $wrong = $api->handle(new Request('POST', '/api/login', [], [], '{"password":"spatne"}'));
        self::assertSame(401, $wrong->status);
        self::assertArrayNotHasKey('Set-Cookie', $wrong->headers);

        $ok = $api->handle(new Request('POST', '/api/login', [], [], '{"password":"tajne-heslo"}'));
        self::assertSame(200, $ok->status);
        $cookie = self::cookieFrom($ok->headers);

        $status = $api->handle(new Request('GET', '/api/status', [], ['Cookie' => $cookie]));
        self::assertSame(200, $status->status);
        $auth = $api->handle(new Request('GET', '/api/auth', [], ['Cookie' => $cookie]));
        self::assertTrue($auth->data['authenticated']);
    }

    public function testTamperedOrExpiredCookieIsRejected(): void
    {
        $api = $this->api();
        $cookie = self::cookieFrom($api->handle(new Request('POST', '/api/login', [], [], '{"password":"tajne-heslo"}'))->headers);
        [$name, $value] = explode('=', $cookie, 2);
        [$expires, $signature] = explode('.', rawurldecode($value), 2);

        $longer = $name . '=' . ((int) $expires + 1000) . '.' . $signature;
        $expired = $name . '=' . '1000.' . $signature;
        self::assertSame(401, $api->handle(new Request('GET', '/api/status', [], ['Cookie' => $longer]))->status);
        self::assertSame(401, $api->handle(new Request('GET', '/api/status', [], ['Cookie' => $expired]))->status);
    }

    public function testMcpAcceptsBearerToken(): void
    {
        $api = $this->api();

        $denied = $api->handle(new Request('POST', '/mcp', [], ['Content-Type' => 'application/json'], self::MCP_LIST));
        self::assertSame(401, $denied->status);
        self::assertStringStartsWith('Bearer', $denied->headers['WWW-Authenticate']);

        $wrong = $api->handle(new Request('POST', '/mcp', [], ['Authorization' => 'Bearer jine'], self::MCP_LIST));
        self::assertSame(401, $wrong->status);

        $ok = $api->handle(new Request('POST', '/mcp', [], ['Authorization' => 'Bearer tajne-heslo', 'Content-Type' => 'application/json'], self::MCP_LIST));
        self::assertSame(200, $ok->status);
    }

    public function testRepeatedFailuresAreThrottledPerIp(): void
    {
        $api = $this->api();
        $attempt = static fn (string $password, string $ip): int => $api->handle(
            new Request('POST', '/api/login', [], ['X-Real-IP' => $ip], json_encode(['password' => $password]))
        )->status;

        for ($i = 0; $i < 10; $i++) {
            self::assertSame(401, $attempt('spatne', '203.0.113.5'));
        }
        self::assertSame(429, $attempt('tajne-heslo', '203.0.113.5'));
        self::assertSame(200, $attempt('tajne-heslo', '198.51.100.7'));
    }

    public function testEmptyPasswordDisablesProtection(): void
    {
        $sink = new RecordingSink();
        $api = new Api(TestServices::create(), static fn () => $sink);

        self::assertSame(200, $api->handle(new Request('GET', '/api/status'))->status);
        self::assertSame(['required' => false, 'authenticated' => true], $api->handle(new Request('GET', '/api/auth'))->data);
    }

    public function testLogoutClearsCookie(): void
    {
        $response = $this->api()->handle(new Request('POST', '/api/logout'));

        self::assertStringStartsWith(Auth::COOKIE . '=;', $response->headers['Set-Cookie']);
    }
}
