import type { FC } from "react"
import {
  AlertCircle,
  Brain,
  CheckCircle2,
  CircleDashed,
  Loader2,
} from "lucide-react"
import { Badge } from "@/components/ui/badge.tsx"
import { JsonBlock } from "@/components/CodeBlock.tsx"
import type { ChatMessage, ToolActivity } from "@/lib/chatTypes.ts"
import { formatCost, formatMs, formatNumber } from "@/lib/format.ts"

const ToolStatusIcon: FC<{ status: ToolActivity["status"] }> = ({ status }) => {
  if (status === "done")
    return <CheckCircle2 className="size-4 text-emerald-600" />
  if (status === "error")
    return <AlertCircle className="size-4 text-destructive" />
  if (status === "running")
    return <Loader2 className="size-4 animate-spin text-primary" />
  return <CircleDashed className="size-4 text-muted-foreground" />
}

const Stat: FC<{ label: string; value: string }> = ({ label, value }) => (
  <div className="flex justify-between gap-2 border-b py-1 last:border-0">
    <span className="text-muted-foreground">{label}</span>
    <span className="text-right font-mono">{value}</span>
  </div>
)

export const ActivityPanel: FC<{ message: ChatMessage | null }> = ({
  message,
}) => {
  if (!message) {
    return (
      <p className="text-sm text-muted-foreground">
        Po odeslání dotazu tu uvidíte, které nástroje model volal, s jakými
        vstupy, co vrátily, jak dlouho to trvalo a kolik to stálo.
      </p>
    )
  }

  const done = message.done
  return (
    <div className="space-y-4 text-xs">
      {message.tools.length === 0 && !message.streaming && (
        <p className="text-muted-foreground">Model nevolal žádný nástroj.</p>
      )}
      {message.tools.length === 0 && message.streaming && (
        <p className="flex items-center gap-2 text-muted-foreground">
          <Loader2 className="size-3.5 animate-spin" /> Čekám na model…
        </p>
      )}

      <ol className="space-y-3">
        {message.tools.map((tool, index) => (
          <li key={tool.id} className="space-y-1.5 rounded-lg border p-2.5">
            <div className="flex items-center gap-2">
              <ToolStatusIcon status={tool.status} />
              <span className="font-mono font-medium">
                {index + 1}. {tool.name}
              </span>
              {tool.call && (
                <Badge variant="outline" className="ml-auto font-mono">
                  kolo {tool.call.round} · {formatMs(tool.call.duration_ms)}
                </Badge>
              )}
            </div>
            {tool.status !== "done" && tool.status !== "error" && (
              <div className="text-muted-foreground">{tool.label}</div>
            )}
            {tool.input && (
              <details>
                <summary className="cursor-pointer text-muted-foreground">
                  Vstup
                </summary>
                <JsonBlock
                  value={tool.input}
                  maxHeight="12rem"
                  className="mt-1"
                />
              </details>
            )}
            {tool.call && (
              <details>
                <summary className="cursor-pointer text-muted-foreground">
                  {tool.call.is_error ? "Chyba (vrácena modelu)" : "Výsledek"}
                </summary>
                <JsonBlock
                  value={tool.call.result}
                  maxHeight="20rem"
                  className="mt-1"
                />
              </details>
            )}
          </li>
        ))}
      </ol>

      {message.thinking && (
        <details>
          <summary className="flex cursor-pointer items-center gap-1.5 text-muted-foreground">
            <Brain className="size-3.5" /> Shrnutí uvažování modelu
          </summary>
          <p className="mt-1 rounded-lg bg-muted/50 p-2 whitespace-pre-wrap">
            {message.thinking}
          </p>
        </details>
      )}

      {done && (
        <div className="rounded-lg border p-2.5">
          <Stat label="Model" value={done.model} />
          <Stat label="Důvod konce" value={done.stop_reason ?? "–"} />
          <Stat label="Kola nástrojů" value={String(done.tool_rounds)} />
          <Stat label="Požadavky na API" value={String(done.requests)} />
          <Stat
            label="Vstupní tokeny"
            value={formatNumber(done.usage.input_tokens)}
          />
          <Stat
            label="Z cache (čtení)"
            value={formatNumber(done.usage.cache_read_tokens)}
          />
          <Stat
            label="Do cache (zápis)"
            value={formatNumber(done.usage.cache_creation_tokens)}
          />
          <Stat
            label="Výstupní tokeny"
            value={formatNumber(done.usage.output_tokens)}
          />
          <Stat label="Cena" value={formatCost(done.cost)} />
          <Stat label="Doba odpovědi" value={formatMs(done.latency_ms)} />
          {done.fallback && done.fallback.length > 0 && (
            <Stat
              label="Záložní model"
              value={done.fallback
                .map((f) => `${f.from ?? "?"} → ${f.to ?? "?"}`)
                .join(", ")}
            />
          )}
        </div>
      )}

      {message.error && (
        <p className="text-destructive">
          {message.error.message}{" "}
          <span className="font-mono">({message.error.code})</span>
        </p>
      )}
    </div>
  )
}
