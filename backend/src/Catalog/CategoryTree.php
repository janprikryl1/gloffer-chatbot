<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Catalog;

/** Category names are full paths ("A > B > C"); parents are derived from the prefix. */
final class CategoryTree
{
    public const SEPARATOR = ' > ';

    /** @var array<string, array{id: int, path: string, product_count: int}> */
    private array $byKey = [];

    /** @param list<array{id: int, path: string, product_count: int}> $categories */
    public function __construct(array $categories)
    {
        usort($categories, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));
        foreach ($categories as $category) {
            $this->byKey[self::key($category['path'])] = $category;
        }
    }

    /** @return array{id: int, path: string, product_count: int}|null */
    public function find(string $pathOrName): ?array
    {
        $key = self::key($pathOrName);
        if (isset($this->byKey[$key])) {
            return $this->byKey[$key];
        }
        $matches = array_values(array_filter($this->byKey, static function (array $c) use ($key): bool {
            $parts = explode(self::SEPARATOR, $c['path']);
            return self::key((string) end($parts)) === $key;
        }));
        return count($matches) === 1 ? $matches[0] : null;
    }

    /** @return list<array{id: int, path: string, name: string, product_count: int, has_children: bool}> */
    public function children(?string $parentPath): array
    {
        $depth = $parentPath === null ? 0 : count(explode(self::SEPARATOR, $parentPath));
        $prefix = $parentPath === null ? '' : self::key($parentPath) . self::SEPARATOR;
        $result = [];
        foreach ($this->byKey as $key => $category) {
            $parts = explode(self::SEPARATOR, $category['path']);
            if (count($parts) !== $depth + 1 || ($prefix !== '' && strncmp($key, $prefix, strlen($prefix)) !== 0)) {
                continue;
            }
            $result[] = $this->describe($category);
        }
        usort($result, static fn (array $a, array $b): int => $b['product_count'] <=> $a['product_count']);
        return $result;
    }

    /** @return list<array{id: int, path: string, name: string, product_count: int, has_children: bool}> */
    public function search(string $query, int $limit): array
    {
        $words = array_filter(explode(' ', self::key($query)));
        $result = [];
        foreach ($this->byKey as $key => $category) {
            foreach ($words as $word) {
                if (strpos($key, $word) === false) {
                    continue 2;
                }
            }
            $result[] = $this->describe($category);
        }
        usort($result, static fn (array $a, array $b): int => $b['product_count'] <=> $a['product_count']);
        return array_slice($result, 0, $limit);
    }

    /** @return list<int> the category and all its descendants */
    public function subtreeIds(string $path): array
    {
        $key = self::key($path);
        $ids = [];
        foreach ($this->byKey as $k => $category) {
            if ($k === $key || strncmp($k, $key . self::SEPARATOR, strlen($key) + strlen(self::SEPARATOR)) === 0) {
                $ids[] = $category['id'];
            }
        }
        return $ids;
    }

    /** @return list<string> */
    public function suggestions(string $query, int $limit): array
    {
        $words = array_filter(explode(' ', self::key($query)), static fn (string $w): bool => mb_strlen($w) >= 3);
        $scored = [];
        foreach ($this->byKey as $key => $category) {
            $score = 0;
            foreach ($words as $word) {
                $score += strpos($key, mb_substr($word, 0, 5)) !== false ? 1 : 0;
            }
            if ($score > 0) {
                $scored[$category['path']] = $score * 1000000 + $category['product_count'];
            }
        }
        arsort($scored);
        return array_slice(array_keys($scored), 0, $limit);
    }

    /**
     * @param array{id: int, path: string, product_count: int} $category
     * @return array{id: int, path: string, name: string, product_count: int, has_children: bool}
     */
    private function describe(array $category): array
    {
        $parts = explode(self::SEPARATOR, $category['path']);
        $childPrefix = self::key($category['path']) . self::SEPARATOR;
        $hasChildren = false;
        foreach (array_keys($this->byKey) as $key) {
            if (strncmp($key, $childPrefix, strlen($childPrefix)) === 0) {
                $hasChildren = true;
                break;
            }
        }
        return [
            'id' => $category['id'],
            'path' => $category['path'],
            'name' => (string) end($parts),
            'product_count' => $category['product_count'],
            'has_children' => $hasChildren,
        ];
    }

    /** Case- and accent-insensitive comparison key, like the catalog's utf8mb4_0900_ai_ci collation. */
    public static function key(string $text): string
    {
        static $map = [
            'á' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i', 'ň' => 'n', 'ó' => 'o',
            'ř' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ý' => 'y', 'ž' => 'z', 'ä' => 'a',
            'ö' => 'o', 'ü' => 'u', 'ľ' => 'l', 'ĺ' => 'l', 'ŕ' => 'r', 'ô' => 'o',
        ];
        $text = strtr(mb_strtolower(trim($text)), $map);
        $text = (string) preg_replace('/\s*>\s*/u', self::SEPARATOR, $text);
        return (string) preg_replace('/[ \t]+/u', ' ', $text);
    }
}
