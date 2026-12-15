<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Http;

use Comparyo\AiChat\Store\Database;
use PDO;

final class OAuthServer
{
    private const CODE_TTL_SECONDS = 300;
    private const ACCESS_TTL_SECONDS = 7 * 24 * 3600;
    private const REFRESH_TTL_SECONDS = 90 * 24 * 3600;
    private const SCOPE = 'mcp:tools';

    private PDO $pdo;
    private Auth $auth;

    public function __construct(PDO $pdo, Auth $auth)
    {
        $this->pdo = $pdo;
        $this->auth = $auth;
    }

    public function protectedResourceMetadata(Request $request): Response
    {
        $origin = $request->originUrl();
        return Response::json([
            'resource' => $origin . '/mcp',
            'authorization_servers' => [$origin],
            'bearer_methods_supported' => ['header'],
            'scopes_supported' => [self::SCOPE],
        ]);
    }

    public function authorizationServerMetadata(Request $request): Response
    {
        $origin = $request->originUrl();
        return Response::json([
            'issuer' => $origin,
            'authorization_endpoint' => $origin . '/oauth/authorize',
            'token_endpoint' => $origin . '/oauth/token',
            'registration_endpoint' => $origin . '/oauth/register',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
            'code_challenge_methods_supported' => ['S256'],
            'scopes_supported' => [self::SCOPE],
        ]);
    }

    public function register(Request $request): Response
    {
        $body = $request->json();
        if ($body === null) {
            return self::oauthError(400, 'invalid_client_metadata', 'Neplatný JSON požadavek.');
        }
        $redirectUris = $body['redirect_uris'] ?? null;
        if (!is_array($redirectUris) || $redirectUris === []) {
            return self::oauthError(400, 'invalid_redirect_uri', 'Pole redirect_uris je povinné.');
        }
        $cleanUris = [];
        foreach ($redirectUris as $uri) {
            if (!is_string($uri) || !self::validRedirectUri($uri)) {
                return self::oauthError(400, 'invalid_redirect_uri', 'Neplatná redirect_uri.');
            }
            $cleanUris[] = $uri;
        }

        $authMethod = is_string($body['token_endpoint_auth_method'] ?? null) ? $body['token_endpoint_auth_method'] : 'none';
        if (!in_array($authMethod, ['none', 'client_secret_post', 'client_secret_basic'], true)) {
            $authMethod = 'none';
        }

        $clientName = is_string($body['client_name'] ?? null) ? mb_substr(trim($body['client_name']), 0, 120) : 'MCP klient';
        $clientId = bin2hex(random_bytes(16));
        $clientSecret = $authMethod === 'none' ? null : bin2hex(random_bytes(24));
        $secretHash = $clientSecret === null ? null : hash('sha256', $clientSecret);

        $stmt = $this->pdo->prepare(
            'INSERT INTO oauth_clients (client_id, client_secret_hash, client_name, redirect_uris, token_endpoint_auth_method, created_at)
             VALUES (:id, :sh, :name, :uris, :am, :at)'
        );
        $stmt->execute([
            'id' => $clientId,
            'sh' => $secretHash,
            'name' => $clientName,
            'uris' => json_encode($cleanUris, JSON_UNESCAPED_SLASHES),
            'am' => $authMethod,
            'at' => Database::now(),
        ]);

        $response = [
            'client_id' => $clientId,
            'client_id_issued_at' => time(),
            'redirect_uris' => $cleanUris,
            'client_name' => $clientName,
            'token_endpoint_auth_method' => $authMethod,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
        ];
        if ($clientSecret !== null) {
            $response['client_secret'] = $clientSecret;
            $response['client_secret_expires_at'] = 0;
        }
        return Response::json($response, 201);
    }

    public function authorizeForm(Request $request): Response
    {
        $checked = $this->validateAuthorizeParams($request->query);
        if (isset($checked['error'])) {
            return Response::html(self::errorHtml($checked['error']), 400);
        }
        return Response::html(self::formHtml($checked['client'], $checked['params'], $this->auth->enabled(), null));
    }

    public function authorizeSubmit(Request $request): Response
    {
        parse_str($request->body, $form);
        $params = [];
        foreach ($form as $k => $v) {
            if (is_string($k) && is_string($v)) {
                $params[$k] = $v;
            }
        }
        $checked = $this->validateAuthorizeParams($params);
        if (isset($checked['error'])) {
            return Response::html(self::errorHtml($checked['error']), 400);
        }

        if ($this->auth->enabled()) {
            $result = $this->auth->login($request, $params['password'] ?? '');
            if (!$result['ok']) {
                $status = isset($result['retry_after']) ? 429 : 401;
                $msg = isset($result['retry_after'])
                    ? 'Příliš mnoho neúspěšných pokusů. Zkuste to prosím za chvíli.'
                    : 'Nesprávné heslo.';
                return Response::html(self::formHtml($checked['client'], $checked['params'], true, $msg), $status);
            }
        }

        $this->pdo->prepare('DELETE FROM oauth_codes WHERE expires_at < :now')->execute(['now' => time()]);

        $code = bin2hex(random_bytes(24));
        $stmt = $this->pdo->prepare(
            'INSERT INTO oauth_codes (code_hash, client_id, redirect_uri, code_challenge, scope, expires_at)
             VALUES (:ch, :cid, :ru, :cc, :sc, :exp)'
        );
        $stmt->execute([
            'ch' => hash('sha256', $code),
            'cid' => $checked['params']['client_id'],
            'ru' => $checked['params']['redirect_uri'],
            'cc' => $checked['params']['code_challenge'],
            'sc' => $checked['params']['scope'] !== '' ? $checked['params']['scope'] : self::SCOPE,
            'exp' => time() + self::CODE_TTL_SECONDS,
        ]);

        $location = self::appendQuery($checked['params']['redirect_uri'], array_filter([
            'code' => $code,
            'state' => $checked['params']['state'],
        ], static fn (string $v): bool => $v !== ''));

        return new Response(302, null, ['Location' => $location]);
    }

    public function token(Request $request): Response
    {
        $params = self::parseTokenParams($request);
        if ($params === null) {
            return self::oauthError(400, 'invalid_request', 'Neplatné tělo požadavku.');
        }

        [$clientId, $clientSecret] = self::extractClientCredentials($request, $params);
        if ($clientId === '') {
            return self::oauthError(401, 'invalid_client', 'Chybí client_id.');
        }
        $client = $this->findClient($clientId);
        if ($client === null) {
            return self::oauthError(401, 'invalid_client', 'Neznámý klient.');
        }
        if (is_string($client['client_secret_hash']) && $client['client_secret_hash'] !== '') {
            if ($clientSecret === '' || !hash_equals($client['client_secret_hash'], hash('sha256', $clientSecret))) {
                return self::oauthError(401, 'invalid_client', 'Neplatné client_secret.');
            }
        }

        $grantType = $params['grant_type'] ?? '';
        if ($grantType === 'authorization_code') {
            return $this->exchangeCode($clientId, $params);
        }
        if ($grantType === 'refresh_token') {
            return $this->refreshToken($clientId, $params);
        }
        return self::oauthError(400, 'unsupported_grant_type', 'Nepodporovaný grant_type.');
    }

    /**
     * @param array<string, string> $params
     */
    private function exchangeCode(string $clientId, array $params): Response
    {
        $code = $params['code'] ?? '';
        $redirectUri = $params['redirect_uri'] ?? '';
        $verifier = $params['code_verifier'] ?? '';
        if ($code === '' || $redirectUri === '' || $verifier === '') {
            return self::oauthError(400, 'invalid_request', 'Chybí code, redirect_uri nebo code_verifier.');
        }

        $codeHash = hash('sha256', $code);
        $stmt = $this->pdo->prepare('SELECT * FROM oauth_codes WHERE code_hash = :ch');
        $stmt->execute(['ch' => $codeHash]);
        $row = $stmt->fetch();
        $this->pdo->prepare('DELETE FROM oauth_codes WHERE code_hash = :ch')->execute(['ch' => $codeHash]);

        if (!is_array($row) || (int) $row['expires_at'] < time()) {
            return self::oauthError(400, 'invalid_grant', 'Autorizační kód je neplatný nebo vypršel.');
        }
        if ($row['client_id'] !== $clientId || $row['redirect_uri'] !== $redirectUri) {
            return self::oauthError(400, 'invalid_grant', 'Autorizační kód neodpovídá klientovi.');
        }
        $expectedChallenge = self::base64Url(hash('sha256', $verifier, true));
        if (!hash_equals((string) $row['code_challenge'], $expectedChallenge)) {
            return self::oauthError(400, 'invalid_grant', 'PKCE ověření (code_verifier) selhalo.');
        }

        return $this->issueTokens($clientId, (string) $row['scope']);
    }

    /**
     * @param array<string, string> $params
     */
    private function refreshToken(string $clientId, array $params): Response
    {
        $refresh = $params['refresh_token'] ?? '';
        if ($refresh === '') {
            return self::oauthError(400, 'invalid_request', 'Chybí refresh_token.');
        }

        $refreshHash = hash('sha256', $refresh);
        $stmt = $this->pdo->prepare('SELECT * FROM oauth_tokens WHERE refresh_hash = :rh');
        $stmt->execute(['rh' => $refreshHash]);
        $row = $stmt->fetch();
        if (!is_array($row) || $row['client_id'] !== $clientId || (int) $row['refresh_expires_at'] < time()) {
            return self::oauthError(400, 'invalid_grant', 'Refresh token je neplatný nebo vypršel.');
        }
        $this->pdo->prepare('DELETE FROM oauth_tokens WHERE refresh_hash = :rh')->execute(['rh' => $refreshHash]);

        return $this->issueTokens($clientId, (string) $row['scope']);
    }

    private function issueTokens(string $clientId, string $scope): Response
    {
        $now = time();
        $this->pdo->prepare('DELETE FROM oauth_tokens WHERE refresh_expires_at < :now')->execute(['now' => $now]);

        $accessToken = bin2hex(random_bytes(32));
        $refreshToken = bin2hex(random_bytes(32));

        $stmt = $this->pdo->prepare(
            'INSERT INTO oauth_tokens (token_hash, refresh_hash, client_id, scope, expires_at, refresh_expires_at)
             VALUES (:th, :rh, :cid, :sc, :exp, :rexp)'
        );
        $stmt->execute([
            'th' => hash('sha256', $accessToken),
            'rh' => hash('sha256', $refreshToken),
            'cid' => $clientId,
            'sc' => $scope,
            'exp' => $now + self::ACCESS_TTL_SECONDS,
            'rexp' => $now + self::REFRESH_TTL_SECONDS,
        ]);

        return Response::json([
            'access_token' => $accessToken,
            'token_type' => 'Bearer',
            'expires_in' => self::ACCESS_TTL_SECONDS,
            'refresh_token' => $refreshToken,
            'scope' => $scope,
        ]);
    }

    /**
     * @param array<string, string> $query
     * @return array{error?: string, client?: array<string, mixed>, params?: array<string, string>}
     */
    private function validateAuthorizeParams(array $query): array
    {
        $clientId = $query['client_id'] ?? '';
        $redirectUri = $query['redirect_uri'] ?? '';
        $responseType = $query['response_type'] ?? '';
        $codeChallenge = $query['code_challenge'] ?? '';
        $codeChallengeMethod = $query['code_challenge_method'] ?? '';

        if ($clientId === '' || $redirectUri === '') {
            return ['error' => 'Chybí povinné parametry client_id nebo redirect_uri.'];
        }
        $client = $this->findClient($clientId);
        if ($client === null) {
            return ['error' => 'Neznámý OAuth klient. Zkuste konektor v ChatGPT přidat znovu.'];
        }
        $allowedUris = json_decode((string) $client['redirect_uris'], true);
        if (!is_array($allowedUris) || !in_array($redirectUri, $allowedUris, true)) {
            return ['error' => 'Nepovolená adresa přesměrování (redirect_uri).'];
        }
        if ($responseType !== 'code') {
            return ['error' => 'Nepodporovaný response_type (očekává se code).'];
        }
        if ($codeChallenge === '' || $codeChallengeMethod !== 'S256') {
            return ['error' => 'Je vyžadováno PKCE zabezpečení metodou S256.'];
        }

        return [
            'client' => $client,
            'params' => [
                'client_id' => $clientId,
                'redirect_uri' => $redirectUri,
                'response_type' => $responseType,
                'code_challenge' => $codeChallenge,
                'code_challenge_method' => $codeChallengeMethod,
                'state' => $query['state'] ?? '',
                'scope' => $query['scope'] ?? self::SCOPE,
            ],
        ];
    }

    /** @return array<string, mixed>|null */
    private function findClient(string $clientId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM oauth_clients WHERE client_id = :id');
        $stmt->execute(['id' => $clientId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    private static function validRedirectUri(string $uri): bool
    {
        $parts = parse_url($uri);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return false;
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        if ($scheme === 'https') {
            return true;
        }
        return $scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
    }

    /** @return array<string, string>|null */
    private static function parseTokenParams(Request $request): ?array
    {
        $contentType = strtolower($request->header('content-type') ?? '');
        if (strpos($contentType, 'application/json') !== false) {
            $json = $request->json();
            if ($json === null) {
                return null;
            }
            $out = [];
            foreach ($json as $k => $v) {
                if (is_string($k) && is_string($v)) {
                    $out[$k] = $v;
                }
            }
            return $out;
        }
        parse_str($request->body, $form);
        $out = [];
        foreach ($form as $k => $v) {
            if (is_string($k) && is_string($v)) {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    /**
     * @param array<string, string> $params
     * @return array{0: string, 1: string}
     */
    private static function extractClientCredentials(Request $request, array $params): array
    {
        $auth = $request->header('authorization') ?? '';
        if (stripos($auth, 'Basic ') === 0) {
            $decoded = base64_decode(trim(substr($auth, 6)), true);
            if (is_string($decoded) && strpos($decoded, ':') !== false) {
                [$id, $secret] = explode(':', $decoded, 2);
                return [urldecode($id), urldecode($secret)];
            }
        }
        return [$params['client_id'] ?? '', $params['client_secret'] ?? ''];
    }

    /** @param array<string, string> $query */
    private static function appendQuery(string $url, array $query): string
    {
        if ($query === []) {
            return $url;
        }
        $separator = strpos($url, '?') === false ? '?' : '&';
        return $url . $separator . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function oauthError(int $status, string $code, string $description): Response
    {
        return Response::json(['error' => $code, 'error_description' => $description], $status);
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * @param array<string, mixed> $client
     * @param array<string, string> $params
     */
    private static function formHtml(array $client, array $params, bool $passwordRequired, ?string $error): string
    {
        $clientName = self::escape((string) ($client['client_name'] ?: 'MCP klient'));
        $hidden = '';
        foreach ($params as $k => $v) {
            $hidden .= '<input type="hidden" name="' . self::escape($k) . '" value="' . self::escape($v) . '">';
        }
        $errorBlock = $error === null ? '' : '<p class="err">' . self::escape($error) . '</p>';
        $passwordField = $passwordRequired
            ? '<label for="pw">Heslo aplikace</label><input id="pw" name="password" type="password" autocomplete="current-password" required autofocus>'
            : '';

        return <<<HTML
<!doctype html>
<html lang="cs">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Povolit přístup – Gloffer MCP</title>
<style>
  body { font-family: system-ui, -apple-system, sans-serif; background: #0f172a; color: #e2e8f0; display: grid; place-items: center; min-height: 100vh; margin: 0; padding: 16px; }
  .card { background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 28px; max-width: 400px; width: 100%; box-shadow: 0 20px 40px rgba(0,0,0,.35); }
  h1 { font-size: 1.25rem; margin: 0 0 8px; }
  p { color: #94a3b8; font-size: .95rem; line-height: 1.5; margin: 0 0 20px; }
  strong { color: #f8fafc; }
  label { display: block; font-size: .875rem; margin-bottom: 6px; color: #cbd5e1; }
  input[type=password] { width: 100%; box-sizing: border-box; padding: 10px 12px; border-radius: 8px; border: 1px solid #475569; background: #0f172a; color: #f8fafc; font-size: 1rem; margin-bottom: 16px; }
  button { width: 100%; padding: 10px 16px; border: 0; border-radius: 8px; background: #3b82f6; color: #fff; font-size: 1rem; font-weight: 600; cursor: pointer; }
  button:hover { background: #2563eb; }
  .err { background: #7f1d1d; color: #fecaca; padding: 10px 12px; border-radius: 8px; font-size: .9rem; margin-bottom: 16px; }
</style>
</head>
<body>
  <form class="card" method="post" action="/oauth/authorize">
    <h1>Gloffer – katalog produktů</h1>
    <p>Aplikace <strong>{$clientName}</strong> žádá o přístup ke čtení produktového katalogu přes MCP.</p>
    {$errorBlock}
    {$hidden}
    {$passwordField}
    <button type="submit">Povolit přístup</button>
  </form>
</body>
</html>
HTML;
    }

    private static function errorHtml(string $message): string
    {
        $escaped = self::escape($message);
        return <<<HTML
<!doctype html>
<html lang="cs">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Chyba autorizace</title></head>
<body style="font-family:system-ui,sans-serif;background:#0f172a;color:#e2e8f0;display:grid;place-items:center;min-height:100vh;margin:0;padding:16px">
  <div style="background:#1e293b;border:1px solid #334155;border-radius:12px;padding:24px;max-width:420px">
    <h1 style="font-size:1.15rem;margin:0 0 8px">Chyba OAuth autorizace</h1>
    <p style="color:#fca5a5;margin:0">{$escaped}</p>
  </div>
</body>
</html>
HTML;
    }
}
