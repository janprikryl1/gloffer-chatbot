import type { FC } from "react"
import type { JsonSchema } from "@/lib/types.ts"

const typeLabel = (schema: JsonSchema): string => {
  const type = Array.isArray(schema.type)
    ? schema.type.join(" | ")
    : (schema.type ?? "any")
  if (type === "array" && schema.items) return `${typeLabel(schema.items)}[]`
  return type
}

const constraints = (schema: JsonSchema): string[] => {
  const parts: string[] = []
  if (schema.enum) parts.push(`jedno z: ${schema.enum.map(String).join(", ")}`)
  if (schema.minimum !== undefined) parts.push(`min ${schema.minimum}`)
  if (schema.maximum !== undefined) parts.push(`max ${schema.maximum}`)
  if (schema.minLength !== undefined) parts.push(`délka ≥ ${schema.minLength}`)
  if (schema.maxLength !== undefined) parts.push(`délka ≤ ${schema.maxLength}`)
  if (schema.minItems !== undefined) parts.push(`položek ≥ ${schema.minItems}`)
  if (schema.maxItems !== undefined) parts.push(`položek ≤ ${schema.maxItems}`)
  if (schema.default !== undefined)
    parts.push(`výchozí ${JSON.stringify(schema.default)}`)
  return parts
}

export const SchemaTable: FC<{ schema: JsonSchema }> = ({ schema }) => {
  const properties = Object.entries(schema.properties ?? {})
  if (properties.length === 0) {
    return (
      <p className="text-sm text-muted-foreground">
        Nástroj nemá žádné parametry.
      </p>
    )
  }
  const required = new Set(schema.required ?? [])
  return (
    <div className="overflow-x-auto">
      <table className="w-full text-left text-xs">
        <thead>
          <tr className="border-b text-muted-foreground">
            <th className="py-1.5 pr-3 font-medium">Parametr</th>
            <th className="py-1.5 pr-3 font-medium">Typ</th>
            <th className="py-1.5 font-medium">Popis</th>
          </tr>
        </thead>
        <tbody>
          {properties.map(([name, prop]) => (
            <tr key={name} className="border-b align-top last:border-0">
              <td className="py-1.5 pr-3 font-mono whitespace-nowrap">
                {name}
                {required.has(name) && (
                  <span className="text-destructive"> *</span>
                )}
              </td>
              <td className="py-1.5 pr-3 font-mono whitespace-nowrap">
                {typeLabel(prop)}
              </td>
              <td className="py-1.5">
                {prop.description}
                {constraints(prop).length > 0 && (
                  <span className="text-muted-foreground">
                    {" "}
                    ({constraints(prop).join(", ")})
                  </span>
                )}
                {prop.items?.properties && (
                  <div className="mt-1 rounded border bg-muted/30 p-1.5">
                    <SchemaTable schema={prop.items} />
                  </div>
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
