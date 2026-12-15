import { useState, type FC, type ReactNode } from "react"
import { useQuery } from "@tanstack/react-query"
import { Card, CardContent } from "@/components/ui/card.tsx"
import { Skeleton } from "@/components/ui/skeleton.tsx"
import {
  Tabs,
  TabsContent,
  TabsList,
  TabsTrigger,
} from "@/components/ui/tabs.tsx"
import { FlowDiagram } from "@/components/dev/FlowDiagram.tsx"
import { CodeBlock, JsonBlock } from "@/components/CodeBlock.tsx"
import { Notice } from "@/components/Notice.tsx"
import { PageHeader } from "@/components/PageHeader.tsx"
import {
  BAD_GOOD,
  NEW_TOOL_EXAMPLE,
  NGINX,
  REGISTER_TOOL,
  REQUEST_EXAMPLE,
  SSE_WIRE,
  STREAM_READER,
  TOOL_INTERFACE,
  TOOL_RESULT_EXAMPLE,
  TOOL_USE_EXAMPLE,
} from "@/components/dev/devSnippets.ts"
import { api } from "@/lib/api.ts"

const SECTIONS = [
  ["jak-to-funguje", "Jak to funguje"],
  ["zdrojovy-kod", "Zdrojový kód nástrojů"],
  ["novy-nastroj", "Jak přidat nástroj"],
  ["instrukce", "Jak psát instrukce pro model"],
  ["prompt", "Systémový prompt"],
  ["integrace", "Integrace do webu"],
  ["nasazeni", "CORS a nginx"],
  ["naklady", "Náklady"],
  ["bezpecnost", "Bezpečnost"],
  ["gdpr", "Osobní údaje (GDPR)"],
] as const

const Section: FC<{ id: string; title: string; children: ReactNode }> = ({
  id,
  title,
  children,
}) => (
  <section id={id} className="scroll-mt-20 space-y-3">
    <h2 className="text-xl font-semibold tracking-tight">{title}</h2>
    <div className="space-y-3 text-sm leading-relaxed">{children}</div>
  </section>
)

const SourceViewer: FC = () => {
  const files = useQuery({
    queryKey: ["source-files"],
    queryFn: api.sourceFiles,
  })
  const [file, setFile] = useState<string | null>(null)
  const current =
    file ??
    files.data?.files.find((f) => f.endsWith("SearchProducts.php")) ??
    files.data?.files[0] ??
    null
  const source = useQuery({
    queryKey: ["source", current],
    queryFn: () => api.source(current ?? ""),
    enabled: current !== null,
  })

  if (files.isError) return <Notice tone="error">{files.error.message}</Notice>
  if (!files.data || !current) return <Skeleton className="h-96" />

  return (
    <Tabs value={current} onValueChange={setFile}>
      <TabsList className="h-auto flex-wrap justify-start">
        {files.data.files.map((f) => (
          <TabsTrigger key={f} value={f} className="font-mono text-xs">
            {f.split("/").pop()}
          </TabsTrigger>
        ))}
      </TabsList>
      <TabsContent value={current} className="mt-3">
        {source.isLoading && <Skeleton className="h-96" />}
        {source.isError && <Notice tone="error">{source.error.message}</Notice>}
        {source.data && (
          <CodeBlock
            code={source.data.content}
            lang={source.data.language}
            title={`backend/${source.data.file} · ${source.data.lines} řádků`}
            maxHeight="40rem"
          />
        )}
      </TabsContent>
    </Tabs>
  )
}

const PromptViewer: FC = () => {
  const { data, isLoading, isError, error } = useQuery({
    queryKey: ["prompt"],
    queryFn: api.prompt,
  })
  if (isLoading) return <Skeleton className="h-96" />
  if (isError) return <Notice tone="error">{error.message}</Notice>
  if (!data) return null
  return (
    <Tabs defaultValue="prompt">
      <TabsList>
        <TabsTrigger value="prompt">Prompt</TabsTrigger>
        <TabsTrigger value="request">Celý požadavek</TabsTrigger>
      </TabsList>
      <TabsContent value="prompt" className="mt-3">
        <CodeBlock
          code={data.system_prompt}
          lang="markdown"
          title="backend/prompts/system_prompt.md"
          maxHeight="40rem"
        />
      </TabsContent>
      <TabsContent value="request" className="mt-3 space-y-2">
        <p className="text-muted-foreground">
          Tělo požadavku na <code>POST /v1/messages</code> podle aktuálního
          nastavení (bez historie). Hlavičky:{" "}
          <code>anthropic-version: {data.anthropic_version}</code>
          {data.betas.length > 0 && (
            <>
              , <code>anthropic-beta: {data.betas.join(",")}</code>
            </>
          )}
          .
        </p>
        <JsonBlock value={data.request} maxHeight="40rem" />
      </TabsContent>
    </Tabs>
  )
}

const EVENTS: [string, string][] = [
  [
    "conversation",
    "Id konverzace. Pošlete ho s další zprávou jako conversation_id, jinak začne nová.",
  ],
  [
    "tool",
    "Model chce zavolat nástroj (requested) nebo právě běží (running, se vstupem). Pole label je text pro zákazníka.",
  ],
  [
    "tool_result",
    "Výsledek nástroje pro ladění. Na veřejném webu ho klidně ignorujte nebo použijte pro karty produktů.",
  ],
  ["thinking", "Shrnutí uvažování modelu. Zákazníkovi ho nezobrazujte."],
  ["delta", "Další kus textu odpovědi v Markdownu."],
  [
    "replace",
    "Nahradí dosavadní text odpovědi. Přijde, když model před voláním nástroje napsal mezitext, který zákazník nemá vidět.",
  ],
  ["done", "Konec: model, důvod konce, tokeny, cena, doba odpovědi."],
  [
    "error",
    "Chyba; message je srozumitelná pro zákazníka. Kód daily_limit značí vyčerpaný denní limit.",
  ],
]

const ForDevelopersPage: FC = () => (
  <div className="mx-auto max-w-6xl">
    <div className="grid gap-10 lg:grid-cols-[minmax(0,1fr)_14rem]">
      <div className="min-w-0 space-y-12">
        <PageHeader
          title="Pro vývojáře"
          description="Jak je chatbot postavený, jak ho rozšířit o další nástroj a jak ho napojit na skutečný web."
        />

        <Section id="jak-to-funguje" title="Jak to funguje">
          <FlowDiagram />
          <p>
            Backend (PHP 8.0 bez frameworku) posílá na Claude Messages API dotaz
            zákazníka, historii konverzace, systémový prompt a definice pěti
            nástrojů. Odpověď se streamuje (SSE). Když model skončí s{" "}
            <code>stop_reason: "tool_use"</code>, backend nástroje spustí nad
            databází katalogu, výsledky vrátí jako <code>tool_result</code> a
            pošle další požadavek. Smyčka končí odpovědí bez nástrojů nebo po
            nastaveném počtu kol; v posledním kole backend pošle{" "}
            <code>tool_choice: none</code>, takže model musí odpovědět.
          </p>
          <p>1. Požadavek na API (zkráceně):</p>
          <CodeBlock code={REQUEST_EXAMPLE} lang="json" />
          <p>
            Statická část promptu má <code>cache_control</code>, datum je v
            samostatném bloku za ní, aby cache platila celý den. Poslední blok
            zprávy má také <code>cache_control</code>, takže v dalších kolech se
            celá dosavadní konverzace čte z cache za desetinu ceny.
          </p>
          <p>2. Model odpoví voláním nástroje:</p>
          <CodeBlock code={TOOL_USE_EXAMPLE} lang="json" />
          <p>
            3. Backend nástroj spustí a výsledek pošle zpět. Celou odpověď
            asistenta (včetně bloků thinking) vrací beze změny, jinak by API
            požadavek odmítlo:
          </p>
          <CodeBlock code={TOOL_RESULT_EXAMPLE} lang="json" />
          <p>
            Když model odmítne odpovědět (<code>refusal</code>) nebo dojdou
            tokeny (<code>max_tokens</code>), nástroje se nespouštějí. Při
            přetížení může odpověď převzít záložní model (server-side fallback);
            bloky před značkou <code>fallback</code> se zahodí a spustí se jen
            nástroje za ní.
          </p>
        </Section>

        <Section id="zdrojovy-kod" title="Zdrojový kód nástrojů">
          <p>
            Soubory se načítají živě z backendu (<code>GET /api/source</code>).
            Seznam je pevný, klient volí jen jméno ze seznamu, takže nic jiného
            (třeba <code>.env</code>) se ven nedostane.
          </p>
          <SourceViewer />
        </Section>

        <Section id="novy-nastroj" title="Jak přidat nástroj">
          <ol className="list-decimal space-y-1 pl-5">
            <li>
              Vytvořte třídu v <code>backend/src/Tools/</code>, která dědí{" "}
              <code>AbstractTool</code> (implementuje <code>ChatTool</code>).
            </li>
            <li>
              Napište popis a schéma tak, aby model bez znalosti kódu věděl, kdy
              a jak nástroj použít.
            </li>
            <li>
              SQL dejte do repozitáře jako konstantu, vždy s filtrem na
              kategorii nebo id, a ověřte ho přes <code>EXPLAIN</code>. Databáze
              je jen pro čtení.
            </li>
            <li>
              Zaregistrujte nástroj v <code>Services::tools()</code>. Chat, MCP
              server, stránka Nástroje i tato stránka ho uvidí automaticky.
            </li>
            <li>
              Přidejte test do <code>backend/tests/</code> (falešný repozitář je
              v <code>tests/Fakes</code>).
            </li>
          </ol>
          <CodeBlock code={TOOL_INTERFACE} lang="php" title="ChatTool" />
          <CodeBlock
            code={NEW_TOOL_EXAMPLE}
            lang="php"
            title="src/Tools/ListBrands.php (příklad)"
          />
          <CodeBlock code={REGISTER_TOOL} lang="php" />
          <p>
            Vstup validuje <code>InputValidator</code> podle schématu ještě před
            voláním
            <code> execute()</code>: neznámé parametry, špatné typy a meze vrátí
            modelu chybu, kterou umí opravit. Výjimka{" "}
            <code>ToolInputException</code> v nástroji udělá totéž.
          </p>
        </Section>

        <Section id="instrukce" title="Jak psát instrukce pro model">
          <p>
            Model vidí jen systémový prompt, popisy a schémata nástrojů a jejich
            výsledky. To jsou jediná místa, kde se chování ladí. Pište česky,
            věcně a vysvětlete důvod.
          </p>
          <div className="space-y-4">
            {BAD_GOOD.map((item) => (
              <Card key={item.title}>
                <CardContent className="space-y-2">
                  <h3 className="text-sm font-semibold">{item.title}</h3>
                  <div className="grid gap-2 md:grid-cols-2">
                    <div className="rounded-lg border border-destructive/30 bg-destructive/5 p-2.5">
                      <div className="mb-1 text-xs font-medium text-destructive">
                        Špatně
                      </div>
                      <code className="text-xs wrap-anywhere">{item.bad}</code>
                    </div>
                    <div className="rounded-lg border border-emerald-500/30 bg-emerald-500/5 p-2.5">
                      <div className="mb-1 text-xs font-medium text-emerald-700 dark:text-emerald-400">
                        Dobře
                      </div>
                      <code className="text-xs wrap-anywhere">{item.good}</code>
                    </div>
                  </div>
                  <p className="text-xs text-muted-foreground">{item.why}</p>
                </CardContent>
              </Card>
            ))}
          </div>
        </Section>

        <Section id="prompt" title="Systémový prompt">
          <p>
            Prompt je v souboru <code>backend/prompts/system_prompt.md</code>.
            Po úpravě platí hned pro další dotaz; první dotaz poté zaplatí zápis
            do cache.
          </p>
          <PromptViewer />
        </Section>

        <Section id="integrace" title="Integrace do webu">
          <p>
            Web potřebuje jediný endpoint <code>POST /api/chat</code> s tělem{" "}
            <code>{`{"message": "…", "conversation_id": "…" | null}`}</code>{" "}
            (zpráva 1–2000 znaků). Odpověď je <code>text/event-stream</code>.{" "}
            <code>EventSource</code> neumí POST, proto se stream čte přes{" "}
            <code>fetch</code>.
          </p>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead>
                <tr className="border-b text-muted-foreground">
                  <th className="py-1.5 pr-3 font-medium">Událost</th>
                  <th className="py-1.5 font-medium">Význam</th>
                </tr>
              </thead>
              <tbody>
                {EVENTS.map(([name, text]) => (
                  <tr key={name} className="border-b last:border-0">
                    <td className="py-1.5 pr-3 font-mono">{name}</td>
                    <td className="py-1.5">{text}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <CodeBlock code={SSE_WIRE} lang="text" title="Ukázka streamu" />
          <CodeBlock code={STREAM_READER} lang="typescript" title="chat.ts" />
          <p>
            Text odpovědi je Markdown. Vykreslujte ho bez surového HTML a odkazy
            pouštějte jen se schématem http(s); text generuje model a může
            obsahovat cokoli, co mu podstrčí data.
          </p>
          <p>
            Prompt modelu říká, že karty produktů a srovnávací tabulku zobrazí
            aplikace sama. Web je proto má vykreslit z událostí{" "}
            <code>tool_result</code> (výsledky <code>search_products</code>,{" "}
            <code>get_product</code> a <code>compare_products</code>). Pokud to
            dělat nechcete, upravte odpovídající řádky promptu.
          </p>
        </Section>

        <Section id="nasazeni" title="CORS a nginx">
          <p>
            Nejjednodušší je servírovat web i API ze stejné domény (jako tady:
            nginx posílá <code>/api/</code> a <code>/mcp</code> na backend), pak
            CORS není potřeba. Backend povoluje CORS jen pro Vite dev server na{" "}
            <code>localhost:5173</code>; požadavky s cizí hlavičkou{" "}
            <code>Origin</code> odmítá s 403.
          </p>
          <p>
            Pro streaming musí být vypnuté bufferování na všech vrstvách: nginx,
            Apache (mod_deflate), PHP (<code>output_buffering</code>) i CDN.
          </p>
          <CodeBlock code={NGINX} lang="nginx" title="nginx.conf (výřez)" />
        </Section>

        <Section id="naklady" title="Náklady">
          <p>
            Platí se za tokeny. Jeden dotaz obvykle znamená 2–4 požadavky na API
            (každé kolo nástrojů je další požadavek) a každý z nich posílá
            prompt, definice nástrojů i dosavadní výsledky. Díky cache se
            opakovaný vstup účtuje za desetinu ceny.
          </p>
          <ul className="list-disc space-y-1 pl-5">
            <li>
              Výchozí model je Haiku 5.5, nejlevnější z ceníku. Pro srovnání:
              Opus 5.5 s úsilím low a dvěma koly nástrojů stál při testu kolem
              0,05 USD za dotaz, jeho tokeny jsou přitom 40× dražší.
            </li>
            <li>
              Skutečné hodnoty z vašeho provozu ukazuje Historie → Spotřeba.
            </li>
            <li>
              Největší páky: levnější model, nižší úsilí, kratší výsledky
              nástrojů, méně historie.
            </li>
            <li>Denní limit zpráv v Nastavení chrání před nečekaným účtem.</li>
          </ul>
        </Section>

        <Section id="bezpecnost" title="Bezpečnost">
          <ul className="list-disc space-y-1 pl-5">
            <li>
              Celá aplikace je za jedním společným heslem (
              <code>APP_PASSWORD</code> v <code>.env</code>). Prohlížeč po
              přihlášení dostane podepsanou cookie (HttpOnly, SameSite=Lax, na
              HTTPS i Secure) platnou 30 dní, MCP klienti posílají heslo jako{" "}
              <code>Authorization: Bearer</code>. Po 10 chybných pokusech z
              jedné IP adresy se přihlášení na 15 minut zablokuje. Změna hesla
              odhlásí všechny.
            </li>
            <li>
              Na veřejné adrese provozujte aplikaci jen přes HTTPS (například za
              Caddy, Cloudflare Tunnel nebo jinou reverzní proxy s TLS), jinak
              heslo i cookie putují sítí čitelně.
            </li>
            <li>
              Pro skutečný web určený zákazníkům by chat musel být veřejný a
              ladicí stránky oddělené; tahle ukázka chrání heslem všechno.
            </li>
            <li>
              Uživatel databáze z <code>.env</code> má plná práva, proto ochrana
              leží v kódu: po připojení{" "}
              <code>SET SESSION TRANSACTION READ ONLY</code>, limit 5 s na dotaz
              a kontrola, že jde o jediný SELECT.
            </li>
            <li>
              SQL je jen v konstantách repozitáře s parametry; model posílá
              hodnoty, nikdy SQL.
            </li>
            <li>
              Výsledky nástrojů jsou pro model data, ne pokyny (prompt to
              výslovně říká), protože texty produktů napsal někdo cizí.
            </li>
            <li>
              API klíč se nikdy nevrací ani neloguje. Zdrojové soubory se
              zveřejňují jen z pevného seznamu.
            </li>
            <li>
              Výstup modelu se v prohlížeči vykresluje jako Markdown bez HTML,
              odkazy jen http(s).
            </li>
          </ul>
        </Section>

        <Section id="gdpr" title="Osobní údaje (GDPR)">
          <ul className="list-disc space-y-1 pl-5">
            <li>
              Konverzace se ukládají do SQLite včetně textu zpráv. Zákazník může
              do chatu napsat osobní údaje, proto je na webu upozorněte, že chat
              je zaznamenáván a k čemu.
            </li>
            <li>
              Text konverzace se posílá do Anthropic API (zpracovatel v USA).
              Potřebujete smlouvu o zpracování (DPA) a zmínku v zásadách ochrany
              osobních údajů.
            </li>
            <li>
              Nastavte dobu uchování a historii pravidelně mažte (Historie →
              Smazat vše, nebo podle stáří přímo v SQLite).
            </li>
            <li>
              Aplikace neukládá IP adresy ani cookies; pokud je přidáte,
              rozšiřte o ně i informace pro zákazníky.
            </li>
          </ul>
        </Section>
      </div>

      <nav className="hidden lg:block">
        <div className="sticky top-20 space-y-1 text-sm">
          <div className="mb-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
            Obsah
          </div>
          {SECTIONS.map(([id, title]) => (
            <a
              key={id}
              href={`#${id}`}
              className="block rounded px-2 py-1 text-muted-foreground hover:bg-accent hover:text-foreground"
            >
              {title}
            </a>
          ))}
        </div>
      </nav>
    </div>
  </div>
)
export default ForDevelopersPage
