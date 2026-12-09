import { notifyAuthRequired } from "@/lib/api.ts"
import type { FallbackInfo, ToolCall, Usage } from "@/lib/types.ts"

export type DoneEvent = {
  conversation_id: string
  model: string
  stop_reason: string | null
  usage: Usage
  cost: number | null
  latency_ms: number
  tool_rounds: number
  requests: number
  fallback: FallbackInfo[] | null
}

export type ChatEvent =
  | { event: "conversation"; data: { id: string } }
  | { event: "delta"; data: { text: string } }
  | { event: "replace"; data: { text: string } }
  | { event: "thinking"; data: { text: string } }
  | {
      event: "tool"
      data: {
        id: string
        name: string
        label: string
        status: "requested" | "running"
        input?: Record<string, unknown>
      }
    }
  | { event: "tool_result"; data: ToolCall }
  | { event: "done"; data: DoneEvent }
  | { event: "error"; data: { code: string; message: string } }

/** Reads the SSE answer of POST /api/chat; EventSource cannot send a POST body. */
export async function streamChat(
  message: string,
  conversationId: string | null,
  onEvent: (event: ChatEvent) => void,
  signal?: AbortSignal
): Promise<void> {
  const response = await fetch("/api/chat", {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
      Accept: "text/event-stream",
    },
    body: JSON.stringify({ message, conversation_id: conversationId }),
    signal,
  })

  if (response.status === 401) notifyAuthRequired()
  if (!response.ok || !response.body) {
    let text = `Požadavek selhal (HTTP ${response.status}).`
    try {
      const body = (await response.json()) as { error?: string }
      if (body.error) text = body.error
    } catch {
      // The body is not JSON; keep the generic message.
    }
    onEvent({ event: "error", data: { code: "http_error", message: text } })
    return
  }

  const reader = response.body.pipeThrough(new TextDecoderStream()).getReader()
  let buffer = ""
  for (;;) {
    const { value, done } = await reader.read()
    if (done) break
    buffer += value.replace(/\r\n/g, "\n")
    let boundary = buffer.indexOf("\n\n")
    while (boundary !== -1) {
      const block = buffer.slice(0, boundary)
      buffer = buffer.slice(boundary + 2)
      const parsed = parseBlock(block)
      if (parsed) onEvent(parsed)
      boundary = buffer.indexOf("\n\n")
    }
  }
}

function parseBlock(block: string): ChatEvent | null {
  let event = "message"
  const data: string[] = []
  for (const line of block.split("\n")) {
    if (line.startsWith(":")) continue
    if (line.startsWith("event:")) event = line.slice(6).trim()
    else if (line.startsWith("data:")) data.push(line.slice(5).trimStart())
  }
  if (data.length === 0) return null
  try {
    return { event, data: JSON.parse(data.join("\n")) } as ChatEvent
  } catch {
    return null
  }
}
