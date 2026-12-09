export type Usage = {
  input_tokens: number
  output_tokens: number
  cache_read_tokens: number
  cache_creation_tokens: number
}

export type Status = {
  ok: boolean
  db: {
    ok: boolean
    error: string | null
    ms: number
    host?: string
    port?: string
    name?: string
  }
  api_key_configured: boolean
  php_version: string
  model: string
  effort: string
  conversations: number
  messages_today: number
  daily_message_limit: number
  mcp_protocol_versions: string[]
  last_error: { created_at: string; source: string; message: string } | null
}

export type Settings = {
  model: string
  effort: string
  max_tokens: number
  max_tool_rounds: number
  history_messages: number
  fallback_enabled: boolean
  daily_message_limit: number
}

export type Range = { min: number; max: number }

export type SettingsResponse = {
  settings: Settings
  defaults: Settings
  ranges: Record<
    | "max_tokens"
    | "max_tool_rounds"
    | "history_messages"
    | "daily_message_limit",
    Range
  >
  efforts: string[]
  fallback_models: string[]
}

export type Price = {
  input: number
  output: number
  cache_read: number
  cache_write: number
}

export type ModelInfo = {
  id: string
  display_name: string
  created_at: string | null
  max_input_tokens: number | null
  price: Price | null
}

export type ModelsResponse = {
  current: string
  models: ModelInfo[]
  prices: Record<string, Price>
  error: string | null
}

export type ModelTest =
  | {
      ok: true
      model: string
      ms: number
      answer: string
      stop_reason: string | null
      usage: Record<string, unknown>
      cost: number | null
    }
  | { ok: false; model: string; ms: number; error: string }

export type JsonSchema = {
  type?: string | string[]
  description?: string
  properties?: Record<string, JsonSchema>
  required?: string[]
  items?: JsonSchema
  enum?: unknown[]
  minimum?: number
  maximum?: number
  minLength?: number
  maxLength?: number
  minItems?: number
  maxItems?: number
  default?: unknown
}

export type ToolInfo = {
  name: string
  description: string
  input_schema: JsonSchema
  status_label: string
}

export type ToolRun = {
  tool: string
  input: Record<string, unknown>
  result: unknown
  is_error: boolean
  duration_ms: number
}

export type ToolCall = {
  id: string
  round: number
  name: string
  input: Record<string, unknown>
  is_error: boolean
  duration_ms: number
  result: unknown
}

export type FallbackInfo = {
  from?: string
  to?: string
  [key: string]: unknown
}

export type ConversationSummary = Usage & {
  id: string
  created_at: string
  updated_at: string
  first_question: string | null
  message_count: number
  cost: number
  errors: number
  model: string | null
}

export type StoredMessage = {
  id: number
  role: "user" | "assistant"
  content: string
  created_at: string
  model: string | null
  input_tokens: number | null
  output_tokens: number | null
  cache_read_tokens: number | null
  cache_creation_tokens: number | null
  cost: number | null
  latency_ms: number | null
  stop_reason: string | null
  stop_details: unknown
  thinking: string | null
  tool_calls: ToolCall[] | null
  tool_rounds: number | null
  fallback: FallbackInfo[] | null
  error: string | null
}

export type ConversationDetail = {
  id: string
  created_at: string
  updated_at: string
  messages: StoredMessage[]
}

export type UsageDay = Omit<Usage, never> & {
  day: string
  questions: number
  cost: number
}

export type UsageResponse = {
  days: number
  totals: Usage & { questions: number; cost: number; cache_share: number }
  today: UsageDay | null
  daily: UsageDay[]
}

export type McpCall = {
  id: number
  created_at: string
  method: string
  tool: string | null
  input: unknown
  duration_ms: number
  error: string | null
  client: string | null
  protocol_version: string | null
}

export type PromptResponse = {
  system_prompt: string
  request: Record<string, unknown>
  betas: string[]
  anthropic_version: string
}

export type SourceFile = {
  file: string
  language: "php" | "markdown"
  lines: number
  content: string
}

export type ProductCard = {
  id: number
  name: string
  category: string | null
  parameters?: Record<string, string>
  image: string | null
  url: string | null
  price: null
}

export type SearchResult = {
  category: string
  query: string
  count: number
  more_available: boolean
  products: ProductCard[]
  note: string | null
}

export type ProductDetail = {
  id: number
  name: string
  description: string | null
  category: string | null
  heureka_category: string | null
  ean: string | null
  parameters: Record<string, string>
  images: string[]
  url: string | null
  price: null
}

export type CompareResult = {
  products: ProductCard[]
  rows: {
    parameter: string
    values: Record<string, string | null>
    differs: boolean
  }[]
  missing_ids: number[]
  note: string | null
}
