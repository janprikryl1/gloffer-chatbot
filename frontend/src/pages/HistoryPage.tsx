import { lazy, Suspense, useMemo, useState, type FC } from "react"
import { useSearchParams } from "react-router"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import {
  createColumnHelper,
  flexRender,
  getCoreRowModel,
  useReactTable,
} from "@tanstack/react-table"
import { toast } from "sonner"
import {
  ChevronLeft,
  ChevronRight,
  Coins,
  Database,
  MessageCircle,
  Trash2,
  Zap,
} from "lucide-react"
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
  AlertDialogTrigger,
} from "@/components/ui/alert-dialog.tsx"
import { Badge } from "@/components/ui/badge.tsx"
import { Button } from "@/components/ui/button.tsx"
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/ui/card.tsx"
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog.tsx"
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select.tsx"
import { Skeleton } from "@/components/ui/skeleton.tsx"
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table.tsx"
import {
  Tabs,
  TabsContent,
  TabsList,
  TabsTrigger,
} from "@/components/ui/tabs.tsx"
import { JsonBlock } from "@/components/CodeBlock.tsx"
import { ConversationDetail } from "@/components/history/ConversationDetail.tsx"
import { Notice } from "@/components/Notice.tsx"
import { PageHeader } from "@/components/PageHeader.tsx"
import { StatCard, StatCardSkeleton } from "@/components/StatCard.tsx"
import { api } from "@/lib/api.ts"
import {
  formatCost,
  formatDateTime,
  formatMs,
  formatNumber,
  formatPercent,
  formatRelative,
} from "@/lib/format.ts"
import type { ConversationSummary, McpCall } from "@/lib/types.ts"

const UsageChart = lazy(() => import("@/components/history/UsageChart.tsx"))

const PAGE_SIZE = 25
const column = createColumnHelper<ConversationSummary>()

const columns = [
  column.accessor("updated_at", {
    header: "Naposledy",
    cell: (info) => (
      <span
        title={formatDateTime(info.getValue())}
        className="whitespace-nowrap"
      >
        {formatRelative(info.getValue())}
      </span>
    ),
  }),
  column.accessor("first_question", {
    header: "První dotaz",
    cell: (info) => (
      <span className="line-clamp-2 max-w-md">{info.getValue() ?? "–"}</span>
    ),
  }),
  column.accessor("message_count", { header: "Zpráv" }),
  column.accessor(
    (row) =>
      row.input_tokens + row.cache_read_tokens + row.cache_creation_tokens,
    {
      id: "input",
      header: "Vstup",
      cell: (info) => formatNumber(info.getValue()),
    }
  ),
  column.accessor("output_tokens", {
    header: "Výstup",
    cell: (info) => formatNumber(info.getValue()),
  }),
  column.accessor("cost", {
    header: "Cena",
    cell: (info) => formatCost(info.getValue()),
  }),
  column.accessor("errors", {
    header: "Chyby",
    cell: (info) =>
      info.getValue() > 0 ? (
        <Badge variant="destructive">{info.getValue()}</Badge>
      ) : null,
  }),
]

const ConversationsTab: FC = () => {
  const queryClient = useQueryClient()
  const [searchParams, setSearchParams] = useSearchParams()
  const [page, setPage] = useState(0)
  const openId = searchParams.get("id")
  const { data, isLoading, isError, error } = useQuery({
    queryKey: ["conversations", page],
    queryFn: () => api.conversations(PAGE_SIZE, page * PAGE_SIZE),
  })

  const table = useReactTable({
    data: data?.conversations ?? [],
    columns,
    getCoreRowModel: getCoreRowModel(),
  })

  const setOpenId = (id: string | null) => {
    const next = new URLSearchParams(searchParams)
    if (id) next.set("id", id)
    else next.delete("id")
    setSearchParams(next, { replace: true })
  }

  const invalidate = () => {
    void queryClient.invalidateQueries({ queryKey: ["conversations"] })
    void queryClient.invalidateQueries({ queryKey: ["usage"] })
    void queryClient.invalidateQueries({ queryKey: ["status"] })
  }

  const deleteOne = useMutation({
    mutationFn: api.deleteConversation,
    onSuccess: () => {
      toast.success("Konverzace smazána.")
      setOpenId(null)
      invalidate()
    },
    onError: (e) => toast.error(e.message),
  })
  const deleteAll = useMutation({
    mutationFn: api.deleteAllConversations,
    onSuccess: (result) => {
      toast.success(`Smazáno konverzací: ${result.deleted}.`)
      setPage(0)
      invalidate()
    },
    onError: (e) => toast.error(e.message),
  })

  const total = data?.total ?? 0
  const pages = Math.max(1, Math.ceil(total / PAGE_SIZE))

  return (
    <Card>
      <CardHeader className="flex flex-row items-center justify-between">
        <CardTitle className="text-base">
          Konverzace ({formatNumber(total)})
        </CardTitle>
        <AlertDialog>
          <AlertDialogTrigger asChild>
            <Button
              variant="outline"
              size="sm"
              disabled={total === 0 || deleteAll.isPending}
            >
              <Trash2 /> Smazat vše
            </Button>
          </AlertDialogTrigger>
          <AlertDialogContent>
            <AlertDialogHeader>
              <AlertDialogTitle>Smazat celou historii?</AlertDialogTitle>
              <AlertDialogDescription>
                Smaže se {formatNumber(total)} konverzací včetně statistik
                spotřeby. Akci nelze vrátit.
              </AlertDialogDescription>
            </AlertDialogHeader>
            <AlertDialogFooter>
              <AlertDialogCancel>Zrušit</AlertDialogCancel>
              <AlertDialogAction
                variant="destructive"
                onClick={() => deleteAll.mutate()}
              >
                Smazat vše
              </AlertDialogAction>
            </AlertDialogFooter>
          </AlertDialogContent>
        </AlertDialog>
      </CardHeader>
      <CardContent className="space-y-3">
        {isError && <Notice tone="error">{error.message}</Notice>}
        {isLoading && <Skeleton className="h-64" />}
        {data && data.conversations.length === 0 && (
          <p className="py-8 text-center text-sm text-muted-foreground">
            Zatím žádné konverzace. Zkuste chat na úvodní stránce.
          </p>
        )}
        {data && data.conversations.length > 0 && (
          <Table>
            <TableHeader>
              {table.getHeaderGroups().map((group) => (
                <TableRow key={group.id}>
                  {group.headers.map((header) => (
                    <TableHead key={header.id}>
                      {flexRender(
                        header.column.columnDef.header,
                        header.getContext()
                      )}
                    </TableHead>
                  ))}
                </TableRow>
              ))}
            </TableHeader>
            <TableBody>
              {table.getRowModel().rows.map((row) => (
                <TableRow
                  key={row.id}
                  className="cursor-pointer"
                  onClick={() => setOpenId(row.original.id)}
                >
                  {row.getVisibleCells().map((cell) => (
                    <TableCell key={cell.id}>
                      {flexRender(
                        cell.column.columnDef.cell,
                        cell.getContext()
                      )}
                    </TableCell>
                  ))}
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}
        {pages > 1 && (
          <div className="flex items-center justify-end gap-2 text-sm">
            <Button
              variant="outline"
              size="icon-sm"
              disabled={page === 0}
              onClick={() => setPage(page - 1)}
              aria-label="Předchozí"
            >
              <ChevronLeft />
            </Button>
            <span>
              {page + 1} / {pages}
            </span>
            <Button
              variant="outline"
              size="icon-sm"
              disabled={page + 1 >= pages}
              onClick={() => setPage(page + 1)}
              aria-label="Další"
            >
              <ChevronRight />
            </Button>
          </div>
        )}
      </CardContent>

      <Dialog
        open={openId !== null}
        onOpenChange={(open) => !open && setOpenId(null)}
      >
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
          <DialogHeader>
            <DialogTitle>Detail konverzace</DialogTitle>
            <DialogDescription>
              Všechny zprávy, volání nástrojů a spotřeba.
            </DialogDescription>
          </DialogHeader>
          {openId && <ConversationDetail id={openId} />}
          {openId && (
            <div className="flex justify-end">
              <Button
                variant="destructive"
                size="sm"
                disabled={deleteOne.isPending}
                onClick={() => deleteOne.mutate(openId)}
              >
                <Trash2 /> Smazat konverzaci
              </Button>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </Card>
  )
}

const UsageTab: FC = () => {
  const [days, setDays] = useState(30)
  const [metric, setMetric] = useState<"cost" | "questions">("cost")
  const { data, isLoading, isError, error } = useQuery({
    queryKey: ["usage", days],
    queryFn: () => api.usage(days),
  })

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center gap-2">
        <Select value={String(days)} onValueChange={(v) => setDays(Number(v))}>
          <SelectTrigger className="w-40">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="7">Posledních 7 dní</SelectItem>
            <SelectItem value="30">Posledních 30 dní</SelectItem>
            <SelectItem value="90">Posledních 90 dní</SelectItem>
          </SelectContent>
        </Select>
      </div>
      {isError && <Notice tone="error">{error.message}</Notice>}
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {isLoading || !data ? (
          ["a", "b", "c", "d"].map((k) => <StatCardSkeleton key={k} />)
        ) : (
          <>
            <StatCard
              title="Dotazy"
              value={formatNumber(data.totals.questions)}
              footer={`dnes ${formatNumber(data.today?.questions ?? 0)}`}
              icon={MessageCircle}
            />
            <StatCard
              title="Cena"
              value={formatCost(data.totals.cost)}
              footer={`dnes ${formatCost(data.today?.cost ?? 0)}`}
              icon={Coins}
            />
            <StatCard
              title="Průměr na dotaz"
              value={formatCost(
                data.totals.questions > 0
                  ? data.totals.cost / data.totals.questions
                  : 0
              )}
              footer="včetně všech kol nástrojů"
              icon={Zap}
            />
            <StatCard
              title="Podíl vstupu z cache"
              value={formatPercent(data.totals.cache_share)}
              footer={`${formatNumber(data.totals.cache_read_tokens)} tokenů z cache`}
              icon={Database}
            />
          </>
        )}
      </div>
      <Card>
        <CardHeader className="flex flex-row items-center justify-between">
          <CardTitle className="text-base">Po dnech</CardTitle>
          <Tabs
            value={metric}
            onValueChange={(v) => setMetric(v as "cost" | "questions")}
          >
            <TabsList>
              <TabsTrigger value="cost">Cena</TabsTrigger>
              <TabsTrigger value="questions">Dotazy</TabsTrigger>
            </TabsList>
          </Tabs>
        </CardHeader>
        <CardContent>
          <Suspense fallback={<Skeleton className="h-[260px]" />}>
            {data && <UsageChart daily={data.daily} metric={metric} />}
          </Suspense>
        </CardContent>
      </Card>
    </div>
  )
}

const McpLogTab: FC = () => {
  const { data, isLoading, isError, error } = useQuery({
    queryKey: ["mcp-log"],
    queryFn: () => api.mcpLog(200),
    refetchInterval: 15_000,
  })
  const [open, setOpen] = useState<McpCall | null>(null)
  const calls = data?.calls ?? []
  const toolCalls = useMemo(
    () => calls.filter((c) => c.method === "tools/call").length,
    [calls]
  )

  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">
          Volání MCP serveru ({calls.length}, z toho tools/call {toolCalls})
        </CardTitle>
      </CardHeader>
      <CardContent>
        {isError && <Notice tone="error">{error.message}</Notice>}
        {isLoading && <Skeleton className="h-64" />}
        {data && calls.length === 0 && (
          <p className="py-8 text-center text-sm text-muted-foreground">
            Zatím žádná volání. Připojte agenta podle stránky Pro AI agenty nebo
            použijte formulář „Vyzkoušet“ tamtéž.
          </p>
        )}
        {calls.length > 0 && (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Čas</TableHead>
                <TableHead>Metoda</TableHead>
                <TableHead>Nástroj</TableHead>
                <TableHead>Klient</TableHead>
                <TableHead>Verze</TableHead>
                <TableHead>Trvání</TableHead>
                <TableHead>Stav</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {calls.map((call) => (
                <TableRow
                  key={call.id}
                  className="cursor-pointer"
                  onClick={() => setOpen(call)}
                >
                  <TableCell
                    className="whitespace-nowrap"
                    title={formatDateTime(call.created_at)}
                  >
                    {formatRelative(call.created_at)}
                  </TableCell>
                  <TableCell className="font-mono text-xs">
                    {call.method}
                  </TableCell>
                  <TableCell className="font-mono text-xs">
                    {call.tool ?? "–"}
                  </TableCell>
                  <TableCell className="max-w-48 truncate text-xs">
                    {call.client ?? "–"}
                  </TableCell>
                  <TableCell className="font-mono text-xs">
                    {call.protocol_version ?? "–"}
                  </TableCell>
                  <TableCell>{formatMs(call.duration_ms)}</TableCell>
                  <TableCell>
                    {call.error ? (
                      <Badge variant="destructive" title={call.error}>
                        chyba
                      </Badge>
                    ) : (
                      <Badge variant="secondary">OK</Badge>
                    )}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}
      </CardContent>
      <Dialog open={open !== null} onOpenChange={(o) => !o && setOpen(null)}>
        <DialogContent className="sm:max-w-2xl">
          <DialogHeader>
            <DialogTitle className="font-mono">{open?.method}</DialogTitle>
            <DialogDescription>
              {open && formatDateTime(open.created_at)} ·{" "}
              {open?.client ?? "neznámý klient"}
            </DialogDescription>
          </DialogHeader>
          {open?.error && <Notice tone="error">{open.error}</Notice>}
          {open && <JsonBlock value={open.input} title="Vstup" />}
        </DialogContent>
      </Dialog>
    </Card>
  )
}

const HistoryPage: FC = () => {
  const [searchParams, setSearchParams] = useSearchParams()
  const tab = searchParams.get("tab") ?? "conversations"

  return (
    <div className="mx-auto max-w-6xl space-y-6">
      <PageHeader
        title="Historie"
        description="Uložené konverzace z chatu, spotřeba tokenů a log volání MCP serveru. Data leží v SQLite na Docker volume."
      />
      <Tabs
        value={tab}
        onValueChange={(value) => {
          const next = new URLSearchParams()
          if (value !== "conversations") next.set("tab", value)
          setSearchParams(next, { replace: true })
        }}
      >
        <TabsList>
          <TabsTrigger value="conversations">Konverzace</TabsTrigger>
          <TabsTrigger value="usage">Spotřeba</TabsTrigger>
          <TabsTrigger value="mcp">MCP log</TabsTrigger>
        </TabsList>
        <TabsContent value="conversations" className="mt-4">
          <ConversationsTab />
        </TabsContent>
        <TabsContent value="usage" className="mt-4">
          <UsageTab />
        </TabsContent>
        <TabsContent value="mcp" className="mt-4">
          <McpLogTab />
        </TabsContent>
      </Tabs>
    </div>
  )
}
export default HistoryPage
