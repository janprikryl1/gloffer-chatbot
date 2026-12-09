<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tools;

final class ListCategories extends AbstractTool
{
    private const SEARCH_LIMIT = 30;

    public function name(): string
    {
        return 'list_categories';
    }

    public function description(): string
    {
        return 'Vrátí kategorie katalogu s počtem produktů (včetně podkategorií). Bez parametrů vrací hlavní kategorie, '
            . 's "parent" přímé podkategorie dané kategorie, s "query" kategorie, jejichž cesta obsahuje všechna slova dotazu. '
            . 'Použij, když neznáš přesnou cestu kategorie: search_products a get_category_filters ji vyžadují. '
            . 'Cesta kategorie má tvar "Bydlení a nábytek > Bytový textil". Katalog je silně nevyvážený: '
            . 'většina produktů je z bydlení a knih, elektronika (telefony, notebooky) skoro chybí.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'parent' => ['type' => 'string', 'maxLength' => 300, 'description' => 'Celá cesta nadřazené kategorie, např. "Bydlení a nábytek".'],
                'query' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 100, 'description' => 'Hledaný text v názvu kategorie, např. "závěsy".'],
            ],
        ];
    }

    public function statusLabel(): string
    {
        return 'Procházím kategorie…';
    }

    public function execute(array $input): array
    {
        $tree = $this->catalog->tree();
        if (isset($input['query'])) {
            $categories = $tree->search($input['query'], self::SEARCH_LIMIT);
            return [
                'query' => $input['query'],
                'categories' => array_map([self::class, 'item'], $categories),
                'note' => $categories === [] ? 'Žádná kategorie neodpovídá. Zkus obecnější slovo nebo list_categories bez parametrů.' : null,
            ];
        }
        $parent = null;
        if (isset($input['parent'])) {
            $parent = $this->resolveCategory($input['parent'])['path'];
        }
        return [
            'parent' => $parent,
            'categories' => array_map([self::class, 'item'], $tree->children($parent)),
        ];
    }

    /**
     * @param array{path: string, product_count: int, has_children: bool} $category
     * @return array{path: string, product_count: int, has_children: bool}
     */
    private static function item(array $category): array
    {
        return [
            'path' => $category['path'],
            'product_count' => $category['product_count'],
            'has_children' => $category['has_children'],
        ];
    }
}
