<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Catalog;

/**
 * Only SELECT statements; each was checked with EXPLAIN against the real
 * database (2.2 M products). Product is never scanned without a category or
 * primary key: search walks ProductCategory by CategoryId and joins Product
 * by PK, everything else goes by PK or a foreign key index.
 * Public SQL_* constants are checked by a test to start with SELECT.
 */
final class PdoCatalogRepository implements CatalogRepository
{
    public const SQL_CATEGORIES = 'SELECT Id, Name FROM Category ORDER BY Name';

    // Index-only scan of idx_ProductCategory_Category (6.4 M entries, ~1.6 s); cached for a day by CatalogService.
    public const SQL_CATEGORY_COUNTS = 'SELECT CategoryId, COUNT(*) AS products FROM ProductCategory GROUP BY CategoryId';

    public const SQL_PROPERTIES = 'SELECT pr.Id, pr.Name, (SELECT COUNT(*) FROM PropertyValue pv WHERE pv.PropertyId = pr.Id) AS value_count
        FROM Property pr WHERE pr.CategoryId IN (%s)';

    public const SQL_TOP_VALUES = 'SELECT pr.Name AS property, pv.Value AS value, COUNT(*) AS products
        FROM Property pr
        JOIN PropertyValue pv ON pv.PropertyId = pr.Id
        JOIN ProductPropertyValue ppv ON ppv.PropertyValueId = pv.Id
        WHERE pr.Id IN (%s)
        GROUP BY pr.Name, pv.Value';

    public const SQL_SEARCH = 'SELECT p.Id, p.Name, p.HeurekaUrl
        FROM ProductCategory pc
        JOIN Product p ON p.Id = pc.ProductId
        WHERE pc.CategoryId = ?%s
        LIMIT ?';

    public const SQL_PRODUCTS = 'SELECT Id, Name, Description, Ean, HeurekaUrl, HeurekaCategoryPath FROM Product WHERE Id IN (%s)';

    public const SQL_PRODUCT_PROPERTIES = 'SELECT ppv.ProductId, pr.Name, pv.Value
        FROM ProductPropertyValue ppv
        JOIN PropertyValue pv ON pv.Id = ppv.PropertyValueId
        JOIN Property pr ON pr.Id = pv.PropertyId
        WHERE ppv.ProductId IN (%s)
        ORDER BY ppv.ProductId, pr.Name, pv.Value';

    public const SQL_PRODUCT_IMAGES = 'SELECT ProductId, Url FROM ProductImage WHERE ProductId IN (%s) AND Url IS NOT NULL ORDER BY ProductId, Id';

    public const SQL_PRODUCT_CATEGORIES = 'SELECT pc.ProductId, c.Name FROM ProductCategory pc JOIN Category c ON c.Id = pc.CategoryId WHERE pc.ProductId IN (%s)';

    private const CONDITION_NAME = " AND p.Name LIKE ? ESCAPE '!'";

    // Per-product lookup through the ProductPropertyValue primary key, so filters never widen the scan.
    private const CONDITION_FILTER = ' AND EXISTS (SELECT 1 FROM ProductPropertyValue ppv
            JOIN PropertyValue pv ON pv.Id = ppv.PropertyValueId
            JOIN Property pr ON pr.Id = pv.PropertyId
            WHERE ppv.ProductId = p.Id AND pr.Name = ? AND pv.Value = ?)';

    private CatalogConnection $db;

    public function __construct(CatalogConnection $db)
    {
        $this->db = $db;
    }

    public function categories(): array
    {
        return array_map(static fn (array $r): array => ['id' => (int) $r['Id'], 'path' => (string) $r['Name']], $this->db->select(self::SQL_CATEGORIES));
    }

    public function categoryProductCounts(): array
    {
        $counts = [];
        foreach ($this->db->select(self::SQL_CATEGORY_COUNTS) as $row) {
            $counts[(int) $row['CategoryId']] = (int) $row['products'];
        }
        return $counts;
    }

    public function properties(array $categoryIds): array
    {
        if ($categoryIds === []) {
            return [];
        }
        $rows = $this->db->select(sprintf(self::SQL_PROPERTIES, self::placeholders($categoryIds)), $categoryIds);
        return array_map(static fn (array $r): array => [
            'property_id' => (int) $r['Id'],
            'name' => (string) $r['Name'],
            'value_count' => (int) $r['value_count'],
        ], $rows);
    }

    public function topValues(array $propertyIds): array
    {
        if ($propertyIds === []) {
            return [];
        }
        $rows = $this->db->select(sprintf(self::SQL_TOP_VALUES, self::placeholders($propertyIds)), $propertyIds);
        return array_map(static fn (array $r): array => [
            'name' => (string) $r['property'],
            'value' => (string) $r['value'],
            'products' => (int) $r['products'],
        ], $rows);
    }

    public function search(int $categoryId, array $words, array $filters, int $limit): array
    {
        $conditions = '';
        $params = [$categoryId];
        foreach ($words as $word) {
            $conditions .= self::CONDITION_NAME;
            $params[] = '%' . strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        }
        foreach ($filters as $filter) {
            $conditions .= self::CONDITION_FILTER;
            $params[] = $filter['property'];
            $params[] = $filter['value'];
        }
        $params[] = $limit;
        $rows = $this->db->select(sprintf(self::SQL_SEARCH, $conditions), $params);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['Id'],
            'name' => (string) $r['Name'],
            'url' => $r['HeurekaUrl'] === null ? null : (string) $r['HeurekaUrl'],
        ], $rows);
    }

    public function products(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $products = [];
        foreach ($this->db->select(sprintf(self::SQL_PRODUCTS, self::placeholders($ids)), $ids) as $r) {
            $description = trim((string) $r['Description']);
            $products[(int) $r['Id']] = [
                'id' => (int) $r['Id'],
                'name' => (string) $r['Name'],
                'description' => $description === '' ? null : $description,
                'ean' => $r['Ean'] === null || $r['Ean'] === '' ? null : (string) $r['Ean'],
                'url' => $r['HeurekaUrl'] === null ? null : (string) $r['HeurekaUrl'],
                'heureka_category' => $r['HeurekaCategoryPath'] === null ? null : (string) $r['HeurekaCategoryPath'],
            ];
        }
        return $products;
    }

    public function productProperties(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $result = [];
        foreach ($this->db->select(sprintf(self::SQL_PRODUCT_PROPERTIES, self::placeholders($ids)), $ids) as $r) {
            $result[(int) $r['ProductId']][] = ['name' => (string) $r['Name'], 'value' => (string) $r['Value']];
        }
        return $result;
    }

    public function productImages(array $ids, int $perProduct): array
    {
        if ($ids === []) {
            return [];
        }
        $result = [];
        foreach ($this->db->select(sprintf(self::SQL_PRODUCT_IMAGES, self::placeholders($ids)), $ids) as $r) {
            $id = (int) $r['ProductId'];
            if (count($result[$id] ?? []) < $perProduct) {
                $result[$id][] = (string) $r['Url'];
            }
        }
        return $result;
    }

    public function productCategories(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $result = [];
        foreach ($this->db->select(sprintf(self::SQL_PRODUCT_CATEGORIES, self::placeholders($ids)), $ids) as $r) {
            $result[(int) $r['ProductId']][] = (string) $r['Name'];
        }
        return $result;
    }

    /** @param list<int> $values */
    private static function placeholders(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }
}
