import { useCallback, useRef, useState } from "react"
import { useQueryClient } from "@tanstack/react-query"
import { streamChat, type ChatEvent } from "@/lib/chatStream.ts"
import type { ChatMessage, ToolActivity } from "@/lib/chatTypes.ts"

let messageCount = 0
const newId = () => `message-${++messageCount}`

function applyEvent(message: ChatMessage, event: ChatEvent): ChatMessage {
  switch (event.event) {
    case "delta":
      return { ...message, text: message.text + event.data.text }
    case "replace":
      return { ...message, text: event.data.text }
    case "thinking":
      return { ...message, thinking: message.thinking + event.data.text }
    case "tool": {
      const existing = message.tools.find((t) => t.id === event.data.id)
      const next: ToolActivity = {
        ...existing,
        id: event.data.id,
        name: event.data.name,
        label: event.data.label,
        status: event.data.status,
        input: event.data.input ?? existing?.input,
      }
      return {
        ...message,
        tools: existing
          ? message.tools.map((t) => (t.id === next.id ? next : t))
          : [...message.tools, next],
      }
    }
    case "tool_result": {
      const call = event.data
      const known = message.tools.some((t) => t.id === call.id)
      const finished: ToolActivity = {
        id: call.id,
        name: call.name,
        label: call.name,
        input: call.input,
        status: call.is_error ? "error" : "done",
        call,
      }
      return {
        ...message,
        tools: known
          ? message.tools.map((t) =>
              t.id === call.id ? { ...t, ...finished, label: t.label } : t
            )
          : [...message.tools, finished],
      }
    }
    case "done":
      return { ...message, done: event.data, streaming: false }
    case "error":
      return { ...message, error: event.data, streaming: false }
    default:
      return message
  }
}

export function useChat() {
  const queryClient = useQueryClient()
  const [messages, setMessages] = useState<ChatMessage[]>([])
  const [conversationId, setConversationId] = useState<string | null>(null)
  const [isStreaming, setIsStreaming] = useState(false)
  const abortRef = useRef<AbortController | null>(null)

  const send = useCallback(
    async (text: string) => {
      const question = text.trim()
      if (!question || isStreaming) return

      const assistantId = newId()
      const now = Date.now()
      setMessages((prev) => [
        ...prev,
        {
          id: newId(),
          role: "user",
          text: question,
          thinking: "",
          tools: [],
          streaming: false,
          startedAt: now,
        },
        {
          id: assistantId,
          role: "assistant",
          text: "",
          thinking: "",
          tools: [],
          streaming: true,
          startedAt: now,
        },
      ])
      setIsStreaming(true)

      const controller = new AbortController()
      abortRef.current = controller
      const update = (event: ChatEvent) => {
        if (event.event === "conversation") {
          setConversationId(event.data.id)
          return
        }
        setMessages((prev) =>
          prev.map((m) => (m.id === assistantId ? applyEvent(m, event) : m))
        )
      }

      try {
        await streamChat(question, conversationId, update, controller.signal)
      } catch (error) {
        const aborted = controller.signal.aborted
        update({
          event: "error",
          data: {
            code: aborted ? "aborted" : "network_error",
            message: aborted
              ? "Odpověď byla přerušena."
              : `Spojení se serverem se přerušilo. ${error instanceof Error ? error.message : ""}`.trim(),
          },
        })
      } finally {
        setMessages((prev) =>
          prev.map((m) =>
            m.id === assistantId && m.streaming
              ? {
                  ...m,
                  streaming: false,
                  error: m.error ?? {
                    code: "incomplete",
                    message: "Odpověď skončila předčasně.",
                  },
                }
              : m
          )
        )
        setIsStreaming(false)
        abortRef.current = null
        void queryClient.invalidateQueries({ queryKey: ["status"] })
        void queryClient.invalidateQueries({ queryKey: ["conversations"] })
        void queryClient.invalidateQueries({ queryKey: ["usage"] })
      }
    },
    [conversationId, isStreaming, queryClient]
  )

  const stop = useCallback(() => abortRef.current?.abort(), [])

  const reset = useCallback(() => {
    abortRef.current?.abort()
    setMessages([])
    setConversationId(null)
  }, [])

  return { messages, conversationId, isStreaming, send, stop, reset }
}
