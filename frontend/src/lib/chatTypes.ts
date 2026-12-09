import type { DoneEvent } from "@/lib/chatStream.ts"
import type { ToolCall } from "@/lib/types.ts"

export type ToolActivity = {
  id: string
  name: string
  label: string
  status: "requested" | "running" | "done" | "error"
  input?: Record<string, unknown>
  call?: ToolCall
}

export type ChatMessage = {
  id: string
  role: "user" | "assistant"
  text: string
  thinking: string
  tools: ToolActivity[]
  streaming: boolean
  startedAt: number
  done?: DoneEvent
  error?: { code: string; message: string }
}
