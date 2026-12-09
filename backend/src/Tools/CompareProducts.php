<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tools;

final class CompareProducts extends AbstractTool
{
    public function name(): string
    {
        return 'compare_products';
    }

    public function description(): string
    {
        return 'Porovná 2 až 5 produktů podle id: vrátí tabulku, kde řádky jsou parametry (spárované podle názvu) a sloupce '
            . 'produkty, s příznakem "differs" u parametrů, které se liší. Chybějící hodnota je null (údaj v katalogu není, '
            . 'nedomýšlej ho). Hodnoty jsou text s jednotkou a nejsou převedené. Ceny v katalogu zatím nejsou.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'product_ids' => [
                    'type' => 'array',
                    'minItems' => 2,
                    'maxItems' => 5,
                    'items' => ['type' => 'integer', 'minimum' => 1],
                    'description' => 'Id produktů z search_products.',
                ],
            ],
            'required' => ['product_ids'],
        ];
    }

    public function statusLabel(): string
    {
        return 'Porovnávám…';
    }

    public function execute(array $input): array
    {
        $ids = array_values(array_unique($input['product_ids']));
        if (count($ids) < 2) {
            throw new ToolInputException('Zadej aspoň dvě různá id produktů.');
        }
        $products = $this->catalog->productDetails($ids, 1);
        $missing = array_values(array_diff($ids, array_keys($products)));
        if (count($products) < 2) {
            throw new ToolInputException('V katalogu jsou méně než dva z těchto produktů (chybí id: ' . implode(', ', $missing) . ').');
        }

        $columns = [];
        $values = [];
        foreach ($products as $id => $product) {
            $columns[] = ['id' => $id, 'name' => $product['name'], 'category' => $product['category'], 'image' => $product['images'][0] ?? null, 'url' => $product['url'], 'price' => null];
            foreach (self::groupParameters($product['parameters']) as $name => $value) {
                $values[$name][$id] = $value;
            }
        }

        $rows = [];
        foreach ($values as $name => $byProduct) {
            $cells = [];
            foreach (array_keys($products) as $id) {
                $cells[(string) $id] = $byProduct[$id] ?? null;
            }
            $distinct = array_unique(array_map(static fn (?string $v): string => mb_strtolower((string) $v), $cells));
            $rows[] = ['parameter' => $name, 'values' => $cells, 'differs' => count($distinct) > 1];
        }
        usort($rows, static function (array $a, array $b): int {
            $filled = static fn (array $row): int => count(array_filter($row['values'], static fn (?string $v): bool => $v !== null));
            return [$filled($b), $a['parameter']] <=> [$filled($a), $b['parameter']];
        });

        return [
            'products' => $columns,
            'rows' => $rows,
            'missing_ids' => $missing,
            'note' => $rows === [] ? 'Produkty nemají v katalogu žádné parametry, porovnat lze jen názvy.' : null,
        ];
    }
}
