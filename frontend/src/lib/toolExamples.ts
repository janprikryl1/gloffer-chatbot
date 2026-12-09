export type ToolExample = {
  title: string
  input: Record<string, unknown>
}

const POWERBANKS = "Elektronika > Baterie a nabíjení > Powerbanky"

export const TOOL_EXAMPLES: Record<string, ToolExample[]> = {
  list_categories: [
    { title: "Hlavní kategorie", input: {} },
    { title: "Hledat kategorii podle slova", input: { query: "závěsy" } },
    { title: "Podkategorie", input: { parent: "Elektronika" } },
  ],
  get_category_filters: [
    { title: "Filtry powerbanek", input: { category: POWERBANKS } },
  ],
  search_products: [
    {
      title: "Hledání s filtrem",
      input: {
        query: "fast charge",
        category: POWERBANKS,
        filters: [{ property: "Kapacita", value: "20000 mAh" }],
        limit: 5,
      },
    },
    {
      title: "Jen podle textu",
      input: {
        query: "zatemňovací",
        category:
          "Bydlení a nábytek > Bytový textil > Koberce, závěsy a záclony",
        limit: 5,
      },
    },
  ],
  get_product: [{ title: "Detail produktu", input: { product_id: 59734 } }],
  compare_products: [
    {
      title: "Srovnání dvou powerbanek",
      input: { product_ids: [59734, 59757] },
    },
  ],
}

export const firstExample = (tool: string): Record<string, unknown> =>
  TOOL_EXAMPLES[tool]?.[0]?.input ?? {}
