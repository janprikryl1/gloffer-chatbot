<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tools;

use Comparyo\AiChat\Catalog\CatalogService;

abstract class AbstractTool implements ChatTool
{
    protected CatalogService $catalog;

    public function __construct(CatalogService $catalog)
    {
        $this->catalog = $catalog;
    }

    public function statusLabel(): string
    {
        return 'Prohledávám katalog…';
    }

    /** @return array{id: int, path: string, product_count: int} */
    protected function resolveCategory(string $category): array
    {
        $tree = $this->catalog->tree();
        $found = $tree->find($category);
        if ($found !== null) {
            return $found;
        }
        $hint = $tree->suggestions($category, 5);
        throw new ToolInputException(
            "Kategorie \"$category\" neexistuje. Použij přesnou cestu z list_categories"
            . ($hint !== [] ? ', například: ' . implode('; ', $hint) : '') . '.'
        );
    }

    /** @param list<array{name: string, value: string}> $parameters */
    protected static function groupParameters(array $parameters): array
    {
        $grouped = [];
        foreach ($parameters as $parameter) {
            $grouped[$parameter['name']][] = $parameter['value'];
        }
        return array_map(static fn (array $values): string => implode(', ', array_unique($values)), $grouped);
    }
}
