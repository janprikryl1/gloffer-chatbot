import { useState, type FC } from "react"
import { ExternalLink, ImageOff } from "lucide-react"
import { Badge } from "@/components/ui/badge.tsx"
import { safeUrl } from "@/lib/format.ts"
import type { ProductCard as Product } from "@/lib/types.ts"

const lastSegment = (path: string | null) =>
  path ? (path.split(" > ").pop() ?? path) : null

const ProductImage: FC<{ src: string | null; alt: string }> = ({
  src,
  alt,
}) => {
  const [failed, setFailed] = useState(false)
  const url = safeUrl(src)
  if (!url || failed) {
    return (
      <div className="flex size-full items-center justify-center text-muted-foreground">
        <ImageOff className="size-6" />
      </div>
    )
  }
  return (
    <img
      src={url}
      alt={alt}
      loading="lazy"
      referrerPolicy="no-referrer"
      onError={() => setFailed(true)}
      className="size-full object-contain"
    />
  )
}

export const ProductCard: FC<{ product: Product }> = ({ product }) => {
  const url = safeUrl(product.url)
  const params = Object.entries(product.parameters ?? {}).slice(0, 3)
  return (
    <div className="flex min-w-0 gap-3 rounded-lg border bg-card p-3">
      <div className="size-20 shrink-0 overflow-hidden rounded-md bg-white">
        <ProductImage src={product.image} alt={product.name} />
      </div>
      <div className="min-w-0 flex-1 space-y-1">
        <div className="line-clamp-2 text-sm leading-snug font-medium">
          {product.name}
        </div>
        <div className="flex flex-wrap items-center gap-1.5">
          {product.category && (
            <Badge
              variant="secondary"
              className="max-w-full truncate"
              title={product.category}
            >
              {lastSegment(product.category)}
            </Badge>
          )}
          <span className="font-mono text-[11px] text-muted-foreground">
            #{product.id}
          </span>
        </div>
        {params.length > 0 && (
          <ul className="space-y-0.5 text-xs text-muted-foreground">
            {params.map(([name, value]) => (
              <li key={name} className="truncate" title={`${name}: ${value}`}>
                {name}: <span className="text-foreground">{value}</span>
              </li>
            ))}
          </ul>
        )}
        <div className="flex items-center justify-between gap-2 pt-1 text-xs">
          <span className="text-muted-foreground">Cena není v katalogu</span>
          {url && (
            <a
              href={url}
              target="_blank"
              rel="noopener noreferrer nofollow"
              className="inline-flex items-center gap-1 font-medium text-primary hover:underline"
            >
              Na Heurece <ExternalLink className="size-3" />
            </a>
          )}
        </div>
      </div>
    </div>
  )
}

export const ProductCards: FC<{ products: Product[] }> = ({ products }) => {
  if (products.length === 0) return null
  return (
    <div className="grid gap-2 sm:grid-cols-2">
      {products.map((product) => (
        <ProductCard key={product.id} product={product} />
      ))}
    </div>
  )
}
