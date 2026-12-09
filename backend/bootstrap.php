<?php

declare(strict_types=1);

// Production runs without composer (PHP 8.0 hosting), so the classes load through this autoloader.
spl_autoload_register(static function (string $class): void {
    $prefix = 'Comparyo\\AiChat\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

function app_config(): \Comparyo\AiChat\Config
{
    static $config = null;
    if ($config === null) {
        $config = \Comparyo\AiChat\Config::load(dirname(__DIR__) . '/.env', __DIR__);
    }
    return $config;
}
