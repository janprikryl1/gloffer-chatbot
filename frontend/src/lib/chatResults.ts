import type { ChatMessage } from "@/lib/chatTypes.ts"
import type {
  CompareResult,
  ProductCard,
  ProductDetail,
  SearchResult,
} from "@/lib/types.ts"

const isObject = (value: unknown): value is Record<string, unknown> =>
  typeof value === "object" && value !== null

const normalize = (text: string) =>
  text
    .toLowerCase()
    .normalize("NFD")
    .replace(/\p{Diacritic}/gu, "")

export function productsFromMessage(message: ChatMessage): {
  mentioned: ProductCard[]
  all: ProductCard[]
} {
  const byId = new Map<number, ProductCard>()
  for (const tool of message.tools) {
    const result = tool.call?.result
    if (!tool.call || tool.call.is_error || !isObject(result)) continue
    if (tool.name === "search_products" && Array.isArray(result.products)) {
      for (const product of (result as SearchResult).products) {
        if (!byId.has(product.id)) byId.set(product.id, product)
      }
    }
    if (tool.name === "get_product" && typeof result.id === "number") {
      const detail = result as ProductDetail
      byId.set(detail.id, {
        id: detail.id,
        name: detail.name,
        category: detail.category,
        parameters: detail.parameters,
        image: detail.images[0] ?? null,
        url: detail.url,
        price: null,
      })
    }
  }
  const all = [...byId.values()]
  const text = normalize(message.text)
  const mentioned = all.filter(
    (p) =>
      text.includes(normalize(p.name)) ||
      text.includes(`#${p.id}`) ||
      text.includes(`id ${p.id}`)
  )
  return { mentioned, all }
}

export function comparisonFromMessage(
  message: ChatMessage
): CompareResult | null {
  for (let i = message.tools.length - 1; i >= 0; i--) {
    const tool = message.tools[i]
    const result = tool.call?.result
    if (
      tool.name === "compare_products" &&
      tool.call &&
      !tool.call.is_error &&
      isObject(result) &&
      Array.isArray(result.rows)
    ) {
      return result as CompareResult
    }
  }
  return null
}
