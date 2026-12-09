import type { FC } from "react"
import { Link } from "react-router"
import { useStatus } from "@/utils/hooks/useStatus.ts"
import { cn } from "@/lib/utils.ts"

const Dot: FC<{ ok: boolean | undefined; label: string; title: string }> = ({
  ok,
  label,
  title,
}) => (
  <span className="flex items-center gap-1.5" title={title}>
    <span
      className={cn(
        "size-2 rounded-full",
        ok === undefined && "animate-pulse bg-muted-foreground/40",
        ok === true && "bg-emerald-500",
        ok === false && "bg-red-500"
      )}
    />
    <span>{label}</span>
  </span>
)

export const StatusIndicator: FC = () => {
  const { data, isError } = useStatus()
  const dbOk = isError ? false : data?.db.ok
  const apiOk = isError ? false : data?.api_key_configured

  return (
    <Link
      to="/nastaveni"
      className="flex items-center gap-3 rounded-md px-2 py-1 text-xs text-muted-foreground hover:bg-accent"
    >
      <Dot
        ok={dbOk}
        label="DB"
        title={
          isError
            ? "Backend neodpovídá."
            : data?.db.ok
              ? `Katalog dostupný (${data.db.ms} ms)`
              : (data?.db.error ?? "Ověřuji databázi…")
        }
      />
      <Dot
        ok={apiOk}
        label="API"
        title={
          isError
            ? "Backend neodpovídá."
            : data?.api_key_configured
              ? `Klíč Anthropic API nastaven, model ${data.model}`
              : "V .env chybí ANTHROPIC_API_KEY."
        }
      />
    </Link>
  )
}
