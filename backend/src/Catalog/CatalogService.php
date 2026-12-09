<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Catalog;

use Comparyo\AiChat\Store\CacheStore;

final class CatalogService
{
    private const DAY = 86400;
    /** Above this many distinct values (authors, ISBNs) the per-value product counts would cost too much. */
    private const MAX_VALUES_FOR_COUNTS = 300;
    private const MAX_FILTER_PROPERTIES = 40;
    private const VALUES_PER_PROPERTY = 20;

    private CatalogRepository $repository;
    private CacheStore $cache;
    private ?CategoryTree $tree = null;

    public function __construct(CatalogRepository $repository, CacheStore $cache)
    {
        $this->repository = $repository;
        $this->cache = $cache;
    }

    public function repository(): CatalogRepository
    {
        return $this->repository;
    }

    public function tree(): CategoryTree
    {
        if ($this->tree === null) {
            $categories = $this->cache->remember('catalog:categories', self::DAY, function (): array {
                $counts = $this->repository->categoryProductCounts();
                return array_map(static fn (array $c): array => $c + ['product_count' => $counts[$c['id']] ?? 0], $this->repository->categories());
            });
            $this->tree = new CategoryTree($categories);
        }
        return $this->tree;
    }

    /** @return array<string, mixed> */
    public function filters(string $categoryPath): array
    {
        $ids = $this->tree()->subtreeIds($categoryPath);
        return $this->cache->remember('catalog:filters:' . md5($categoryPath), self::DAY, function () use ($ids): array {
            return $this->buildFilters($ids);
        });
    }

    /**
     * @param list<int> $categoryIds
     * @return array<string, mixed>
     */
    private function buildFilters(array $categoryIds): array
    {
        $byName = [];
        foreach ($this->repository->properties($categoryIds) as $property) {
            $name = $property['name'];
            $byName[$name]['ids'][] = $property['property_id'];
            $byName[$name]['value_count'] = ($byName[$name]['value_count'] ?? 0) + $property['value_count'];
        }

        $countable = [];
        foreach ($byName as $name => $info) {
            if ($info['value_count'] <= self::MAX_VALUES_FOR_COUNTS) {
                $countable = array_merge($countable, $info['ids']);
            }
        }

        $values = [];
        $truncatedByTimeout = false;
        try {
            foreach (array_chunk($countable, 200) as $chunk) {
                foreach ($this->repository->topValues($chunk) as $row) {
                    $values[$row['name']][$row['value']] = ($values[$row['name']][$row['value']] ?? 0) + $row['products'];
                }
            }
        } catch (CatalogException $e) {
            if ($e->kind() !== CatalogException::TIMEOUT) {
                throw $e;
            }
            $truncatedByTimeout = true;
        }

        $properties = [];
        foreach ($byName as $name => $info) {
            $counts = $values[$name] ?? [];
            arsort($counts);
            $properties[] = [
                'name' => $name,
                'value_count' => $info['value_count'],
                'products' => array_sum($counts),
                'top_values' => array_map(
                    static fn (string $value, int $products): array => ['value' => $value, 'products' => $products],
                    array_map('strval', array_keys(array_slice($counts, 0, self::VALUES_PER_PROPERTY, true))),
                    array_values(array_slice($counts, 0, self::VALUES_PER_PROPERTY, true))
                ),
            ];
        }
        usort($properties, static fn (array $a, array $b): int => [$b['products'], $b['value_count']] <=> [$a['products'], $a['value_count']]);

        return [
            'properties' => array_slice($properties, 0, self::MAX_FILTER_PROPERTIES),
            'property_count' => count($properties),
            'value_counts_complete' => !$truncatedByTimeout,
        ];
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, mixed>> products in the order of $ids; missing ids are left out
     */
    public function productDetails(array $ids, int $imagesPerProduct): array
    {
        $products = $this->repository->products($ids);
        if ($products === []) {
            return [];
        }
        $found = array_values(array_intersect($ids, array_keys($products)));
        $properties = $this->repository->productProperties($found);
        $images = $this->repository->productImages($found, $imagesPerProduct);
        $categories = $this->repository->productCategories($found);

        $result = [];
        foreach ($found as $id) {
            $result[$id] = $products[$id] + [
                'category' => self::deepest($categories[$id] ?? []),
                'parameters' => $properties[$id] ?? [],
                'images' => $images[$id] ?? [],
            ];
        }
        return $result;
    }

    /** @param list<string> $paths */
    private static function deepest(array $paths): ?string
    {
        $best = null;
        foreach ($paths as $path) {
            if ($best === null || substr_count($path, CategoryTree::SEPARATOR) > substr_count($best, CategoryTree::SEPARATOR)) {
                $best = $path;
            }
        }
        return $best;
    }
}
