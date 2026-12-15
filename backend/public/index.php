<?php

declare(strict_types=1);

use Comparyo\AiChat\Http\Api;
use Comparyo\AiChat\Http\Request;
use Comparyo\AiChat\Services;

require dirname(__DIR__) . '/bootstrap.php';

ini_set('display_errors', '0');

$request = Request::fromGlobals();
if (
    PHP_SAPI === 'cli-server'
    && strncmp($request->path, '/api', 4) !== 0
    && $request->path !== '/mcp'
    && strncmp($request->path, '/.well-known/', 13) !== 0
    && strncmp($request->path, '/oauth/', 7) !== 0
) {
    http_response_code(404);
    echo 'Not found';
    return;
}

try {
    $services = Services::production(app_config());
} catch (\Throwable $e) {
    error_log('[gloffer-chatbot] bootstrap failed: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Aplikaci se nepodařilo spustit (úložiště SQLite).'], JSON_UNESCAPED_UNICODE);
    return;
}

(new Api($services))->handle($request)->send();
