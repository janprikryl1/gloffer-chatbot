<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tests;

use Comparyo\AiChat\Services;
use Comparyo\AiChat\Store\Database;
use Comparyo\AiChat\Tests\Fakes\FakeCatalogRepository;
use Comparyo\AiChat\Tests\Fakes\FakeClaudeClient;

final class TestServices
{
    public static function create(?FakeClaudeClient $claude = null, ?FakeCatalogRepository $catalog = null, string $password = ''): Services
    {
        return Services::build(
            Database::open(':memory:'),
            $catalog ?? new FakeCatalogRepository(),
            $claude ?? new FakeClaudeClient([]),
            dirname(__DIR__) . '/prompts/system_prompt.md',
            $password
        );
    }
}
