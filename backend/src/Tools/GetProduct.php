<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tools;

final class GetProduct extends AbstractTool
{
    public function name(): string
    {
        return 'get_product';
    }

    public function description(): string
    {
        return 'Vrátí detail jednoho produktu podle id z search_products: název, popis (u většiny produktů chybí), '
            . 'všechny parametry, až 5 obrázků, kategorii a odkaz. Ceny, obchody ani dostupnost v katalogu zatím nejsou (price je null).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'product_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id produktu z search_products.'],
            ],
            'required' => ['product_id'],
        ];
    }

    public function statusLabel(): string
    {
        return 'Načítám detail produktu…';
    }

    public function execute(array $input): array
    {
        $id = $input['product_id'];
        $product = $this->catalog->productDetails([$id], 5)[$id] ?? null;
        if ($product === null) {
            throw new ToolInputException("Produkt s id $id v katalogu není. Id ber z výsledků search_products.");
        }
        return [
            'id' => $product['id'],
            'name' => $product['name'],
            'description' => $product['description'] === null ? null : mb_substr(strip_tags($product['description']), 0, 2000),
            'category' => $product['category'],
            'heureka_category' => $product['heureka_category'],
            'ean' => $product['ean'],
            'parameters' => self::groupParameters($product['parameters']),
            'images' => $product['images'],
            'url' => $product['url'],
            'price' => null,
        ];
    }
}
