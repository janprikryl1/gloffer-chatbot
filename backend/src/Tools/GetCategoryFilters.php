<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tools;

final class GetCategoryFilters extends AbstractTool
{
    public function name(): string
    {
        return 'get_category_filters';
    }

    public function description(): string
    {
        return 'Vrátí parametry, podle kterých lze filtrovat produkty v kategorii (včetně podkategorií), a u každého '
            . 'nejčastější hodnoty s počtem produktů (max. 20 na parametr). Použij před search_products s filtry: '
            . 'filtr musí obsahovat přesný název parametru a přesnou hodnotu odsud. Hodnoty jsou text s jednotkou '
            . '("80 cm", "500 g") a nejsou normalizované; stejná vlastnost může mít různé názvy ("Hmotnost" / "Váha"). '
            . 'Parametry s mnoha hodnotami (autor, ISBN) nemají seznam hodnot: hledej je slovy v query.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'category' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 300, 'description' => 'Celá cesta kategorie z list_categories.'],
            ],
            'required' => ['category'],
        ];
    }

    public function statusLabel(): string
    {
        return 'Zjišťuji parametry kategorie…';
    }

    public function execute(array $input): array
    {
        $category = $this->resolveCategory($input['category']);
        $filters = $this->catalog->filters($category['path']);
        return [
            'category' => $category['path'],
            'product_count' => $category['product_count'],
            'properties' => array_map(static fn (array $p): array => [
                'name' => $p['name'],
                'value_count' => $p['value_count'],
                'top_values' => $p['top_values'],
            ], $filters['properties']),
            'note' => $filters['properties'] === []
                ? 'Kategorie nemá žádné parametry. Hledej jen slovy v query.'
                : (!$filters['value_counts_complete'] ? 'Počty hodnot se nepodařilo spočítat včas; vyber užší podkategorii.' : null),
        ];
    }
}
