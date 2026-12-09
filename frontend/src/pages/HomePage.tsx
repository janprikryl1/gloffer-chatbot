import { useState, type FC } from "react"
import { Link } from "react-router"
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/ui/card.tsx"
import { ActivityPanel } from "@/components/chat/ActivityPanel.tsx"
import { ChatPanel } from "@/components/chat/ChatPanel.tsx"
import { Notice } from "@/components/Notice.tsx"
import { PageHeader } from "@/components/PageHeader.tsx"
import { useChat } from "@/utils/hooks/useChat.ts"
import { useStatus } from "@/utils/hooks/useStatus.ts"

export const HomePage: FC = () => {
  const chat = useChat()
  const { data: status, isError } = useStatus()
  const [selectedId, setSelectedId] = useState<string | null>(null)

  const assistantMessages = chat.messages.filter((m) => m.role === "assistant")
  const selected =
    assistantMessages.find((m) => m.id === selectedId) ??
    assistantMessages.at(-1) ??
    null

  const disabledReason = isError
    ? "Backend neodpovídá."
    : status && !status.api_key_configured
      ? "Chat nemůže odpovídat: v .env chybí ANTHROPIC_API_KEY."
      : null

  return (
    <div className="mx-auto max-w-7xl space-y-6">
      <PageHeader
        title="AI chatbot nad produktovým katalogem"
        description={
          <>
            Ukázka zákaznického asistenta, který odpovídá jen z dat katalogu
            (přes 2 miliony produktů z Heureky). Model sám volá nástroje nad
            databází, výsledky skládá do odpovědi a ukazuje karty produktů.
            Stejné nástroje mohou přes{" "}
            <Link
              to="/pro-agenty"
              className="text-primary underline underline-offset-2"
            >
              MCP
            </Link>{" "}
            používat i jiní AI agenti.
          </>
        }
      />

      {status && !status.db.ok && (
        <Notice tone="error">
          Katalog není dostupný: {status.db.error ?? "neznámá chyba"}. Chat
          poběží, ale nástroje budou vracet chybu.
        </Notice>
      )}
      {status && status.messages_today >= status.daily_message_limit && (
        <Notice>
          Dnešní limit {status.daily_message_limit} zpráv je vyčerpán. Limit lze
          změnit v{" "}
          <Link to="/nastaveni" className="underline">
            nastavení
          </Link>
          .
        </Notice>
      )}

      <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <ChatPanel
          messages={chat.messages}
          isStreaming={chat.isStreaming}
          selectedId={selected?.id ?? null}
          onSelect={setSelectedId}
          onSend={(text) => {
            setSelectedId(null)
            void chat.send(text)
          }}
          onStop={chat.stop}
          onReset={() => {
            setSelectedId(null)
            chat.reset()
          }}
          disabledReason={disabledReason}
        />
        <Card className="h-fit lg:sticky lg:top-20 lg:max-h-[calc(100vh-11rem)] lg:overflow-y-auto">
          <CardHeader>
            <CardTitle className="text-base">Co se dělo</CardTitle>
          </CardHeader>
          <CardContent>
            <ActivityPanel message={selected} />
            {chat.conversationId && (
              <p className="mt-4 text-xs text-muted-foreground">
                Konverzace{" "}
                <span className="font-mono">
                  {chat.conversationId.slice(0, 8)}
                </span>{" "}
                je uložená v{" "}
                <Link
                  to={`/historie?id=${chat.conversationId}`}
                  className="underline"
                >
                  historii
                </Link>
                .
              </p>
            )}
          </CardContent>
        </Card>
      </div>
    </div>
  )
}
