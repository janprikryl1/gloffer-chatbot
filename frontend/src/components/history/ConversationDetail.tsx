import type { FC } from "react"
import { useQuery } from "@tanstack/react-query"
import { AlertCircle, CheckCircle2 } from "lucide-react"
import { Badge } from "@/components/ui/badge.tsx"
import { Skeleton } from "@/components/ui/skeleton.tsx"
import { JsonBlock } from "@/components/CodeBlock.tsx"
import { Markdown } from "@/components/chat/Markdown.tsx"
import { Notice } from "@/components/Notice.tsx"
import { api } from "@/lib/api.ts"
import {
  formatCost,
  formatDateTime,
  formatMs,
  formatNumber,
} from "@/lib/format.ts"
import type { StoredMessage } from "@/lib/types.ts"

const AssistantMeta: FC<{ message: StoredMessage }> = ({ message }) => (
  <div className="flex flex-wrap gap-1.5 text-[11px]">
    {message.model && (
      <Badge variant="outline" className="font-mono">
        {message.model}
      </Badge>
    )}
    {message.stop_reason && (
      <Badge variant="outline">{message.stop_reason}</Badge>
    )}
    <Badge variant="outline">{formatMs(message.latency_ms)}</Badge>
    <Badge variant="outline">{formatCost(message.cost)}</Badge>
    <Badge variant="outline">
      in {formatNumber(message.input_tokens)} · cache{" "}
      {formatNumber(message.cache_read_tokens)}/
      {formatNumber(message.cache_creation_tokens)} · out{" "}
      {formatNumber(message.output_tokens)}
    </Badge>
    {message.fallback?.map((f) => (
      <Badge key={`${f.from}-${f.to}`} variant="secondary">
        záložní model {f.from} → {f.to}
      </Badge>
    ))}
  </div>
)

export const ConversationDetail: FC<{ id: string }> = ({ id }) => {
  const { data, isLoading, isError, error } = useQuery({
    queryKey: ["conversation", id],
    queryFn: () => api.conversation(id),
  })

  if (isLoading) return <Skeleton className="h-64" />
  if (isError) return <Notice tone="error">{error.message}</Notice>
  if (!data) return null

  return (
    <div className="space-y-4">
      <p className="text-xs text-muted-foreground">
        <span className="font-mono">{data.id}</span> · založena{" "}
        {formatDateTime(data.created_at)}
      </p>
      {data.messages.map((message) =>
        message.role === "user" ? (
          <div
            key={message.id}
            className="rounded-lg bg-primary/10 px-3 py-2 text-sm whitespace-pre-wrap"
          >
            <div className="mb-1 text-[11px] text-muted-foreground">
              Zákazník · {formatDateTime(message.created_at)}
            </div>
            {message.content}
          </div>
        ) : (
          <div
            key={message.id}
            className="space-y-2 rounded-lg border px-3 py-2"
          >
            <AssistantMeta message={message} />
            {message.error && <Notice tone="error">{message.error}</Notice>}
            {message.content && <Markdown>{message.content}</Markdown>}
            {message.tool_calls && message.tool_calls.length > 0 && (
              <details>
                <summary className="cursor-pointer text-xs text-muted-foreground">
                  Volání nástrojů ({message.tool_calls.length})
                </summary>
                <ol className="mt-2 space-y-2">
                  {message.tool_calls.map((call) => (
                    <li
                      key={call.id}
                      className="space-y-1 rounded border p-2 text-xs"
                    >
                      <div className="flex items-center gap-2">
                        {call.is_error ? (
                          <AlertCircle className="size-3.5 text-destructive" />
                        ) : (
                          <CheckCircle2 className="size-3.5 text-emerald-600" />
                        )}
                        <span className="font-mono font-medium">
                          {call.name}
                        </span>
                        <span className="text-muted-foreground">
                          kolo {call.round} · {formatMs(call.duration_ms)}
                        </span>
                      </div>
                      <JsonBlock value={call.input} maxHeight="10rem" />
                      <details>
                        <summary className="cursor-pointer text-muted-foreground">
                          Výsledek
                        </summary>
                        <JsonBlock
                          value={call.result}
                          maxHeight="20rem"
                          className="mt-1"
                        />
                      </details>
                    </li>
                  ))}
                </ol>
              </details>
            )}
            {message.thinking && (
              <details>
                <summary className="cursor-pointer text-xs text-muted-foreground">
                  Shrnutí uvažování
                </summary>
                <p className="mt-1 rounded bg-muted/50 p-2 text-xs whitespace-pre-wrap">
                  {message.thinking}
                </p>
              </details>
            )}
            {message.stop_details != null && (
              <details>
                <summary className="cursor-pointer text-xs text-muted-foreground">
                  stop_details
                </summary>
                <JsonBlock value={message.stop_details} className="mt-1" />
              </details>
            )}
          </div>
        )
      )}
    </div>
  )
}
