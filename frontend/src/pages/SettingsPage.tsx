import { useEffect, useState, type FC } from "react"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { Controller, useForm } from "react-hook-form"
import { zodResolver } from "@hookform/resolvers/zod"
import { z } from "zod"
import { toast } from "sonner"
import { CheckCircle2, Loader2, XCircle } from "lucide-react"
import { Button } from "@/components/ui/button.tsx"
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card.tsx"
import { Input } from "@/components/ui/input.tsx"
import { Label } from "@/components/ui/label.tsx"
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select.tsx"
import { Switch } from "@/components/ui/switch.tsx"
import { Skeleton } from "@/components/ui/skeleton.tsx"
import { Notice } from "@/components/Notice.tsx"
import { PageHeader } from "@/components/PageHeader.tsx"
import { ApiError, api } from "@/lib/api.ts"
import {
  formatCost,
  formatDateTime,
  formatMs,
  formatNumber,
} from "@/lib/format.ts"
import type { ModelTest, Settings, SettingsResponse } from "@/lib/types.ts"
import { useStatus } from "@/utils/hooks/useStatus.ts"

const EFFORT_LABELS: Record<string, string> = {
  low: "low – rychlé a levné",
  medium: "medium",
  high: "high",
  xhigh: "xhigh",
  max: "max – nejdůkladnější",
}

const makeSchema = (meta: SettingsResponse) => {
  const int = (key: keyof SettingsResponse["ranges"]) =>
    z.coerce
      .number<number>()
      .int("Zadejte celé číslo.")
      .min(meta.ranges[key].min, `Nejméně ${meta.ranges[key].min}.`)
      .max(meta.ranges[key].max, `Nejvýše ${meta.ranges[key].max}.`)
  return z.object({
    model: z.string().trim().min(1, "Vyberte model."),
    effort: z.enum(meta.efforts as [string, ...string[]]),
    max_tokens: int("max_tokens"),
    max_tool_rounds: int("max_tool_rounds"),
    history_messages: int("history_messages"),
    fallback_enabled: z.boolean(),
    daily_message_limit: int("daily_message_limit"),
  })
}

const Field: FC<{
  id: string
  label: string
  hint?: string
  error?: string
  children: React.ReactNode
}> = ({ id, label, hint, error, children }) => (
  <div className="space-y-1.5">
    <Label htmlFor={id} className="text-sm">
      {label}
    </Label>
    {children}
    {error ? (
      <p className="text-xs text-destructive">{error}</p>
    ) : (
      hint && <p className="text-xs text-muted-foreground">{hint}</p>
    )}
  </div>
)

const TestResult: FC<{ test: ModelTest }> = ({ test }) =>
  test.ok ? (
    <div className="flex items-start gap-2 rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-3 py-2 text-sm">
      <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" />
      <div>
        Model <span className="font-mono">{test.model}</span> odpověděl za{" "}
        {formatMs(test.ms)}: „{test.answer}“ · cena {formatCost(test.cost)}
      </div>
    </div>
  ) : (
    <div className="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive dark:text-red-400">
      <XCircle className="mt-0.5 size-4 shrink-0" />
      <div className="wrap-anywhere">
        Test modelu <span className="font-mono">{test.model}</span> selhal:{" "}
        {test.error}
      </div>
    </div>
  )

const SettingsForm: FC<{ meta: SettingsResponse }> = ({ meta }) => {
  const queryClient = useQueryClient()
  const models = useQuery({
    queryKey: ["models"],
    queryFn: api.models,
    staleTime: 10 * 60_000,
  })
  const [test, setTest] = useState<ModelTest | null>(null)
  const schema = makeSchema(meta)
  type FormValues = z.infer<typeof schema>

  const form = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: meta.settings,
  })
  const { register, control, handleSubmit, formState, reset, watch, setError } =
    form

  useEffect(() => reset(meta.settings), [meta.settings, reset])

  const applyServerErrors = (error: unknown) => {
    if (error instanceof ApiError && error.status === 422) {
      const fields =
        (error.body as { fields?: Record<string, string> } | null)?.fields ?? {}
      for (const [field, message] of Object.entries(fields)) {
        setError(field as keyof FormValues, { message })
      }
    }
    toast.error(error instanceof Error ? error.message : "Uložení selhalo.")
  }

  const save = useMutation({
    mutationFn: (values: Settings) => api.saveSettings(values),
    onSuccess: (data) => {
      toast.success("Nastavení uloženo.")
      queryClient.setQueryData<SettingsResponse>(["settings"], (old) =>
        old ? { ...old, settings: data.settings } : old
      )
      void queryClient.invalidateQueries({ queryKey: ["status"] })
      void queryClient.invalidateQueries({ queryKey: ["prompt"] })
    },
    onError: applyServerErrors,
  })

  const runTest = useMutation({
    mutationFn: ({ values, persist }: { values: Settings; persist: boolean }) =>
      api.testSettings(values, persist),
    onSuccess: (data) => {
      setTest(data.test)
      if (data.saved) {
        toast.success("Test prošel a nastavení je uložené.")
        queryClient.setQueryData<SettingsResponse>(["settings"], (old) =>
          old ? { ...old, settings: data.settings } : old
        )
        void queryClient.invalidateQueries({ queryKey: ["status"] })
      } else if (!data.test.ok) {
        toast.error("Test modelu selhal, nastavení se neuložilo.")
      }
    },
    onError: applyServerErrors,
  })

  const model = watch("model")
  const fallbackSupported = meta.fallback_models.includes(model)
  const busy = save.isPending || runTest.isPending
  const modelOptions = models.data?.models ?? []
  const modelKnown = modelOptions.some((m) => m.id === model)

  return (
    <form
      onSubmit={handleSubmit((values) => save.mutate(values))}
      className="space-y-5"
    >
      <div className="grid gap-5 md:grid-cols-2">
        <Field
          id="model"
          label="Model"
          error={formState.errors.model?.message}
          hint={
            models.data?.error ??
            "Seznam modelů pochází z Models API. Neznámé id zkontroluje tlačítko Otestovat."
          }
        >
          {modelOptions.length > 0 ? (
            <Controller
              control={control}
              name="model"
              render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange}>
                  <SelectTrigger id="model" className="w-full">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {!modelKnown && (
                      <SelectItem value={field.value}>{field.value}</SelectItem>
                    )}
                    {modelOptions.map((m) => (
                      <SelectItem key={m.id} value={m.id}>
                        {m.display_name}{" "}
                        <span className="font-mono text-xs text-muted-foreground">
                          {m.id}
                        </span>
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )}
            />
          ) : (
            <Input id="model" {...register("model")} className="font-mono" />
          )}
        </Field>

        <Field
          id="effort"
          label="Úsilí (effort)"
          hint="Vyšší úsilí = důkladnější, ale pomalejší a dražší odpovědi."
        >
          <Controller
            control={control}
            name="effort"
            render={({ field }) => (
              <Select value={field.value} onValueChange={field.onChange}>
                <SelectTrigger id="effort" className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {meta.efforts.map((effort) => (
                    <SelectItem key={effort} value={effort}>
                      {EFFORT_LABELS[effort] ?? effort}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            )}
          />
        </Field>

        <Field
          id="max_tokens"
          label="Max. výstupních tokenů na požadavek"
          error={formState.errors.max_tokens?.message}
          hint={`${meta.ranges.max_tokens.min}–${meta.ranges.max_tokens.max}, výchozí ${meta.defaults.max_tokens}`}
        >
          <Input id="max_tokens" type="number" {...register("max_tokens")} />
        </Field>

        <Field
          id="max_tool_rounds"
          label="Max. kol volání nástrojů"
          error={formState.errors.max_tool_rounds?.message}
          hint="Po posledním kole musí model odpovědět bez nástrojů."
        >
          <Input
            id="max_tool_rounds"
            type="number"
            {...register("max_tool_rounds")}
          />
        </Field>

        <Field
          id="history_messages"
          label="Zpráv historie posílaných modelu"
          error={formState.errors.history_messages?.message}
          hint="Starší zprávy konverzace model neuvidí. Víc historie = vyšší cena."
        >
          <Input
            id="history_messages"
            type="number"
            {...register("history_messages")}
          />
        </Field>

        <Field
          id="daily_message_limit"
          label="Denní limit zpráv (celá aplikace)"
          error={formState.errors.daily_message_limit?.message}
          hint="Ochrana proti nečekaným nákladům. Počítá se den v časovém pásmu Europe/Prague."
        >
          <Input
            id="daily_message_limit"
            type="number"
            {...register("daily_message_limit")}
          />
        </Field>
      </div>

      <div className="flex items-start gap-3 rounded-lg border p-3">
        <Controller
          control={control}
          name="fallback_enabled"
          render={({ field }) => (
            <Switch
              id="fallback_enabled"
              checked={field.value}
              onCheckedChange={field.onChange}
            />
          )}
        />
        <div className="space-y-0.5">
          <Label htmlFor="fallback_enabled" className="text-sm">
            Záložní model při přetížení (server-side fallback)
          </Label>
          <p className="text-xs text-muted-foreground">
            Když je model přetížený, Anthropic API odpověď převezme jiný model.
            Funguje jen pro {meta.fallback_models.join(", ")}.
            {!fallbackSupported &&
              " Vybraný model ho nepodporuje, nastavení se neuplatní."}
          </p>
        </div>
      </div>

      {test && <TestResult test={test} />}

      <div className="flex flex-wrap gap-2">
        <Button type="submit" disabled={busy}>
          {save.isPending && <Loader2 className="animate-spin" />} Uložit
        </Button>
        <Button
          type="button"
          variant="outline"
          disabled={busy}
          onClick={handleSubmit((values) =>
            runTest.mutate({ values, persist: false })
          )}
        >
          {runTest.isPending && <Loader2 className="animate-spin" />} Otestovat
        </Button>
        <Button
          type="button"
          variant="outline"
          disabled={busy}
          onClick={handleSubmit((values) =>
            runTest.mutate({ values, persist: true })
          )}
        >
          Otestovat a uložit
        </Button>
        <Button
          type="button"
          variant="ghost"
          disabled={busy}
          onClick={() => reset(meta.defaults)}
        >
          Výchozí hodnoty
        </Button>
      </div>
    </form>
  )
}

const StatusCard: FC = () => {
  const { data, isError, isLoading } = useStatus()
  if (isLoading) return <Skeleton className="h-48" />
  if (isError || !data)
    return <Notice tone="error">Backend neodpovídá na /api/status.</Notice>
  const row = (label: string, value: React.ReactNode) => (
    <div className="flex justify-between gap-4 border-b py-1.5 text-sm last:border-0">
      <span className="text-muted-foreground">{label}</span>
      <span className="text-right">{value}</span>
    </div>
  )
  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">Stav aplikace</CardTitle>
      </CardHeader>
      <CardContent>
        {row(
          "Databáze katalogu",
          data.db.ok ? (
            <span className="text-emerald-600">
              dostupná ({formatMs(data.db.ms)})
            </span>
          ) : (
            <span className="text-destructive">nedostupná</span>
          )
        )}
        {row(
          "Server",
          <span className="font-mono">
            {data.db.host}:{data.db.port}/{data.db.name}
          </span>
        )}
        {row(
          "Klíč Anthropic API",
          data.api_key_configured ? (
            "nastaven"
          ) : (
            <span className="text-destructive">chybí</span>
          )
        )}
        {row("PHP", data.php_version)}
        {row("Konverzace", formatNumber(data.conversations))}
        {row(
          "Zpráv dnes",
          `${formatNumber(data.messages_today)} / ${formatNumber(data.daily_message_limit)}`
        )}
        {row(
          "MCP verze",
          <span className="font-mono text-xs">
            {data.mcp_protocol_versions.join(", ")}
          </span>
        )}
        {!data.db.ok && data.db.error && (
          <Notice tone="error" className="mt-3">
            {data.db.error}
          </Notice>
        )}
        {data.last_error && (
          <div className="mt-3 rounded-lg bg-muted/50 p-2 text-xs">
            <div className="text-muted-foreground">
              Poslední chyba ({data.last_error.source},{" "}
              {formatDateTime(data.last_error.created_at)})
            </div>
            <div className="font-mono wrap-anywhere">
              {data.last_error.message}
            </div>
          </div>
        )}
      </CardContent>
    </Card>
  )
}

const PricesCard: FC = () => {
  const { data } = useQuery({
    queryKey: ["models"],
    queryFn: api.models,
    staleTime: 10 * 60_000,
  })
  if (!data) return null
  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">Ceník modelů</CardTitle>
        <CardDescription>
          USD za milion tokenů. Slouží k odhadu ceny v historii.
        </CardDescription>
      </CardHeader>
      <CardContent className="overflow-x-auto">
        <table className="w-full text-left text-xs">
          <thead>
            <tr className="border-b text-muted-foreground">
              <th className="py-1.5 pr-2 font-medium">Model</th>
              <th className="py-1.5 pr-2 text-right font-medium">Vstup</th>
              <th className="py-1.5 pr-2 text-right font-medium">Výstup</th>
              <th className="py-1.5 text-right font-medium">Cache čtení</th>
            </tr>
          </thead>
          <tbody>
            {Object.entries(data.prices).map(([id, price]) => (
              <tr
                key={id}
                className={
                  id === data.current ? "border-b font-medium" : "border-b"
                }
              >
                <td className="py-1.5 pr-2 font-mono">{id}</td>
                <td className="py-1.5 pr-2 text-right">${price.input}</td>
                <td className="py-1.5 pr-2 text-right">${price.output}</td>
                <td className="py-1.5 text-right">${price.cache_read}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </CardContent>
    </Card>
  )
}

const SettingsPage: FC = () => {
  const { data, isLoading, isError, error } = useQuery({
    queryKey: ["settings"],
    queryFn: api.settings,
  })

  return (
    <div className="mx-auto max-w-6xl space-y-6">
      <PageHeader
        title="Nastavení"
        description="Model a limity chatu. Nastavení se ukládá do SQLite a platí pro chat i test. MCP server model nepoužívá."
      />
      <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <Card>
          <CardHeader>
            <CardTitle className="text-base">Model a limity</CardTitle>
          </CardHeader>
          <CardContent>
            {isLoading && <Skeleton className="h-80" />}
            {isError && <Notice tone="error">{error.message}</Notice>}
            {data && <SettingsForm meta={data} />}
          </CardContent>
        </Card>
        <div className="space-y-6">
          <StatusCard />
          <PricesCard />
        </div>
      </div>
    </div>
  )
}
export default SettingsPage
