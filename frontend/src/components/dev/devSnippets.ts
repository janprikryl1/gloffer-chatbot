export const REQUEST_EXAMPLE = `{
  "model": "claude-opus-5-5",
  "max_tokens": 16000,
  "stream": true,
  "thinking": { "type": "adaptive", "display": "summarized" },
  "output_config": { "effort": "low" },
  "system": [
    { "type": "text", "text": "Jsi zákaznický asistent…", "cache_control": { "type": "ephemeral" } },
    { "type": "text", "text": "Dnešní datum: 2026-12-09" }
  ],
  "tools": [
    {
      "name": "search_products",
      "description": "Hledá produkty v jedné kategorii…",
      "input_schema": { "type": "object", "properties": { "…": {} }, "required": ["query", "category"] },
      "eager_input_streaming": true
    }
  ],
  "messages": [
    { "role": "user", "content": [{ "type": "text", "text": "Hledám powerbanku 20000 mAh", "cache_control": { "type": "ephemeral" } }] }
  ]
}`

export const TOOL_USE_EXAMPLE = `{
  "role": "assistant",
  "content": [
    { "type": "thinking", "thinking": "Zákazník chce powerbanku…", "signature": "…" },
    {
      "type": "tool_use",
      "id": "toolu_01A…",
      "name": "search_products",
      "input": {
        "query": "fast charge",
        "category": "Elektronika > Baterie a nabíjení > Powerbanky",
        "filters": [{ "property": "Kapacita", "value": "20000 mAh" }]
      }
    }
  ],
  "stop_reason": "tool_use"
}`

export const TOOL_RESULT_EXAMPLE = `{
  "role": "user",
  "content": [
    {
      "type": "tool_result",
      "tool_use_id": "toolu_01A…",
      "content": "{\\"category\\":\\"Elektronika > Baterie a nabíjení > Powerbanky\\",\\"count\\":5,\\"products\\":[…]}",
      "is_error": false
    }
  ]
}`

export const TOOL_INTERFACE = `interface ChatTool
{
    public function name(): string;          // snake_case, unikátní
    public function description(): string;   // instrukce pro model, česky
    public function inputSchema(): array;    // JSON Schema vstupu
    public function statusLabel(): string;   // text do UI během běhu
    public function execute(array $input): array; // vstup je už zvalidovaný
}`

export const NEW_TOOL_EXAMPLE = `final class ListBrands extends AbstractTool
{
    public function name(): string
    {
        return 'list_brands';
    }

    public function description(): string
    {
        return 'Vrátí nejčastější značky v kategorii. Použij, když zákazník '
            . 'zmíní značku a nevíš, jak je v katalogu zapsaná.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'category' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 300,
                    'description' => 'Celá cesta kategorie z list_categories.'],
            ],
            'required' => ['category'],
        ];
    }

    public function statusLabel(): string
    {
        return 'Zjišťuji značky…';
    }

    public function execute(array $input): array
    {
        $category = $this->resolveCategory($input['category']);
        // dotaz přes CatalogService / repozitář, vždy s filtrem na kategorii
        return ['category' => $category['path'], 'brands' => []];
    }
}`

export const REGISTER_TOOL = `// src/Services.php → tools()
return [
    new ListCategories($catalog),
    new GetCategoryFilters($catalog),
    new SearchProducts($catalog),
    new GetProduct($catalog),
    new CompareProducts($catalog),
    new ListBrands($catalog), // nový nástroj: chat i MCP ho uvidí hned
];`

export const STREAM_READER = `type ChatEvent =
  | { event: "conversation"; data: { id: string } }
  | { event: "delta"; data: { text: string } }
  | { event: "replace"; data: { text: string } }
  | { event: "thinking"; data: { text: string } }
  | { event: "tool"; data: { id: string; name: string; label: string; status: "requested" | "running"; input?: unknown } }
  | { event: "tool_result"; data: { id: string; name: string; round: number; input: unknown; result: unknown; is_error: boolean; duration_ms: number } }
  | { event: "done"; data: { conversation_id: string; model: string; stop_reason: string | null; usage: Record<string, number>; cost: number | null; latency_ms: number } }
  | { event: "error"; data: { code: string; message: string } }

export async function askAssistant(
  message: string,
  conversationId: string | null,
  onEvent: (event: ChatEvent) => void,
  signal?: AbortSignal,
): Promise<void> {
  const response = await fetch("/api/chat", {
    method: "POST",
    headers: { "Content-Type": "application/json", Accept: "text/event-stream" },
    body: JSON.stringify({ message, conversation_id: conversationId }),
    signal,
  })
  if (!response.ok || !response.body) {
    const body = await response.json().catch(() => ({}))
    onEvent({ event: "error", data: { code: "http_error", message: body.error ?? \`HTTP \${response.status}\` } })
    return
  }

  const reader = response.body.pipeThrough(new TextDecoderStream()).getReader()
  let buffer = ""
  for (;;) {
    const { value, done } = await reader.read()
    if (done) break
    buffer += value
    let end: number
    while ((end = buffer.indexOf("\\n\\n")) !== -1) {
      const block = buffer.slice(0, end)
      buffer = buffer.slice(end + 2)
      let event = "message"
      let data = ""
      for (const line of block.split("\\n")) {
        if (line.startsWith("event:")) event = line.slice(6).trim()
        else if (line.startsWith("data:")) data += line.slice(5).trim()
      }
      if (data) onEvent({ event, data: JSON.parse(data) } as ChatEvent)
    }
  }
}

// použití
let conversationId: string | null = null
let answer = ""
await askAssistant("Hledám zatemňovací závěsy", conversationId, (e) => {
  if (e.event === "conversation") conversationId = e.data.id
  if (e.event === "delta") answer += e.data.text        // vykreslit průběžně
  if (e.event === "replace") answer = e.data.text       // model stáhl mezitext před nástrojem
  if (e.event === "tool") showStatus(e.data.label)      // "Hledám produkty…"
  if (e.event === "error") showError(e.data.message)    // text je pro zákazníka
})`

export const SSE_WIRE = `event: conversation
data: {"id":"3f2a…"}

event: tool
data: {"id":"toolu_01…","name":"search_products","label":"Hledám produkty…","status":"requested"}

event: tool_result
data: {"id":"toolu_01…","round":1,"name":"search_products","is_error":false,"duration_ms":97,"input":{…},"result":{…}}

event: delta
data: {"text":"Našel jsem tyto powerbanky:"}

event: done
data: {"conversation_id":"3f2a…","model":"claude-opus-5-5","stop_reason":"end_turn","usage":{…},"cost":0.048,"latency_ms":9120,"tool_rounds":2,"requests":3,"fallback":null}`

export const NGINX = `location /api/chat {
    proxy_pass http://backend:80;
    proxy_http_version 1.1;
    proxy_set_header Host $host;
    proxy_buffering off;          # jinak přijde odpověď najednou
    proxy_cache off;
    gzip off;
    proxy_read_timeout 300s;      # odpověď s nástroji trvá desítky sekund
}

location /mcp {
    proxy_pass http://backend:80;
    proxy_set_header Host $host;  # kontrola Origin porovnává s Host
}`

export const BAD_GOOD = [
  {
    title: "Popis nástroje",
    bad: "Vyhledá produkty.",
    good: "Hledá produkty v jedné kategorii podle slov v názvu a volitelných filtrů. Kategorii zjisti přes list_categories, hodnoty filtrů přes get_category_filters (musí přesně odpovídat). Vrací nejvýš 20 produktů bez cen.",
    why: "Model nevidí kód. Z popisu musí poznat, kdy nástroj použít, odkud vzít vstupy a co nečekat.",
  },
  {
    title: "Chybová zpráva nástroje",
    bad: '{"error": "SQLSTATE[HY000]: General error: 3024"}',
    good: '{"error": "Dotaz trval příliš dlouho. Zkus užší kategorii nebo konkrétnější slova."}',
    why: "Chyba je instrukce pro další krok. Technický kód model neopraví, radu ano. Navíc neprozradí interní detaily.",
  },
  {
    title: "Pravidlo v systémovém promptu",
    bad: "NIKDY nevymýšlej produkty!!!",
    good: "Uváděj jen produkty a parametry, které vrátil nástroj. Když v katalogu něco není, řekni to a nabídni nejbližší alternativu z katalogu.",
    why: "Současné modely berou pokyny doslova; křik nepomáhá. Pomáhá říct, co dělat místo toho, a proč.",
  },
  {
    title: "Výsledek nástroje",
    bad: "Celý řádek z databáze se 40 sloupci a HTML popisem.",
    good: "Jen pole, která model potřebuje: id, název, kategorie, pár relevantních parametrů, odkaz.",
    why: "Každý token výsledku se platí a v dalších kolech se posílá znovu. Šum navíc zhoršuje odpovědi.",
  },
]
