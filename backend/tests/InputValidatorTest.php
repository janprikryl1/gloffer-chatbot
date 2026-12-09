<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tests;

use Comparyo\AiChat\Tools\InputValidator;
use Comparyo\AiChat\Tools\SearchProducts;
use Comparyo\AiChat\Tools\ToolInputException;
use PHPUnit\Framework\TestCase;

final class InputValidatorTest extends TestCase
{
    private function schema(): array
    {
        return (new SearchProducts(TestServices::create()->catalog))->inputSchema();
    }

    public function testRejectsUnknownParameter(): void
    {
        $this->expectException(ToolInputException::class);
        $this->expectExceptionMessage('Neznámý parametr "user_id"');
        InputValidator::validate(['category' => 'Závěsy', 'user_id' => 5], $this->schema());
    }

    public function testRequiresCategory(): void
    {
        $this->expectExceptionMessage('Chybí povinný parametr "category"');
        InputValidator::validate(['query' => 'závěs'], $this->schema());
    }

    public function testLimitRange(): void
    {
        $this->expectExceptionMessage('nejvýše 20');
        InputValidator::validate(['category' => 'Závěsy', 'limit' => 21], $this->schema());
    }

    public function testFilterCountAndShape(): void
    {
        $filters = array_fill(0, 6, ['property' => 'Barva', 'value' => 'bílé']);
        try {
            InputValidator::validate(['category' => 'Závěsy', 'filters' => $filters], $this->schema());
            self::fail('Six filters must be rejected');
        } catch (ToolInputException $e) {
            self::assertStringContainsString('nejvýše 5', $e->getMessage());
        }

        $this->expectExceptionMessage('Neznámý parametr "sql"');
        InputValidator::validate(['category' => 'Závěsy', 'filters' => [['property' => 'Barva', 'value' => 'bílé', 'sql' => '1=1']]], $this->schema());
    }

    public function testNormalisesValidInput(): void
    {
        $valid = InputValidator::validate(['category' => '  Závěsy ', 'limit' => '5'], $this->schema());
        self::assertSame(['category' => 'Závěsy', 'limit' => 5], $valid);
    }

    public function testStringLengthLimit(): void
    {
        $this->expectExceptionMessage('příliš dlouhý');
        InputValidator::validate(['category' => 'Závěsy', 'query' => str_repeat('a', 101)], $this->schema());
    }
}
