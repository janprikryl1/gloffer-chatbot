<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tests;

use Comparyo\AiChat\Catalog\CatalogConnection;
use Comparyo\AiChat\Catalog\CategoryTree;
use Comparyo\AiChat\Catalog\PdoCatalogRepository;
use PHPUnit\Framework\TestCase;

final class CatalogTest extends TestCase
{
    public function testEveryRepositoryQueryIsSelect(): void
    {
        $constants = (new \ReflectionClass(PdoCatalogRepository::class))->getConstants();
        $queries = array_filter($constants, static fn (string $name): bool => strncmp($name, 'SQL_', 4) === 0, ARRAY_FILTER_USE_KEY);

        self::assertNotEmpty($queries);
        foreach ($queries as $name => $sql) {
            self::assertMatchesRegularExpression('/^\s*SELECT\s/i', $sql, $name);
            self::assertDoesNotMatchRegularExpression('/\b(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE|CALL|GRANT|LOCK)\b/i', $sql, $name);
            self::assertStringNotContainsString(';', $sql, $name);
        }
        foreach (array_diff_key($constants, $queries) as $name => $fragment) {
            if (is_string($fragment)) {
                self::assertDoesNotMatchRegularExpression('/\b(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE|CALL)\b/i', $fragment, $name);
            }
        }
    }

    public function testConnectionGuardRefusesWrites(): void
    {
        CatalogConnection::assertReadOnly('SELECT 1');
        foreach (['DELETE FROM Product', 'UPDATE Product SET Name = 1', 'SELECT 1; DROP TABLE Product', 'CALL clear_all_data_CAUTION()', ' insert into x values (1)'] as $sql) {
            try {
                CatalogConnection::assertReadOnly($sql);
                self::fail("Not refused: $sql");
            } catch (\LogicException $e) {
                self::assertStringContainsString('SELECT', $e->getMessage());
            }
        }
    }

    public function testCategoryTree(): void
    {
        $tree = new CategoryTree([
            ['id' => 1, 'path' => 'Bydlení a nábytek', 'product_count' => 100],
            ['id' => 2, 'path' => 'Bydlení a nábytek > Bytový textil', 'product_count' => 60],
            ['id' => 3, 'path' => 'Bydlení a nábytek > Bytový textil > Závěsy', 'product_count' => 10],
            ['id' => 4, 'path' => 'Bydlení a nábytek > Kuchyně', 'product_count' => 40],
            ['id' => 5, 'path' => 'Knihy', 'product_count' => 90],
        ]);

        self::assertSame(['Bydlení a nábytek', 'Knihy'], array_column($tree->children(null), 'path'));
        self::assertSame(['Bydlení a nábytek > Bytový textil', 'Bydlení a nábytek > Kuchyně'], array_column($tree->children('bydleni a nabytek'), 'path'));
        self::assertTrue($tree->children(null)[0]['has_children']);
        self::assertSame(3, $tree->find('ZÁVĚSY')['id']);
        self::assertSame(2, $tree->find('Bydlení a nábytek>Bytový textil')['id']);
        self::assertNull($tree->find('Neexistuje'));
        self::assertSame([2, 3], $tree->subtreeIds('Bydlení a nábytek > Bytový textil'));
        self::assertSame(['Bydlení a nábytek > Bytový textil > Závěsy'], array_column($tree->search('zaves', 5), 'path'));
    }

    public function testFiltersAreCached(): void
    {
        $catalog = new Fakes\FakeCatalogRepository();
        $services = TestServices::create(null, $catalog);
        $first = $services->tools->execute('get_category_filters', ['category' => 'Závěsy']);
        $catalog->failWith = new \Comparyo\AiChat\Catalog\CatalogException('unavailable', 'down');
        $second = $services->tools->execute('get_category_filters', ['category' => 'Závěsy']);

        self::assertFalse($first['is_error']);
        self::assertSame($first['result'], $second['result']);
        self::assertSame('Barva', $first['result']['properties'][0]['name']);
        self::assertSame('béžové', $first['result']['properties'][0]['top_values'][0]['value']);
    }

    public function testCompareMarksDifferences(): void
    {
        $result = TestServices::create()->tools->execute('compare_products', ['product_ids' => [10, 11, 999]])['result'];

        self::assertSame([999], $result['missing_ids']);
        $rows = array_column($result['rows'], null, 'parameter');
        self::assertTrue($rows['Barva']['differs']);
        self::assertFalse($rows['Materiál']['differs']);
        self::assertNull($rows['Délka']['values']['10']);
        self::assertNull($result['products'][0]['price']);
    }

    public function testUnknownCategorySuggestsAlternatives(): void
    {
        $outcome = TestServices::create()->tools->execute('search_products', ['category' => 'Bytový nábytek textil', 'query' => 'x']);
        self::assertTrue($outcome['is_error']);
        self::assertStringContainsString('list_categories', $outcome['result']['error']);
    }
}
