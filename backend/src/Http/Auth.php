<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Http;

use Comparyo\AiChat\Store\Database;
use PDO;

final class Auth
{
    public const COOKIE = 'gloffer_session';
    private const SESSION_SECONDS = 30 * 24 * 3600;
    private const MAX_FAILURES = 10;
    private const FAILURE_WINDOW_SECONDS = 900;

    private string $password;
    private PDO $pdo;

    public function __construct(string $password, PDO $pdo)
    {
        $this->password = $password;
        $this->pdo = $pdo;
    }

    public function enabled(): bool
    {
        return $this->password !== '';
    }

    public function isAuthenticated(Request $request): bool
    {
        if (!$this->enabled()) {
            return true;
        }
        $authorization = $request->header('authorization') ?? '';
        if (stripos($authorization, 'Bearer ') === 0) {
            $token = trim(substr($authorization, 7));
            return $this->passwordMatches($token) || $this->validOAuthToken($token);
        }
        return $this->validToken($request->cookie(self::COOKIE) ?? '');
    }

    /** @return array{ok: bool, retry_after?: int} */
    public function login(Request $request, string $password): array
    {
        $ip = $request->clientIp();
        $since = gmdate('Y-m-d\TH:i:s\Z', time() - self::FAILURE_WINDOW_SECONDS);
        $this->pdo->prepare('DELETE FROM login_attempts WHERE created_at < :s')->execute(['s' => $since]);

        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = :ip');
        $stmt->execute(['ip' => $ip]);
        if ((int) $stmt->fetchColumn() >= self::MAX_FAILURES) {
            return ['ok' => false, 'retry_after' => self::FAILURE_WINDOW_SECONDS];
        }
        if ($this->passwordMatches($password)) {
            $this->pdo->prepare('DELETE FROM login_attempts WHERE ip = :ip')->execute(['ip' => $ip]);
            return ['ok' => true];
        }
        $this->pdo->prepare('INSERT INTO login_attempts (ip, created_at) VALUES (:ip, :t)')->execute(['ip' => $ip, 't' => Database::now()]);
        return ['ok' => false];
    }

    public function sessionCookie(Request $request): string
    {
        $expires = time() + self::SESSION_SECONDS;
        $token = $expires . '.' . $this->sign((string) $expires);
        return self::cookieHeader($token, $expires, $request->isHttps());
    }

    public function clearCookie(Request $request): string
    {
        return self::cookieHeader('', 1, $request->isHttps());
    }

    private function passwordMatches(string $candidate): bool
    {
        return hash_equals(hash('sha256', $this->password), hash('sha256', $candidate));
    }

    private function validOAuthToken(string $token): bool
    {
        if ($token === '') {
            return false;
        }
        $stmt = $this->pdo->prepare('SELECT 1 FROM oauth_tokens WHERE token_hash = :h AND expires_at > :now');
        $stmt->execute(['h' => hash('sha256', $token), 'now' => time()]);
        return $stmt->fetchColumn() !== false;
    }

    private function validToken(string $token): bool
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2 || !ctype_digit($parts[0]) || (int) $parts[0] < time()) {
            return false;
        }
        return hash_equals($this->sign($parts[0]), $parts[1]);
    }

    private function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, $this->secret() . "\0" . $this->password);
    }

    private function secret(): string
    {
        $stmt = $this->pdo->prepare('SELECT value FROM settings WHERE key = :k');
        $stmt->execute(['k' => 'auth_secret']);
        $secret = $stmt->fetchColumn();
        if (is_string($secret) && $secret !== '') {
            return $secret;
        }
        $secret = bin2hex(random_bytes(32));
        $this->pdo->prepare('INSERT OR IGNORE INTO settings (key, value) VALUES (:k, :v)')->execute(['k' => 'auth_secret', 'v' => $secret]);
        $stmt->execute(['k' => 'auth_secret']);
        return (string) $stmt->fetchColumn();
    }

    private static function cookieHeader(string $value, int $expires, bool $secure): string
    {
        return sprintf(
            '%s=%s; Expires=%s; Path=/; HttpOnly; SameSite=Lax%s',
            self::COOKIE,
            rawurlencode($value),
            gmdate('D, d M Y H:i:s \G\M\T', $expires),
            $secure ? '; Secure' : ''
        );
    }
}
