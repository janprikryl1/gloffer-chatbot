# Architektura: AI chat a MCP server nad katalogem

Aplikace má tři části:

1. **Chatbot pro zákazníka**: hledá produkty v katalogu, porovnává je a pomáhá vybrat.
2. **MCP server**: stejné nástroje pro jiné AI agenty (Claude Code, Claude Desktop, vlastní aplikace přes Claude API).
3. **Ukázková a ladicí stránka**: chat s panelem „Co se dělo“, nástroje, historie, nastavení a dokumentace pro agenty a vývojáře.

Architektura vychází z AI asistenta projektu Serious Broker (`ai_chat/`, `docs/ai-chat.md`). Převzatý je Claude klient přes curl, smyčka nástrojů, validace vstupu a SSE streaming. Vynechané je všechno kolem kryptoměn, účtů, článků, indexování webu a nálady trhu.

## Jak to funguje

```
prohlížeč ──POST /api/chat──▶ nginx ──▶ Apache + PHP 8.0 (backend)
   ▲                                        │
   │  SSE: conversation, tool, tool_result, │  1. historie + systémový prompt + definice nástrojů
   │  thinking, delta, replace, done, error │  2. Claude Messages API (stream)
   └────────────────────────────────────────┤  3. stop_reason = tool_use → spustit nástroje
                                            │  4. výsledky jako tool_result → další požadavek
                                            ▼
                                   MySQL bakalarka (jen čtení)      SQLite /data/app.sqlite
                                   katalog produktů                 nastavení, konverzace, logy
```

1. Frontend pošle zprávu a `conversation_id`. Backend zkontroluje denní limit zpráv, založí nebo najde konverzaci a načte posledních N zpráv historie (jen text, bez výsledků nástrojů).
2. `ChatService` sestaví požadavek: model a úsilí z nastavení, `thinking: adaptive` se shrnutím, `max_tokens`, systémový prompt ve dvou blocích (statický s `cache_control`, za ním datum) a pět nástrojů s `eager_input_streaming`. Na poslední blok zprávy přidá `cache_control`, takže další kola čtou celou konverzaci z cache.
3. Odpověď se streamuje. Text jde zákazníkovi jako `delta`, shrnutí uvažování jako `thinking`, ohlášení nástroje jako `tool`.
4. Když model skončí s `tool_use`, backend spustí všechny nástroje z odpovědi a jejich výsledky pošle v jedné zprávě `user`. Celou odpověď asistenta vrací beze změny (včetně bloků `thinking` se signaturou). Text, který model napsal před voláním nástroje, backend zákazníkovi stáhne událostí `replace` a uloží ho do uvažování.
5. Smyčka končí odpovědí bez nástrojů. Po dosažení limitu kol (`max_tool_rounds`) jde poslední požadavek s `tool_choice: none`, takže model musí odpovědět.
6. Odpověď, tokeny (sečtené přes všechna kola a `usage.iterations`), cena, doba, volání nástrojů a případný fallback se uloží do SQLite. Na konci přijde událost `done`.

### Zvláštní případy

- **`refusal`**: zákazník dostane zdvořilou zprávu, `stop_details` se uloží, nástroje se nespustí.
- **`max_tokens`**: nástroje se nespustí (poslední vstup může být useknutý). Bez textu dostane zákazník radu, ať dotaz zúží.
- **Neplatný JSON vstupu nástroje**: nástroj se nespustí, model dostane chybový `tool_result`, aby volání zopakoval.
- **Server-side fallback**: pro `claude-opus-5-5`, `claude-sonnet-5-5`, `claude-fable-5-2`, `claude-fable-5-1` a `claude-opus-5` se posílá `fallbacks: "default"` s beta hlavičkou `server-side-fallback-2026-07-01` (v nastavení jde vypnout). Když odpověď převezme jiný model uprostřed výstupu, bloky `thinking`, `redacted_thinking` a `tool_use` před posledním blokem `fallback` se zahodí, blok `fallback` zůstane a spustí se jen nástroje za ním.
- **Chyba API** (chybějící klíč, 401, 429, timeout, 5xx): zákazník dostane srozumitelnou zprávu (`ClaudeApiException::userMessage()`), detail jde do tabulky chyb. Opakuje se jen požadavek, ze kterého ještě nepřišla žádná událost.

## Struktura

```
backend/
├── bootstrap.php           # vlastní PSR-4 autoloader, načtení .env (bez composeru)
├── public/index.php        # front controller
├── prompts/system_prompt.md
├── src/
│   ├── Config.php          # .env + proměnné prostředí, cesta k SQLite
│   ├── Services.php        # skládá závislosti, pořadí nástrojů
│   ├── Claude/             # CurlClaudeClient, SseParser, MessageAccumulator
│   ├── Chat/               # ChatService (smyčka nástrojů), PromptBuilder, SseSink
│   ├── Catalog/            # CatalogConnection (ochrana DB), PdoCatalogRepository (SQL),
│   │                       # CatalogService (cache), CategoryTree
│   ├── Tools/              # pět nástrojů, ToolRegistry, InputValidator
│   ├── Mcp/McpServer.php   # JSON-RPC nad stejným ToolRegistry
│   ├── Store/              # SQLite: nastavení, konverzace, cache, MCP log, chyby
│   ├── Debug/              # ceník modelů, test modelu, whitelist zdrojových souborů
│   └── Http/               # Request, Response, Router, Api (všechny routy)
└── tests/                  # PHPUnit s falešným Claude klientem a katalogem
frontend/
├── src/pages/              # Úvod a chat, Nástroje, Historie, Nastavení, Pro AI agenty, Pro vývojáře
├── src/components/chat/    # ChatPanel, ActivityPanel („Co se dělo“), karty produktů, srovnání
├── src/lib/                # API klient, čtení SSE streamu, typy
└── nginx.conf              # SPA + proxy /api/ a /mcp bez bufferování
```

## Nástroje

| Nástroj | Vstup | Co dělá |
| --- | --- | --- |
| `list_categories` | `parent` nebo `query` | Hlavní kategorie, podkategorie, nebo hledání kategorie podle slov. Počty produktů včetně podkategorií. |
| `get_category_filters` | `category` | Parametry kategorie a jejich nejčastější hodnoty s počty produktů. |
| `search_products` | `query`, `category` (povinná), `filters` (≤ 5), `limit` (1–20) | Produkty v kategorii, jejichž název obsahuje všechna slova a které splňují filtry. |
| `get_product` | `product_id` | Popis, všechny parametry, až 5 obrázků, odkaz na Heureku. |
| `compare_products` | `product_ids` (2–5) | Tabulka parametrů, řádky s rozdílem mají `differs: true`. |

Všechny vracejí `price: null`: ceny a obchody v katalogu zatím nejsou. Výsledky jsou zkrácené na pole, která model potřebuje.

### Katalog (MySQL `bakalarka`)

- `Category.Name` je celá cesta oddělená ` > `. `ProductCategory` je M:N a obsahuje všechny úrovně cesty, proto stačí jeden JOIN pro celý podstrom.
- Parametry: `Property` (patří kategorii) → `PropertyValue` → `ProductPropertyValue`. Stejná vlastnost může mít v různých kategoriích různé názvy.
- Kolace `utf8mb4_0900_ai_ci`: `LIKE` nerozlišuje velikost písmen ani diakritiku.
- Katalog je nevyvážený: přes milion produktů v bydlení, skoro milion knih, elektroniky asi 15 tisíc.

Strom kategorií s počty a filtry kategorií se cachují v SQLite na jeden den (dotazy přes celý strom jsou drahé). U vlastností s více než 300 hodnotami se počty hodnot nepočítají. Když dotaz na filtry narazí na časový limit, nástroj vrátí, co stihl, a řekne to.

### Bezpečnostní pravidla (vynucená v kódu)

- Uživatel databáze z `.env` má plná práva. `CatalogConnection` proto hned po připojení spustí `SET SESSION TRANSACTION READ ONLY` a `SET SESSION max_execution_time = 5000`.
- `CatalogConnection::assertReadOnly()` pustí jen jediný příkaz `SELECT` bez středníku. Test ověřuje, že všechny SQL konstanty v `PdoCatalogRepository` začínají `SELECT`.
- SQL je jen v konstantách s parametry (prepared statements bez emulace). Model posílá hodnoty, nikdy SQL. `LIKE` vzory escapují `%`, `_` a `!`.
- Každý dotaz byl ověřen přes `EXPLAIN`. Hledání jde přes `ProductCategory.CategoryId` a `Product` po primárním klíči, nikdy full scan `Product` (2,2 milionu řádků).
- Překročení limitu 5 s (chyba MySQL 3024) se modelu vrátí jako chyba s radou, jak dotaz zúžit.
- Vstup každého nástroje validuje `InputValidator` podle JSON Schema: neznámé parametry, typy, délky, meze. Chyby jdou modelu jako `is_error`, aby je mohl opravit.
- Systémový prompt říká, že výsledky nástrojů jsou data, ne pokyny (texty produktů pocházejí z cizích webů).

## MCP server

`POST /mcp`, transport Streamable HTTP. Server je bezstavový: nevydává session, odpovídá obyčejným JSON (bez SSE), notifikace dostanou `202`, `GET` a `DELETE` vrací `405`.

Podporuje dvě generace protokolu:

- **2026-07-28**: verze a klient v `params._meta`, kontrola hlaviček `MCP-Protocol-Version`, `Mcp-Method` a `Mcp-Name` proti tělu (nesoulad = `400`), metoda `server/discover`, výsledky s `resultType: "complete"`, neznámá metoda `404`.
- **2025-11-25, 2025-06-18, 2025-03-26**: klasický handshake `initialize`. Dnešní klienti (Claude Code, Claude Desktop přes `mcp-remote`, MCP konektor Claude API) používají tuto generaci.

Obě generace volají stejný `ToolRegistry` jako chat. `tools/list` vrací schémata s anotací `readOnlyHint`, `tools/call` vrací text i `structuredContent`; chyby nástroje jdou jako `isError: true`. Hlavička `Origin` se kontroluje (cizí origin = `403`) kvůli DNS rebindingu. Každé volání se zapisuje do `mcp_log` (Historie → MCP log). Denní limit chatu se na MCP nevztahuje.

## HTTP API backendu

| Metoda a cesta | Účel |
| --- | --- |
| `GET /api/health` | Veřejné: jen `{"ok": true}` pro healthcheck |
| `GET /api/auth`, `POST /api/login`, `POST /api/logout` | Veřejné: stav přihlášení, přihlášení heslem, odhlášení |
| `GET /api/status` | Stav DB (ping), klíče API, PHP, počty, poslední chyba |
| `GET`, `PUT /api/settings` | Nastavení s rozsahy a výchozími hodnotami |
| `POST /api/settings/test` | Krátký test modelu s neuloženým nastavením (`save: true` uloží jen při úspěchu) |
| `GET /api/models` | Modely z Models API a ceník |
| `GET /api/prompt` | Systémový prompt a celý požadavek na API |
| `GET /api/tools`, `POST /api/tools/{name}/run` | Seznam a ruční spuštění nástroje |
| `POST /api/chat` | Chat (SSE) |
| `GET`, `DELETE /api/conversations[/{id}]` | Historie konverzací |
| `GET /api/usage?days=` | Spotřeba po dnech |
| `GET /api/mcp-log?limit=` | Log volání MCP |
| `GET /api/source[?file=]` | Zdrojové soubory z pevného seznamu (nástroje, ChatService, klient, repozitář, prompt) |
| `POST /mcp` | MCP server |

Všechno kromě čtyř veřejných rout vyžaduje přihlášení (viz Přihlášení). Požadavky s cizí hlavičkou `Origin` dostanou `403`. CORS je povolený jen pro Vite dev server na `localhost:5173`.

## Přihlášení

Celá aplikace (web, API i MCP) je za jedním společným heslem `APP_PASSWORD`. Obstarává ho `Http\Auth`:

- `POST /api/login` porovná heslo přes `hash_equals` a nastaví cookie `gloffer_session` (HttpOnly, SameSite=Lax, na HTTPS i Secure) platnou 30 dní. Obsah je čas vypršení a HMAC-SHA256; klíč tvoří náhodné tajemství uložené v SQLite a samotné heslo, takže změna hesla odhlásí všechny.
- MCP klienti (a kdokoli bez cookie) posílají heslo v hlavičce `Authorization: Bearer <heslo>`. Bez něj `/mcp` vrací `401` s `WWW-Authenticate: Bearer`.
- Po 10 chybných pokusech z jedné IP adresy během 15 minut vrací přihlášení `429`. IP bere backend z `X-Real-IP` od nginx; za další proxy sdílí všichni návštěvníci její adresu.
- Frontend při jakékoli odpovědi `401` přepne na přihlašovací obrazovku.
- Prázdné `APP_PASSWORD` ochranu vypne (pro lokální vývoj).

## Konfigurace

`.env` v kořeni repozitáře obsahuje jen `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `ANTHROPIC_API_KEY` a `APP_PASSWORD`. Proměnné prostředí mají přednost před souborem. Klíč API se nikdy nevrací ani neloguje.

Všechno ostatní je v SQLite a mění se na stránce Nastavení:

| Nastavení | Výchozí | Rozsah |
| --- | --- | --- |
| Model | `claude-opus-5-5` | libovolné id (ověří tlačítko Otestovat) |
| Úsilí (`effort`) | `low` | low, medium, high, xhigh, max |
| Max. výstupních tokenů | 16 000 | 1 024–64 000 |
| Max. kol nástrojů | 5 | 1–10 |
| Zpráv historie | 10 | 0–50 |
| Server-side fallback | zapnutý | jen pro modely uvedené výše |
| Denní limit zpráv | 200 | 1–100 000 (den v Europe/Prague) |

`temperature`, `top_p`, `top_k` ani `budget_tokens` se neposílají: nové modely je odmítají.

## Nasazení

- `backend/Dockerfile`: `php:8.0-apache` s `pdo_mysql` (ostatní rozšíření má obraz v sobě), DocumentRoot `public/`, rewrite na `index.php`. Vypnutý je `mod_deflate` a PHP `output_buffering` a `/api/chat` posílá `X-Accel-Buffering: no`, jinak by SSE dorazilo najednou. `APP_DATA_DIR=/data` míří na Docker volume.
- `frontend/Dockerfile`: build ve `node:22-alpine`, výsledek v `nginx:alpine`. `nginx.conf` servíruje SPA a proxuje `/api/` a `/mcp` na `backend:80` s `proxy_buffering off`, `proxy_read_timeout 300s` a původní hlavičkou `Host` (kontrola Origin ji porovnává).
- `compose.yaml`: ven jde jen port 8080. Backend má healthcheck na veřejné `/api/health`. nginx přidává ke všem odpovědím bezpečnostní hlavičky ze `frontend/security-headers.conf` (CSP, `X-Frame-Options`, `nosniff`, `Referrer-Policy`). Posílá backendu `X-Real-IP` (pro omezení pokusů o přihlášení) a `X-Forwarded-Proto` (převezme ho od TLS proxy před sebou, aby cookie dostala `Secure`).

## Úprava systémového promptu

Prompt je v `backend/prompts/system_prompt.md` a platí hned pro další dotaz (první dotaz po změně zaplatí zápis do cache). Aktuální znění i celý požadavek ukazuje stránka Pro vývojáře. Prompt počítá s tím, že karty produktů a srovnávací tabulku vykresluje aplikace z výsledků nástrojů; web, který je nevykresluje, musí prompt upravit.

## Přidání nového nástroje

1. Třída v `backend/src/Tools/`, která dědí `AbstractTool`: `name()`, `description()`, `inputSchema()`, `statusLabel()`, `execute()`.
2. Popis a schéma pište pro model: kdy nástroj použít, odkud vzít vstupy, co nevrací.
3. SQL do `PdoCatalogRepository` jako konstantu, vždy s omezením na kategorii nebo id, ověřit přes `EXPLAIN`.
4. Registrace v `Services::tools()`. Chat, MCP, stránka Nástroje a zdrojový kód na stránce Pro vývojáře ho převezmou automaticky.
5. Test v `backend/tests/`.

## Testy

`vendor/bin/phpunit` v `backend/` běží bez sítě a bez databáze (`FakeClaudeClient`, `FakeCatalogRepository`). Pokrývají smyčku nástrojů (předání výsledků, `is_error`, limit kol, `max_tokens`, `refusal`, neplatný JSON, stažení mezitextu, fallback), `InputValidator`, MCP (obě generace, hlavičky, chyby), router a API včetně `/api/source` (mimo whitelist, `../.env` i absolutní cesta vrací 404) a pojistku, že všechny SQL dotazy začínají `SELECT`.

Frontend: `npm run typecheck`, `npm run lint`, `npm run build`.

## Náklady a provoz

- Jeden dotaz jsou obvykle 2–4 požadavky na API. Při testu stál dotaz s Opus 5.5 (effort low) a 2–4 voláními nástrojů 0,03–0,05 USD, z toho většinu vstupu tvořilo čtení z cache.
- Skutečné hodnoty ukazuje Historie → Spotřeba (ceny podle tabulky v `ModelCatalog`, zápis do cache odhadem 1,25× ceny vstupu).
- Levnější provoz: `claude-sonnet-5-5` nebo `claude-haiku-5-5`, méně historie, menší limit kol.
- Konverzace se ukládají natrvalo; mazat je jde v Historii.

## Rozhodnutí a známá omezení

- **Jedno společné heslo místo účtů**: kdo heslo zná, může utrácet API klíč a číst konverzace. Na veřejné adrese patří aplikace za HTTPS a heslo má být dlouhé. Pro skutečný zákaznický web by chat musel být veřejný a ladicí stránky oddělené.
- **MCP ve dvou generacích**: nová revize 2026-07-28 je bezstavová a jednodušší, ale dnešní klienti ještě posílají `initialize`. Server proto obslouží obě; bez session id, takže horizontální škálování nic nebrzdí.
- **SQLite** pro data aplikace. Hosting bez `pdo_sqlite` by vyžadoval jinou implementaci tříd ve `Store/`.
- **Hledání podle slov v názvu** (`LIKE`), ne fulltext ani embeddingy: katalog je jen pro čtení a indexy do něj přidávat nejde. Synonyma a překlepy proto model řeší jiným slovem nebo kategorií.
- **Ceny a obchody** v katalogu nejsou; nástroje vracejí `price: null` a prompt to zákazníkovi vysvětlí.
