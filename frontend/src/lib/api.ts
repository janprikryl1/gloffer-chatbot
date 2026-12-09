import type { QueryClient } from "@tanstack/react-query"
import type {
  ConversationDetail,
  ConversationSummary,
  McpCall,
  ModelTest,
  ModelsResponse,
  PromptResponse,
  Settings,
  SettingsResponse,
  SourceFile,
  Status,
  ToolInfo,
  ToolRun,
  UsageResponse,
} from "@/lib/types.ts"

export class ApiError extends Error {
  readonly status: number
  readonly body: unknown

  constructor(status: number, message: string, body: unknown) {
    super(message)
    this.status = status
    this.body = body
  }
}

export const AUTH_REQUIRED_EVENT = "gloffer:auth-required"

/** Any 401 sends the app back to the login screen (the session expired or the password changed). */
export const notifyAuthRequired = () =>
  window.dispatchEvent(new Event(AUTH_REQUIRED_EVENT))

/** Drops cached data from the previous session but keeps the auth query observed by AuthGate. */
export const setAuthenticated = (
  queryClient: QueryClient,
  authenticated: boolean
) => {
  queryClient.removeQueries({ predicate: (q) => q.queryKey[0] !== "auth" })
  queryClient.setQueryData(["auth"], { required: true, authenticated })
}

async function request<T>(path: string, init?: RequestInit): Promise<T> {
  const response = await fetch(path, {
    ...init,
    headers: {
      Accept: "application/json",
      ...(init?.body ? { "Content-Type": "application/json" } : {}),
      ...init?.headers,
    },
  })
  const text = await response.text()
  let body: unknown = null
  try {
    body = text ? JSON.parse(text) : null
  } catch {
    body = text
  }
  if (response.status === 401 && !path.startsWith("/api/login")) {
    notifyAuthRequired()
  }
  if (!response.ok) {
    const message =
      body && typeof body === "object" && "error" in body
        ? String((body as { error: unknown }).error)
        : `Požadavek selhal (HTTP ${response.status}).`
    throw new ApiError(response.status, message, body)
  }
  return body as T
}

const json = (method: string, data: unknown): RequestInit => ({
  method,
  body: JSON.stringify(data),
})

export const api = {
  auth: () =>
    request<{ required: boolean; authenticated: boolean }>("/api/auth"),
  login: (password: string) =>
    request<{ ok: boolean }>("/api/login", json("POST", { password })),
  logout: () => request<{ ok: boolean }>("/api/logout", { method: "POST" }),
  status: () => request<Status>("/api/status"),
  settings: () => request<SettingsResponse>("/api/settings"),
  saveSettings: (settings: Partial<Settings>) =>
    request<{ settings: Settings }>("/api/settings", json("PUT", settings)),
  testSettings: (settings: Partial<Settings>, save: boolean) =>
    request<{ test: ModelTest; saved: boolean; settings: Settings }>(
      "/api/settings/test",
      json("POST", { ...settings, save })
    ),
  models: () => request<ModelsResponse>("/api/models"),
  prompt: () => request<PromptResponse>("/api/prompt"),
  tools: () => request<{ tools: ToolInfo[] }>("/api/tools"),
  runTool: (name: string, input: unknown) =>
    request<ToolRun>(
      `/api/tools/${encodeURIComponent(name)}/run`,
      json("POST", input)
    ),
  conversations: (limit: number, offset: number) =>
    request<{
      conversations: ConversationSummary[]
      total: number
      limit: number
      offset: number
    }>(`/api/conversations?limit=${limit}&offset=${offset}`),
  conversation: (id: string) =>
    request<ConversationDetail>(`/api/conversations/${encodeURIComponent(id)}`),
  deleteConversation: (id: string) =>
    request<{ deleted: number }>(
      `/api/conversations/${encodeURIComponent(id)}`,
      { method: "DELETE" }
    ),
  deleteAllConversations: () =>
    request<{ deleted: number }>("/api/conversations", { method: "DELETE" }),
  usage: (days: number) => request<UsageResponse>(`/api/usage?days=${days}`),
  mcpLog: (limit: number) =>
    request<{ calls: McpCall[] }>(`/api/mcp-log?limit=${limit}`),
  sourceFiles: () => request<{ files: string[] }>("/api/source"),
  source: (file: string) =>
    request<SourceFile>(`/api/source?file=${encodeURIComponent(file)}`),
}

export type McpResponse = {
  status: number
  headers: Record<string, string>
  body: unknown
}

export async function mcpRequest(
  method: string,
  params: Record<string, unknown> | undefined,
  id: number | null
): Promise<McpResponse> {
  const message: Record<string, unknown> = { jsonrpc: "2.0", method }
  if (params) message.params = params
  if (id !== null) message.id = id
  const response = await fetch("/mcp", {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
      Accept: "application/json, text/event-stream",
      "MCP-Protocol-Version": "2025-11-25",
    },
    body: JSON.stringify(message),
  })
  if (response.status === 401) notifyAuthRequired()
  const text = await response.text()
  let body: unknown = null
  try {
    body = text ? JSON.parse(text) : null
  } catch {
    body = text
  }
  const headers: Record<string, string> = {}
  response.headers.forEach((value, key) => {
    headers[key] = value
  })
  return { status: response.status, headers, body }
}
