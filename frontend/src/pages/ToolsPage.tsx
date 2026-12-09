import { useState, type FC } from "react"
import { useMutation, useQuery } from "@tanstack/react-query"
import { Loader2, Play } from "lucide-react"
import { Badge } from "@/components/ui/badge.tsx"
import { Button } from "@/components/ui/button.tsx"
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card.tsx"
import { Skeleton } from "@/components/ui/skeleton.tsx"
import { Textarea } from "@/components/ui/textarea.tsx"
import { JsonBlock } from "@/components/CodeBlock.tsx"
import { Notice } from "@/components/Notice.tsx"
import { PageHeader } from "@/components/PageHeader.tsx"
import { SchemaTable } from "@/components/SchemaTable.tsx"
import { api } from "@/lib/api.ts"
import { formatMs } from "@/lib/format.ts"
import { TOOL_EXAMPLES, firstExample } from "@/lib/toolExamples.ts"
import type { ToolInfo } from "@/lib/types.ts"
import { cn } from "@/lib/utils.ts"

const ToolRunner: FC<{ tool: ToolInfo }> = ({ tool }) => {
  const [input, setInput] = useState(() =>
    JSON.stringify(firstExample(tool.name), null, 2)
  )
  const [parseError, setParseError] = useState<string | null>(null)
  const run = useMutation({
    mutationFn: (value: unknown) => api.runTool(tool.name, value),
  })

  const execute = () => {
    try {
      const parsed: unknown = JSON.parse(input || "{}")
      setParseError(null)
      run.mutate(parsed)
    } catch (error) {
      setParseError(
        `Neplatný JSON: ${error instanceof Error ? error.message : ""}`
      )
    }
  }

  return (
    <div className="space-y-5">
      <div className="space-y-2">
        <h3 className="text-sm font-medium">Parametry</h3>
        <SchemaTable schema={tool.input_schema} />
      </div>

      <div className="space-y-2">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h3 className="text-sm font-medium">Vstup (JSON)</h3>
          <div className="flex flex-wrap gap-1">
            {(TOOL_EXAMPLES[tool.name] ?? []).map((example) => (
              <Button
                key={example.title}
                variant="outline"
                size="xs"
                onClick={() => setInput(JSON.stringify(example.input, null, 2))}
              >
                {example.title}
              </Button>
            ))}
          </div>
        </div>
        <Textarea
          value={input}
          onChange={(event) => setInput(event.target.value)}
          onKeyDown={(event) => {
            if (event.key === "Enter" && (event.ctrlKey || event.metaKey))
              execute()
          }}
          rows={8}
          spellCheck={false}
          className="font-mono text-xs"
        />
        {parseError && <p className="text-xs text-destructive">{parseError}</p>}
        <Button onClick={execute} disabled={run.isPending}>
          {run.isPending ? <Loader2 className="animate-spin" /> : <Play />}{" "}
          Spustit
          <span className="text-xs opacity-70">Ctrl+Enter</span>
        </Button>
      </div>

      {run.isError && <Notice tone="error">{run.error.message}</Notice>}
      {run.data && (
        <div className="space-y-2">
          <div className="flex items-center gap-2 text-sm">
            <h3 className="text-sm font-medium">Výsledek</h3>
            <Badge variant={run.data.is_error ? "destructive" : "secondary"}>
              {run.data.is_error ? "chyba pro model" : "OK"}
            </Badge>
            <span className="text-xs text-muted-foreground">
              {formatMs(run.data.duration_ms)}
            </span>
          </div>
          {run.data.is_error && (
            <p className="text-xs text-muted-foreground">
              Chyba vstupu nebo katalogu se modelu vrací jako výsledek s
              is_error, aby ji mohl opravit dalším voláním.
            </p>
          )}
          <JsonBlock value={run.data.result} maxHeight="36rem" />
        </div>
      )}
    </div>
  )
}

const ToolsPage: FC = () => {
  const { data, isLoading, isError, error } = useQuery({
    queryKey: ["tools"],
    queryFn: api.tools,
  })
  const [selected, setSelected] = useState<string | null>(null)
  const tools = data?.tools ?? []
  const tool = tools.find((t) => t.name === selected) ?? tools[0]

  return (
    <div className="mx-auto max-w-6xl space-y-6">
      <PageHeader
        title="Nástroje"
        description="Nástroje, které chat i MCP server nabízejí modelu. Tady je můžete spustit ručně se stejnou validací vstupu, jakou dostane model."
      />
      {isError && <Notice tone="error">{error.message}</Notice>}
      {isLoading && <Skeleton className="h-96" />}
      {tool && (
        <div className="grid gap-6 lg:grid-cols-[16rem_minmax(0,1fr)]">
          <nav className="flex gap-1 overflow-x-auto lg:flex-col">
            {tools.map((t) => (
              <button
                key={t.name}
                type="button"
                onClick={() => setSelected(t.name)}
                className={cn(
                  "rounded-lg px-3 py-2 text-left font-mono text-sm whitespace-nowrap transition-colors",
                  t.name === tool.name
                    ? "bg-primary text-primary-foreground"
                    : "text-muted-foreground hover:bg-accent hover:text-foreground"
                )}
              >
                {t.name}
              </button>
            ))}
          </nav>
          <Card>
            <CardHeader>
              <CardTitle className="font-mono text-base">{tool.name}</CardTitle>
              <CardDescription className="whitespace-pre-line">
                {tool.description}
              </CardDescription>
            </CardHeader>
            <CardContent>
              <ToolRunner key={tool.name} tool={tool} />
            </CardContent>
          </Card>
        </div>
      )}
    </div>
  )
}
export default ToolsPage
