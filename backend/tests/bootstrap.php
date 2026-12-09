<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/bootstrap.php';

// Tests exercise failure paths on purpose; keep their error_log lines out of the PHPUnit output.
ini_set('error_log', sys_get_temp_dir() . '/gloffer-chatbot-tests.log');
