<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tools;

final class SearchProducts extends AbstractTool
{
    private const MAX_PARAMETERS = 5;
    private const MAX_WORDS = 6;

    public function name(): string
    {
        return 'search_products';
    }

    public function description(): string
    {
        return 'Hledá produkty v jedné kategorii (včetně podkategorií) podle slov v názvu a volitelně podle parametrů. '
            . 'Kategorie je povinná: bez ní by se prohledávaly 2 miliony produktů. Všechna slova z query musí být v názvu '
            . '(bez ohledu na velikost písmen a diakritiku), proto používej krátké kořeny slov ("zatemňovací závěs", ne celé věty). '
            . 'Filtry ber z get_category_filters (přesný název parametru a hodnota). Vrací id, název, kategorii, až 5 parametrů, '
            . 'první obrázek a odkaz. Ceny ani obchody v katalogu zatím nejsou (price je vždy null): cenu nikdy neodhaduj.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => ['type' => 'string', 'maxLength' => 100, 'description' => 'Slova, která musí být v názvu produktu. Může být prázdné, pokud stačí filtry.'],
                'category' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 300, 'description' => 'Celá cesta kategorie z list_categories. Čím užší, tím rychlejší hledání.'],
                'filters' => [
                    'type' => 'array',
                    'maxItems' => 5,
                    'description' => 'Parametry, které musí produkt mít (všechny současně).',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'property' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Název parametru, např. "Barva".'],
                            'value' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'Přesná hodnota, např. "béžová".'],
                        ],
                        'required' => ['property', 'value'],
                        'additionalProperties' => false,
                    ],
                ],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20, 'description' => 'Počet výsledků, výchozí 10.'],
            ],
            'required' => ['category'],
        ];
    }

    public function statusLabel(): string
    {
        return 'Hledám produkty…';
    }

    public function execute(array $input): array
    {
        $category = $this->resolveCategory($input['category']);
        $words = self::words($input['query'] ?? '');
        $filters = $input['filters'] ?? [];
        if ($words === [] && $filters === []) {
            throw new ToolInputException('Zadej aspoň jedno slovo v query nebo jeden filtr.');
        }
        $limit = $input['limit'] ?? 10;

        $found = $this->catalog->repository()->search($category['id'], $words, $filters, $limit);
        $details = $this->catalog->productDetails(array_column($found, 'id'), 1);
        $preferred = array_column($filters, 'property');

        $products = [];
        foreach ($found as $hit) {
            $detail = $details[$hit['id']] ?? null;
            $products[] = [
                'id' => $hit['id'],
                'name' => $hit['name'],
                'category' => $detail['category'] ?? null,
                'parameters' => self::pickParameters(self::groupParameters($detail['parameters'] ?? []), $preferred),
                'image' => $detail['images'][0] ?? null,
                'url' => $hit['url'],
                'price' => null,
            ];
        }

        return [
            'category' => $category['path'],
            'query' => implode(' ', $words),
            'filters' => $filters,
            'count' => count($products),
            'more_available' => count($products) === $limit,
            'products' => $products,
            'note' => $products === []
                ? 'Nic nenalezeno. Zkus méně nebo kratší slova, jinou kategorii nebo méně filtrů. Katalog je neúplný.'
                : null,
        ];
    }

    /** @return list<string> */
    private static function words(string $query): array
    {
        $words = preg_split('/[\s,;]+/u', trim($query)) ?: [];
        $words = array_values(array_filter($words, static fn (string $w): bool => mb_strlen($w) >= 2));
        return array_slice(array_values(array_unique($words)), 0, self::MAX_WORDS);
    }

    /**
     * @param array<string, string> $parameters
     * @param list<string> $preferred
     * @return array<string, string>
     */
    private static function pickParameters(array $parameters, array $preferred): array
    {
        $picked = array_intersect_key($parameters, array_flip($preferred));
        foreach ($parameters as $name => $value) {
            if (count($picked) >= self::MAX_PARAMETERS) {
                break;
            }
            $picked[$name] = $value;
        }
        return $picked;
    }
}
