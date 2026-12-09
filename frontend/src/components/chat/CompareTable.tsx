import { useState, type FC } from "react"
import { Switch } from "@/components/ui/switch.tsx"
import { Label } from "@/components/ui/label.tsx"
import { safeUrl } from "@/lib/format.ts"
import type { CompareResult } from "@/lib/types.ts"
import { cn } from "@/lib/utils.ts"

export const CompareTable: FC<{ data: CompareResult }> = ({ data }) => {
  const [onlyDiffs, setOnlyDiffs] = useState(false)
  const rows = onlyDiffs ? data.rows.filter((r) => r.differs) : data.rows
  const switchId = `diffs-${data.products.map((p) => p.id).join("-")}`

  return (
    <div className="space-y-2 rounded-lg border bg-card p-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <span className="text-sm font-medium">Srovnání parametrů</span>
        <div className="flex items-center gap-2">
          <Switch
            id={switchId}
            checked={onlyDiffs}
            onCheckedChange={setOnlyDiffs}
          />
          <Label htmlFor={switchId} className="text-xs font-normal">
            Jen rozdíly
          </Label>
        </div>
      </div>
      <div className="overflow-x-auto">
        <table className="w-full min-w-[480px] text-left text-xs">
          <thead>
            <tr className="border-b">
              <th className="w-40 py-2 pr-3 font-medium text-muted-foreground">
                Parametr
              </th>
              {data.products.map((product) => {
                const url = safeUrl(product.url)
                return (
                  <th
                    key={product.id}
                    className="py-2 pr-3 align-bottom font-medium"
                  >
                    {url ? (
                      <a
                        href={url}
                        target="_blank"
                        rel="noopener noreferrer nofollow"
                        className="line-clamp-3 hover:underline"
                      >
                        {product.name}
                      </a>
                    ) : (
                      <span className="line-clamp-3">{product.name}</span>
                    )}
                  </th>
                )
              })}
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr
                key={row.parameter}
                className={cn(
                  "border-b last:border-0",
                  row.differs && "bg-amber-500/5"
                )}
              >
                <td className="py-1.5 pr-3 text-muted-foreground">
                  {row.parameter}
                </td>
                {data.products.map((product) => (
                  <td key={product.id} className="py-1.5 pr-3 align-top">
                    {row.values[String(product.id)] ?? (
                      <span className="text-muted-foreground">–</span>
                    )}
                  </td>
                ))}
              </tr>
            ))}
            {rows.length === 0 && (
              <tr>
                <td
                  colSpan={data.products.length + 1}
                  className="py-3 text-center text-muted-foreground"
                >
                  {data.note ?? "Žádné rozdíly v parametrech."}
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
      {data.missing_ids.length > 0 && (
        <p className="text-xs text-muted-foreground">
          V katalogu chybí produkty s id {data.missing_ids.join(", ")}.
        </p>
      )}
    </div>
  )
}
