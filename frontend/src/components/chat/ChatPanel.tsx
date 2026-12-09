import { useEffect, useRef, useState, type FC, type KeyboardEvent } from "react"
import { Loader2, RotateCcw, Send, Sparkles, Square, User } from "lucide-react"
import { Button } from "@/components/ui/button.tsx"
import { Textarea } from "@/components/ui/textarea.tsx"
import { CompareTable } from "@/components/chat/CompareTable.tsx"
import { Markdown } from "@/components/chat/Markdown.tsx"
import { ProductCards } from "@/components/chat/ProductCards.tsx"
import { config } from "@/config.ts"
import {
  comparisonFromMessage,
  productsFromMessage,
} from "@/lib/chatResults.ts"
import type { ChatMessage } from "@/lib/chatTypes.ts"
import { formatCost, formatMs } from "@/lib/format.ts"
import { cn } from "@/lib/utils.ts"

const SUGGESTED_QUERIES = [
  "Hledám zatemňovací závěsy do ložnice, ideálně šedé.",
  "Jaké kategorie v katalogu máte?",
  "Hledám powerbanku 20000 mAh s rychlým nabíjením.",
  "Porovnej powerbanky LAMAX 20000 mAh Fast Charge a Xiaomi Redmi 18W 20000 mAh.",
  "Máte iPhone 15 Pro?",
]

const ProductSection: FC<{ message: ChatMessage }> = ({ message }) => {
  const [showAll, setShowAll] = useState(false)
  const { mentioned, all } = productsFromMessage(message)
  const comparison = comparisonFromMessage(message)
  if (message.streaming) return null

  const fallback = mentioned.length > 0 ? mentioned : all.slice(0, 4)
  const visible = showAll ? all : fallback
  const hidden = all.length - visible.length

  return (
    <>
      {comparison && <CompareTable data={comparison} />}
      {!comparison && visible.length > 0 && <ProductCards products={visible} />}
      {!comparison && hidden > 0 && (
        <Button
          variant="link"
          size="sm"
          className="h-auto p-0"
          onClick={() => setShowAll(true)}
        >
          Zobrazit všechny nalezené produkty ({all.length})
        </Button>
      )}
    </>
  )
}

const AssistantBubble: FC<{
  message: ChatMessage
  selected: boolean
  onSelect: () => void
}> = ({ message, selected, onSelect }) => {
  const runningTool = [...message.tools]
    .reverse()
    .find((t) => t.status === "running" || t.status === "requested")
  return (
    <div className="flex gap-3">
      <div className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground">
        <Sparkles className="size-3.5" />
      </div>
      <div className="min-w-0 flex-1 space-y-3">
        {message.text && <Markdown>{message.text}</Markdown>}
        {message.streaming && (
          <div className="flex items-center gap-2 text-sm text-muted-foreground">
            <Loader2 className="size-3.5 animate-spin" />
            {runningTool
              ? runningTool.label
              : message.text
                ? "Píšu…"
                : "Přemýšlím…"}
          </div>
        )}
        {message.error && (
          <div className="rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive dark:text-red-400">
            {message.error.message}
          </div>
        )}
        <ProductSection message={message} />
        {!message.streaming && (
          <button
            type="button"
            onClick={onSelect}
            className={cn(
              "text-xs text-muted-foreground hover:text-foreground",
              selected && "font-medium text-foreground"
            )}
          >
            {message.tools.length}{" "}
            {message.tools.length === 1
              ? "nástroj"
              : message.tools.length >= 2 && message.tools.length <= 4
                ? "nástroje"
                : "nástrojů"}
            {message.done &&
              ` · ${formatMs(message.done.latency_ms)} · ${formatCost(message.done.cost)}`}
            {" · Co se dělo"}
          </button>
        )}
      </div>
    </div>
  )
}

type Props = {
  messages: ChatMessage[]
  isStreaming: boolean
  selectedId: string | null
  onSelect: (id: string) => void
  onSend: (text: string) => void
  onStop: () => void
  onReset: () => void
  disabledReason?: string | null
}

export const ChatPanel: FC<Props> = ({
  messages,
  isStreaming,
  selectedId,
  onSelect,
  onSend,
  onStop,
  onReset,
  disabledReason,
}) => {
  const [draft, setDraft] = useState("")
  const scrollRef = useRef<HTMLDivElement>(null)
  const lastMessage = messages.at(-1)

  // Follow the stream only while the reader is already at the bottom.
  useEffect(() => {
    const el = scrollRef.current
    if (!el || !lastMessage) return
    const nearBottom = el.scrollHeight - el.scrollTop - el.clientHeight < 160
    if (nearBottom || lastMessage.role === "user" || lastMessage.text === "") {
      el.scrollTop = el.scrollHeight
    }
  }, [lastMessage])

  const submit = (text = draft) => {
    if (!text.trim() || isStreaming || disabledReason) return
    onSend(text)
    setDraft("")
  }

  const onKeyDown = (event: KeyboardEvent<HTMLTextAreaElement>) => {
    if (
      event.key === "Enter" &&
      !event.shiftKey &&
      !event.nativeEvent.isComposing
    ) {
      event.preventDefault()
      submit()
    }
  }

  return (
    <div className="flex h-[calc(100vh-11rem)] min-h-[520px] flex-col rounded-xl border bg-card">
      <div className="flex items-center justify-between border-b px-4 py-2">
        <span className="text-sm font-medium">
          Chat se zákaznickým asistentem
        </span>
        <Button
          variant="ghost"
          size="sm"
          onClick={onReset}
          disabled={messages.length === 0}
        >
          <RotateCcw /> Nová konverzace
        </Button>
      </div>

      <div
        ref={scrollRef}
        className="flex-1 space-y-6 overflow-y-auto px-4 py-4"
      >
        {messages.length === 0 && (
          <div className="flex h-full flex-col items-center justify-center gap-4 text-center">
            <div className="space-y-1">
              <p className="font-medium">Na co se chcete zeptat?</p>
              <p className="text-sm text-muted-foreground">
                Asistent hledá jen v produktovém katalogu. Ceny katalog
                neobsahuje.
              </p>
            </div>
            <div className="flex max-w-xl flex-wrap justify-center gap-2">
              {SUGGESTED_QUERIES.map((query) => (
                <Button
                  key={query}
                  variant="outline"
                  size="sm"
                  className="h-auto max-w-full shrink py-1.5 text-left whitespace-normal"
                  onClick={() => submit(query)}
                  disabled={Boolean(disabledReason)}
                >
                  {query}
                </Button>
              ))}
            </div>
          </div>
        )}

        {messages.map((message) =>
          message.role === "user" ? (
            <div key={message.id} className="flex justify-end gap-3">
              <div className="max-w-[80%] rounded-2xl rounded-tr-sm bg-primary px-3.5 py-2 text-sm whitespace-pre-wrap text-primary-foreground">
                {message.text}
              </div>
              <div className="flex size-7 shrink-0 items-center justify-center rounded-full bg-muted">
                <User className="size-3.5" />
              </div>
            </div>
          ) : (
            <AssistantBubble
              key={message.id}
              message={message}
              selected={message.id === selectedId}
              onSelect={() => onSelect(message.id)}
            />
          )
        )}
      </div>

      <form
        className="space-y-1.5 border-t p-3"
        onSubmit={(event) => {
          event.preventDefault()
          submit()
        }}
      >
        <div className="flex items-end gap-2">
          <Textarea
            value={draft}
            onChange={(event) => setDraft(event.target.value)}
            onKeyDown={onKeyDown}
            placeholder={
              disabledReason ??
              "Napište dotaz… (Enter odešle, Shift+Enter nový řádek)"
            }
            maxLength={config.maxMessageLength}
            rows={2}
            disabled={Boolean(disabledReason)}
            className="max-h-40 min-h-[2.5rem] resize-none"
          />
          {isStreaming ? (
            <Button
              type="button"
              variant="outline"
              size="icon-lg"
              onClick={onStop}
              aria-label="Zastavit"
            >
              <Square />
            </Button>
          ) : (
            <Button
              type="submit"
              size="icon-lg"
              disabled={!draft.trim() || Boolean(disabledReason)}
              aria-label="Odeslat"
            >
              <Send />
            </Button>
          )}
        </div>
        <div className="flex justify-between text-[11px] text-muted-foreground">
          <span>
            Odpovědi generuje AI a mohou obsahovat chyby. Údaje ověřte u
            prodejce.
          </span>
          <span>
            {draft.length}/{config.maxMessageLength}
          </span>
        </div>
      </form>
    </div>
  )
}
