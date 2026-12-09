<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Chat;

final class SseSink implements ChatEventSink
{
    public static function start(): self
    {
        // Every buffering layer in front of the client would deliver the answer in one piece.
        @ini_set('zlib.output_compression', '0');
        @ini_set('output_buffering', '0');
        @ini_set('implicit_flush', '1');
        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-transform');
        header('X-Accel-Buffering: no');
        header('Content-Encoding: identity');
        // Padding pushes past proxies that wait for a minimum response size.
        echo ':' . str_repeat(' ', 2048) . "\n\n";
        flush();
        return new self();
    }

    public function send(string $event, array $data): void
    {
        echo 'event: ' . $event . "\n";
        echo 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n\n";
        flush();
    }
}
