import { useState, type FC } from "react"
import { useMutation, useQuery } from "@tanstack/react-query"
import { Loader2, Play } from "lucide-react"
import { Link } from "react-router"
import { Badge } from "@/components/ui/badge.tsx"
import { Button } from "@/components/ui/button.tsx"
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card.tsx"
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select.tsx"
import { Skeleton } from "@/components/ui/skeleton.tsx"
import {
  Tabs,
  TabsContent,
  TabsList,
  TabsTrigger,
} from "@/components/ui/tabs.tsx"
import { Textarea } from "@/components/ui/textarea.tsx"
import { CodeBlock, JsonBlock } from "@/components/CodeBlock.tsx"
import { CopyButton } from "@/components/CopyButton.tsx"
import { Notice } from "@/components/Notice.tsx"
import { PageHeader } from "@/components/PageHeader.tsx"
import { mcpEndpoint } from "@/config.ts"
import { mcpRequest, type McpResponse } from "@/lib/api.ts"
import { TOOL_EXAMPLES, firstExample } from "@/lib/toolExamples.ts"
import { useStatus } from "@/utils/hooks/useStatus.ts"

type McpTool = { name: string }

const resultOf = <T,>(response: McpResponse): T | null => {
  const body = response.body as { result?: T } | null
  return body?.result ?? null
}

const connectSnippets = (endpoint: string) => ({
  claudeCode: `claude mcp add --transport http gloffer ${endpoint} \\
  --header "Authorization: Bearer HESLO"

claude mcp list`,
  claudeDesktop: `{
  "mcpServers": {
    "gloffer": {
      "command": "npx",
      "args": [
        "-y", "mcp-remote", "${endpoint}",
        "--header", "Authorization:\${GLOFFER_AUTH}"
      ],
      "env": { "GLOFFER_AUTH": "Bearer HESLO" }
    }
  }
}`,
  apiJson: `{
  "model": "claude-opus-5-5",
  "max_tokens": 16000,
  "mcp_servers": [
    {
      "type": "url",
      "url": "${endpoint}",
      "name": "gloffer",
      "authorization_token": "HESLO"
    }
  ],
  "tools": [
    { "type": "mcp_toolset", "mcp_server_name": "gloffer" }
  ],
  "messages": [
    { "role": "user", "content": "Najdi powerbanku 20000 mAh s rychlým nabíjením." }
  ]
}`,
  curl: `curl https://api.anthropic.com/v1/messages \\
  -H "x-api-key: $ANTHROPIC_API_KEY" \\
  -H "anthropic-version: 2026-10-21" \\
  -H "anthropic-beta: mcp-client-2025-11-20" \\
  -H "content-type: application/json" \\
  -d @request.json`,
  antigravity: `{
  "mcpServers": {
    "gloffer": {
      "serverUrl": "${endpoint}",
      "headers": { "Authorization": "Bearer HESLO" }
    }
  }
}`,
  antigravityCli: `agy mcp add --type http -H "Authorization: Bearer HESLO" gloffer ${endpoint}`,
  openAi: `curl https://api.openai.com/v1/responses \\
  -H "Authorization: Bearer $OPENAI_API_KEY" \\
  -H "Content-Type: application/json" \\
  -d '{
    "model": "gpt-6.3-astra",
    "tools": [
      {
        "type": "mcp",
        "server_label": "gloffer",
        "server_description": "Produktový katalog: hledání, detail a porovnání produktů.",
        "server_url": "${endpoint}",
        "authorization": "HESLO",
        "require_approval": "never"
      }
    ],
    "input": "Najdi powerbanku 20000 mAh s rychlým nabíjením."
  }'`,
  initialize: `curl -s ${endpoint} \\
  -H "Authorization: Bearer HESLO" \\
  -H "Content-Type: application/json" \\
  -H "Accept: application/json, text/event-stream" \\
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"curl","version":"1"}}}'

curl -s ${endpoint} \\
  -H "Authorization: Bearer HESLO" \\
  -H "Content-Type: application/json" \\
  -H "MCP-Protocol-Version: 2025-11-25" \\
  -d '{"jsonrpc":"2.0","id":2,"method":"tools/list"}'`,
})

const HttpsNotice: FC<{ endpoint: string }> = ({ endpoint }) =>
  endpoint.startsWith("https://") ? null : (
    <Notice tone="info">
      Stránka teď neběží na HTTPS, takže adresa <code>{endpoint}</code> v ukázce
      nebude fungovat. Otevřete aplikaci na veřejné HTTPS adrese a ukázka se
      doplní sama.
    </Notice>
  )

const ConnectTabs: FC<{ endpoint: string }> = ({ endpoint }) => {
  const s = connectSnippets(endpoint)
  return (
    <Tabs defaultValue="code">
      <TabsList className="flex-wrap justify-start *:h-7 *:flex-none group-data-horizontal/tabs:h-auto">
        <TabsTrigger value="code">Claude Code</TabsTrigger>
        <TabsTrigger value="desktop">Claude Desktop</TabsTrigger>
        <TabsTrigger value="api">Claude API (MCP konektor)</TabsTrigger>
        <TabsTrigger value="antigravity">Google Antigravity</TabsTrigger>
        <TabsTrigger value="chatgpt">ChatGPT (OpenAI)</TabsTrigger>
        <TabsTrigger value="curl">curl</TabsTrigger>
      </TabsList>
      <TabsContent value="code" className="mt-3 space-y-2">
        <p className="text-sm text-muted-foreground">
          Claude Code se připojí přímo přes Streamable HTTP.
        </p>
        <CodeBlock code={s.claudeCode} lang="bash" />
      </TabsContent>
      <TabsContent value="desktop" className="mt-3 space-y-2">
        <p className="text-sm text-muted-foreground">
          Do <code>claude_desktop_config.json</code> (Nastavení → Vývojář →
          Upravit konfiguraci). Most <code>mcp-remote</code> převádí HTTP server
          na stdio, které Desktop spouští jako proces, a posílá hlavičku s
          heslem. Heslo je v <code>env</code>, protože Desktop na Windows špatně
          předává argumenty s mezerou. Po uložení Claude Desktop restartujte.
        </p>
        <CodeBlock
          code={s.claudeDesktop}
          lang="json"
          title="claude_desktop_config.json"
        />
      </TabsContent>
      <TabsContent value="api" className="mt-3 space-y-2">
        <p className="text-sm text-muted-foreground">
          MCP konektor Messages API se k serveru připojuje z infrastruktury
          Anthropicu, takže potřebuje veřejnou HTTPS adresu. Heslo aplikace se
          posílá v <code>authorization_token</code> (jde jako hlavička{" "}
          <code>Authorization: Bearer</code>). Konektor potřebuje beta hlavičku{" "}
          <code>mcp-client-2025-11-20</code> a oba parametry zároveň:{" "}
          <code>mcp_servers</code> (kde server je) a <code>mcp_toolset</code> v{" "}
          <code>tools</code> (že jeho nástroje smí model použít).
        </p>
        <HttpsNotice endpoint={endpoint} />
        <CodeBlock code={s.apiJson} lang="json" title="request.json" />
        <CodeBlock code={s.curl} lang="bash" />
      </TabsContent>
      <TabsContent value="antigravity" className="mt-3 space-y-2">
        <p className="text-sm text-muted-foreground">
          V panelu agenta otevřete nabídku „…“ → MCP Servers → Manage MCP
          Servers → View raw config a přidejte server. Konfigurace je v souboru{" "}
          <code>~/.gemini/config/mcp_config.json</code>, pro jeden projekt v{" "}
          <code>.agents/mcp_config.json</code>. Soubor s heslem neukládejte do
          gitu.
        </p>
        <CodeBlock code={s.antigravity} lang="json" title="mcp_config.json" />
        <p className="text-sm text-muted-foreground">
          Nebo příkazem v Antigravity CLI:
        </p>
        <CodeBlock code={s.antigravityCli} lang="bash" />
      </TabsContent>
      <TabsContent value="chatgpt" className="mt-3 space-y-2">
        <Notice>
          Přímo v aplikaci ChatGPT tento server přidat nejde. Vlastní MCP
          servery tam podporují jen OAuth nebo přístup bez přihlášení, heslo v
          hlavičce ChatGPT poslat neumí. Ochranu heslem kvůli tomu nevypínejte.
        </Notice>
        <p className="text-sm text-muted-foreground">
          Modely OpenAI se připojí přes Responses API. Server volá
          infrastruktura OpenAI, takže potřebuje veřejnou HTTPS adresu. Heslo
          aplikace se posílá v <code>authorization</code> bez slova Bearer a je
          potřeba ho poslat s každým požadavkem.{" "}
          <code>require_approval: "never"</code> vypne potvrzování jednotlivých
          volání; nástroje katalog jen čtou.
        </p>
        <HttpsNotice endpoint={endpoint} />
        <CodeBlock code={s.openAi} lang="bash" />
      </TabsContent>
      <TabsContent value="curl" className="mt-3 space-y-2">
        <p className="text-sm text-muted-foreground">
          Ruční volání JSON-RPC. Server je bezstavový: odpovídá obyčejným JSON
          (bez SSE) a nevyžaduje session. Bez hesla vrací <code>401</code>.
        </p>
        <CodeBlock code={s.initialize} lang="bash" />
      </TabsContent>
    </Tabs>
  )
}

const TryIt: FC<{ tools: McpTool[] }> = ({ tools }) => {
  const [toolName, setToolName] = useState(tools[0]?.name ?? "")
  const [args, setArgs] = useState(() =>
    JSON.stringify(firstExample(tools[0]?.name ?? ""), null, 2)
  )
  const [error, setError] = useState<string | null>(null)
  const call = useMutation({
    mutationFn: (parsed: unknown) =>
      mcpRequest("tools/call", { name: toolName, arguments: parsed }, 1),
  })

  const run = () => {
    try {
      const parsed: unknown = JSON.parse(args || "{}")
      setError(null)
      call.mutate(parsed)
    } catch (e) {
      setError(`Neplatný JSON: ${e instanceof Error ? e.message : ""}`)
    }
  }

  const request = {
    jsonrpc: "2.0",
    id: 1,
    method: "tools/call",
    params: {
      name: toolName,
      arguments: (() => {
        try {
          return JSON.parse(args || "{}")
        } catch {
          return args
        }
      })(),
    },
  }

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center gap-2">
        <Select
          value={toolName}
          onValueChange={(name) => {
            setToolName(name)
            setArgs(JSON.stringify(firstExample(name), null, 2))
            call.reset()
          }}
        >
          <SelectTrigger className="w-60 font-mono">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {tools.map((tool) => (
              <SelectItem
                key={tool.name}
                value={tool.name}
                className="font-mono"
              >
                {tool.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        {(TOOL_EXAMPLES[toolName] ?? []).map((example) => (
          <Button
            key={example.title}
            variant="outline"
            size="xs"
            onClick={() => setArgs(JSON.stringify(example.input, null, 2))}
          >
            {example.title}
          </Button>
        ))}
      </div>
      <Textarea
        value={args}
        onChange={(e) => setArgs(e.target.value)}
        rows={6}
        spellCheck={false}
        className="font-mono text-xs"
      />
      {error && <p className="text-xs text-destructive">{error}</p>}
      <Button onClick={run} disabled={call.isPending || !toolName}>
        {call.isPending ? <Loader2 className="animate-spin" /> : <Play />}{" "}
        Zavolat přes MCP
      </Button>
      <div className="grid gap-3 lg:grid-cols-2">
        <JsonBlock
          value={request}
          title="Požadavek POST /mcp"
          maxHeight="24rem"
        />
        {call.data && (
          <JsonBlock
            value={call.data.body}
            title={`Odpověď HTTP ${call.data.status}`}
            maxHeight="24rem"
          />
        )}
        {call.isError && <Notice tone="error">{call.error.message}</Notice>}
      </div>
    </div>
  )
}

const ForAgentsPage: FC = () => {
  const endpoint = mcpEndpoint()
  const { data: status } = useStatus()
  const tools = useQuery({
    queryKey: ["mcp-tools"],
    queryFn: async () => {
      const response = await mcpRequest("tools/list", undefined, 1)
      const result = resultOf<{ tools: McpTool[] }>(response)
      if (!result)
        throw new Error(`tools/list selhal (HTTP ${response.status}).`)
      return result.tools
    },
  })

  return (
    <div className="mx-auto max-w-5xl space-y-6">
      <PageHeader
        title="Pro AI agenty (MCP)"
        description="Katalog je dostupný i jako MCP server. Agent (Claude Code, Claude Desktop, Google Antigravity, vlastní aplikace přes Claude API nebo OpenAI API) dostane stejné nástroje jako chat a sám si s nimi poradí."
      />

      <Card>
        <CardHeader>
          <CardTitle className="text-base">Endpoint</CardTitle>
          <CardDescription>
            Streamable HTTP, jen POST, odpovědi jako JSON. Heslo v hlavičce
            Authorization: Bearer.
          </CardDescription>
        </CardHeader>
        <CardContent className="space-y-3">
          <div className="flex items-center gap-2 rounded-lg border bg-muted/40 px-3 py-2">
            <code className="flex-1 truncate font-mono text-sm">
              {endpoint}
            </code>
            <CopyButton value={endpoint} label="Kopírovat" />
          </div>
          <div className="flex flex-wrap gap-1.5 text-xs">
            <span className="text-muted-foreground">Verze protokolu:</span>
            {(status?.mcp_protocol_versions ?? []).map((v) => (
              <Badge key={v} variant="outline" className="font-mono">
                {v}
              </Badge>
            ))}
          </div>
          <Notice>
            Bez hesla server vrací <code>401</code>. Heslo dávejte jen lidem a
            agentům, kterým věříte: kdo ho zná, může volat nástroje i chat na
            váš API klíč. Formulář „Vyzkoušet“ níže používá vaše přihlášení v
            prohlížeči, heslo zadávat nemusíte.
          </Notice>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle className="text-base">Připojení</CardTitle>
        </CardHeader>
        <CardContent>
          <ConnectTabs endpoint={endpoint} />
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle className="text-base">Limity a vlastnosti dat</CardTitle>
        </CardHeader>
        <CardContent>
          <ul className="list-disc space-y-1.5 pl-5 text-sm">
            <li>
              Katalog neobsahuje ceny ani dostupnost; pole <code>price</code> je
              vždy <code>null</code>.
            </li>
            <li>
              Katalog je nevyvážený: většinu tvoří bydlení a knihy, elektroniky
              je jen asi 15 tisíc produktů. Co v něm není, agent nenajde.
            </li>
            <li>
              <code>search_products</code> vrací nejvýš 20 produktů a vyžaduje
              kategorii; přijme až 5 filtrů.
            </li>
            <li>
              <code>compare_products</code> porovná 2 až 5 produktů.
            </li>
            <li>
              Každý dotaz do databáze má limit 5 sekund. Při překročení nástroj
              vrátí chybu s radou, jak dotaz zúžit.
            </li>
            <li>
              Chyby vstupu se vracejí jako výsledek s <code>isError: true</code>{" "}
              a srozumitelnou zprávou, aby je agent mohl opravit.
            </li>
            <li>
              Volání MCP se zapisují do logu (Historie → MCP log); denní limit
              chatu se na MCP nevztahuje.
            </li>
          </ul>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle className="text-base">Vyzkoušet</CardTitle>
          <CardDescription>
            Pošle skutečný požadavek tools/call na tento server. Popisy a
            parametry nástrojů jsou na stránce{" "}
            <Link to="/nastroje" className="underline underline-offset-2">
              Nástroje
            </Link>
            .
          </CardDescription>
        </CardHeader>
        <CardContent>
          {tools.isError ? (
            <Notice tone="error">{tools.error.message}</Notice>
          ) : tools.data && tools.data.length > 0 ? (
            <TryIt tools={tools.data} />
          ) : (
            <Skeleton className="h-40" />
          )}
        </CardContent>
      </Card>
    </div>
  )
}
export default ForAgentsPage
