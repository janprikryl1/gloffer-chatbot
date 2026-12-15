<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tests;

use Comparyo\AiChat\Http\Api;
use Comparyo\AiChat\Http\Request;
use Comparyo\AiChat\Tests\Fakes\RecordingSink;
use PHPUnit\Framework\TestCase;

final class OAuthTest extends TestCase
{
    private const MCP_LIST = '{"jsonrpc":"2.0","id":1,"method":"tools/list"}';

    private function api(): Api
    {
        $sink = new RecordingSink();
        return new Api(TestServices::create(null, null, 'tajne-heslo'), static fn () => $sink);
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public function testDiscoveryMetadataAndWwwAuthenticate(): void
    {
        $api = $this->api();
        $headers = ['Host' => 'demo.example', 'X-Forwarded-Proto' => 'https'];

        $denied = $api->handle(new Request('POST', '/mcp', [], $headers + ['Content-Type' => 'application/json'], self::MCP_LIST));
        self::assertSame(401, $denied->status);
        self::assertStringContainsString('resource_metadata="https://demo.example/.well-known/oauth-protected-resource"', $denied->headers['WWW-Authenticate']);

        $prm = $api->handle(new Request('GET', '/.well-known/oauth-protected-resource', [], $headers));
        self::assertSame(200, $prm->status);
        self::assertSame('https://demo.example/mcp', $prm->data['resource']);
        self::assertSame(['https://demo.example'], $prm->data['authorization_servers']);

        $as = $api->handle(new Request('GET', '/.well-known/oauth-authorization-server', [], $headers));
        self::assertSame(200, $as->status);
        self::assertSame('https://demo.example/oauth/authorize', $as->data['authorization_endpoint']);
        self::assertSame('https://demo.example/oauth/token', $as->data['token_endpoint']);
        self::assertSame('https://demo.example/oauth/register', $as->data['registration_endpoint']);
        self::assertSame(['S256'], $as->data['code_challenge_methods_supported']);
    }

    public function testFullPkceFlowAndRefreshToken(): void
    {
        $api = $this->api();
        $redirectUri = 'https://chatgpt.com/connector_platform_oauth_redirect';

        $badReg = $api->handle(new Request('POST', '/oauth/register', [], [], '{"redirect_uris":["http://evil.example/cb"]}'));
        self::assertSame(400, $badReg->status);

        $reg = $api->handle(new Request('POST', '/oauth/register', [], [], json_encode([
            'client_name' => 'ChatGPT',
            'redirect_uris' => [$redirectUri],
        ])));
        self::assertSame(201, $reg->status);
        $clientId = $reg->data['client_id'];

        $verifier = 'super-tajny-pkce-verifier-pro-testovani-delky-alespon-43-znaku';
        $challenge = self::base64Url(hash('sha256', $verifier, true));

        $badForm = $api->handle(new Request('GET', '/oauth/authorize', [
            'client_id' => $clientId,
            'redirect_uri' => 'https://evil.example/cb',
            'response_type' => 'code',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]));
        self::assertSame(400, $badForm->status);

        $form = $api->handle(new Request('GET', '/oauth/authorize', [
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'state' => 'xyz123',
        ]));
        self::assertSame(200, $form->status);
        self::assertStringContainsString('ChatGPT', (string) $form->rawBody);

        $baseForm = [
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'state' => 'xyz123',
        ];

        $wrongPw = $api->handle(new Request('POST', '/oauth/authorize', [], ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query($baseForm + ['password' => 'spatne'])));
        self::assertSame(401, $wrongPw->status);

        $okAuth = $api->handle(new Request('POST', '/oauth/authorize', [], [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Origin' => 'https://tunnel.example',
            'Host' => 'localhost:8080',
        ], http_build_query($baseForm + ['password' => 'tajne-heslo'])));
        self::assertSame(302, $okAuth->status);
        $location = $okAuth->headers['Location'];
        parse_str((string) parse_url($location, PHP_URL_QUERY), $cbQuery);
        self::assertSame('xyz123', $cbQuery['state']);
        self::assertNotEmpty($cbQuery['code']);

        $badVerifier = $api->handle(new Request('POST', '/oauth/token', [], ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query([
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'code' => $cbQuery['code'],
            'code_verifier' => 'spatny-verifier',
        ])));
        self::assertSame(400, $badVerifier->status);
        self::assertSame('invalid_grant', $badVerifier->data['error']);

        // Code is single-use, so obtain a fresh one for the valid exchange
        $okAuth2 = $api->handle(new Request('POST', '/oauth/authorize', [], ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query($baseForm + ['password' => 'tajne-heslo'])));
        parse_str((string) parse_url($okAuth2->headers['Location'], PHP_URL_QUERY), $cbQuery2);

        $tokenRes = $api->handle(new Request('POST', '/oauth/token', [], ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query([
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'code' => $cbQuery2['code'],
            'code_verifier' => $verifier,
        ])));
        self::assertSame(200, $tokenRes->status);
        self::assertSame('Bearer', $tokenRes->data['token_type']);
        $accessToken = $tokenRes->data['access_token'];
        $refreshToken = $tokenRes->data['refresh_token'];

        $mcp = $api->handle(new Request('POST', '/mcp', [], [
            'Authorization' => 'Bearer ' . $accessToken,
            'Content-Type' => 'application/json',
        ], self::MCP_LIST));
        self::assertSame(200, $mcp->status);

        $refreshed = $api->handle(new Request('POST', '/oauth/token', [], ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query([
            'grant_type' => 'refresh_token',
            'client_id' => $clientId,
            'refresh_token' => $refreshToken,
        ])));
        self::assertSame(200, $refreshed->status);
        $mcp2 = $api->handle(new Request('POST', '/mcp', [], [
            'Authorization' => 'Bearer ' . $refreshed->data['access_token'],
            'Content-Type' => 'application/json',
        ], self::MCP_LIST));
        self::assertSame(200, $mcp2->status);
    }
}
