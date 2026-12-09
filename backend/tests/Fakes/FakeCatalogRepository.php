<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tests\Fakes;

use Comparyo\AiChat\Catalog\CatalogException;
use Comparyo\AiChat\Catalog\CatalogRepository;

final class FakeCatalogRepository implements CatalogRepository
{
    public ?CatalogException $failWith = null;
    /** @var list<array{categoryId: int, words: list<string>, filters: list<array{property: string, value: string}>, limit: int}> */
    public array $searches = [];

    private const CATEGORIES = [
        1 => 'Bydlení a nábytek',
        2 => 'Bydlení a nábytek > Bytový textil',
        3 => 'Bydlení a nábytek > Bytový textil > Závěsy',
        4 => 'Knihy, filmy a hudba',
    ];

    private const PRODUCTS = [
        10 => ['name' => 'Zatemňovací závěs béžový 140x300 cm', 'category' => 3, 'params' => [['Barva', 'béžové'], ['Materiál', 'Polyester']]],
        11 => ['name' => 'Zatemňovací závěs šedý 140x250 cm', 'category' => 3, 'params' => [['Barva', 'šedé'], ['Materiál', 'Polyester'], ['Délka', '250 cm']]],
        12 => ['name' => 'Kniha o závěsech', 'category' => 4, 'params' => []],
    ];

    public function categories(): array
    {
        $this->guard();
        $result = [];
        foreach (self::CATEGORIES as $id => $path) {
            $result[] = ['id' => $id, 'path' => $path];
        }
        return $result;
    }

    public function categoryProductCounts(): array
    {
        $this->guard();
        return [1 => 2, 2 => 2, 3 => 2, 4 => 1];
    }

    public function properties(array $categoryIds): array
    {
        $this->guard();
        return in_array(3, $categoryIds, true)
            ? [['property_id' => 100, 'name' => 'Barva', 'value_count' => 2], ['property_id' => 101, 'name' => 'Materiál', 'value_count' => 1]]
            : [];
    }

    public function topValues(array $propertyIds): array
    {
        $this->guard();
        return [
            ['name' => 'Barva', 'value' => 'béžové', 'products' => 1],
            ['name' => 'Barva', 'value' => 'šedé', 'products' => 1],
            ['name' => 'Materiál', 'value' => 'Polyester', 'products' => 2],
        ];
    }

    public function search(int $categoryId, array $words, array $filters, int $limit): array
    {
        $this->guard();
        $this->searches[] = ['categoryId' => $categoryId, 'words' => $words, 'filters' => $filters, 'limit' => $limit];
        $result = [];
        foreach (self::PRODUCTS as $id => $product) {
            $inCategory = $product['category'] === $categoryId || ($categoryId <= 2 && $product['category'] === 3);
            $matches = array_filter($words, static fn (string $w): bool => mb_stripos($product['name'], $w) === false) === [];
            if ($inCategory && $matches) {
                $result[] = ['id' => $id, 'name' => $product['name'], 'url' => "https://example.test/p/$id"];
            }
        }
        return array_slice($result, 0, $limit);
    }

    public function products(array $ids): array
    {
        $this->guard();
        $result = [];
        foreach ($ids as $id) {
            if (isset(self::PRODUCTS[$id])) {
                $result[$id] = ['id' => $id, 'name' => self::PRODUCTS[$id]['name'], 'description' => null, 'ean' => null, 'url' => "https://example.test/p/$id", 'heureka_category' => 'Bydlení a doplňky'];
            }
        }
        return $result;
    }

    public function productProperties(array $ids): array
    {
        $result = [];
        foreach ($ids as $id) {
            foreach (self::PRODUCTS[$id]['params'] ?? [] as [$name, $value]) {
                $result[$id][] = ['name' => $name, 'value' => $value];
            }
        }
        return $result;
    }

    public function productImages(array $ids, int $perProduct): array
    {
        $result = [];
        foreach ($ids as $id) {
            $result[$id] = array_slice(["https://img.example.test/$id-1.jpg", "https://img.example.test/$id-2.jpg"], 0, $perProduct);
        }
        return $result;
    }

    public function productCategories(array $ids): array
    {
        $result = [];
        foreach ($ids as $id) {
            $category = self::PRODUCTS[$id]['category'] ?? null;
            if ($category !== null) {
                $result[$id] = $category === 3 ? [self::CATEGORIES[1], self::CATEGORIES[2], self::CATEGORIES[3]] : [self::CATEGORIES[4]];
            }
        }
        return $result;
    }

    private function guard(): void
    {
        if ($this->failWith !== null) {
            throw $this->failWith;
        }
    }
}
