<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Catalog;

/**
 * Read access to the product catalog. Every method returns explicit fields
 * only; prices are not in the catalog yet (ProductOffer is almost empty), so
 * offers will be added here once the data exists.
 *
 * @throws CatalogException from every method
 */
interface CatalogRepository
{
    /** @return list<array{id: int, path: string}> */
    public function categories(): array;

    /** @return array<int, int> category id => number of products (including subcategories) */
    public function categoryProductCounts(): array;

    /**
     * @param list<int> $categoryIds
     * @return list<array{property_id: int, name: string, value_count: int}>
     */
    public function properties(array $categoryIds): array;

    /**
     * @param list<int> $propertyIds
     * @return list<array{name: string, value: string, products: int}>
     */
    public function topValues(array $propertyIds): array;

    /**
     * @param list<string> $words all must appear in the product name
     * @param list<array{property: string, value: string}> $filters
     * @return list<array{id: int, name: string, url: ?string}>
     */
    public function search(int $categoryId, array $words, array $filters, int $limit): array;

    /**
     * @param list<int> $ids
     * @return array<int, array{id: int, name: string, description: ?string, ean: ?string, url: ?string, heureka_category: ?string}>
     */
    public function products(array $ids): array;

    /**
     * @param list<int> $ids
     * @return array<int, list<array{name: string, value: string}>>
     */
    public function productProperties(array $ids): array;

    /**
     * @param list<int> $ids
     * @return array<int, list<string>>
     */
    public function productImages(array $ids, int $perProduct): array;

    /**
     * @param list<int> $ids
     * @return array<int, list<string>> category paths per product
     */
    public function productCategories(array $ids): array;
}
