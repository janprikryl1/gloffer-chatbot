# Pravidla pro AI agenty

Tento repozitář je ukázkový AI chatbot a MCP server nad produktovým katalogem. Jak funguje, popisuje [docs/architektura.md](docs/architektura.md). Níže jsou pravidla, která platí pro každou změnu.

## 1. Databáze `bakalarka` je jen pro čtení

- Žádný `INSERT`, `UPDATE`, `DELETE`, `ALTER`, `CREATE`, `DROP`, `TRUNCATE` ani volání procedur. Platí to pro kód aplikace i pro tebe při vývoji. Databáze patří jiným studentům a sdílí server s dalšími databázemi.
- Uživatel z `.env` má plná práva, proto ochranu nesmíš oslabit: `CatalogConnection` po připojení nastavuje `SET SESSION TRANSACTION READ ONLY` a `SET SESSION max_execution_time = 5000` a `assertReadOnly()` pouští jen jediný `SELECT`.
- Nový dotaz patří jako konstanta do `PdoCatalogRepository`, s parametry, nikdy skládaný z hodnot od modelu. Před zapojením ho ověř přes `EXPLAIN`. Žádný full scan `Product` (2,2 milionu řádků) bez omezení na kategorii nebo id.
- Při ladění spouštěj jen `SELECT`, `EXPLAIN`, `SHOW` a `DESCRIBE`, vždy s `LIMIT` nebo filtrem.

## 2. Data aplikace patří do SQLite

Nastavení, konverzace, spotřeba, cache a logy jsou v `/data/app.sqlite` (Docker volume; lokálně `data/app.sqlite` v kořeni repozitáře). Nikdy je neukládej do `bakalarka`.

## 3. PHP 8.0.30

- Nepoužívej nic z PHP 8.1+: enumy, `readonly`, `never`, fibers, first-class callable syntax (`foo(...)`), `new` v inicializátorech parametrů, `array_is_list`, čisté průnikové typy.
- V produkci žádný composer: třídy načítá vlastní autoloader v `backend/bootstrap.php`. Composer slouží jen pro PHPUnit.
- Ověření syntaxe: `docker run --rm -v "$PWD/backend:/app" -w /app php:8.0-cli sh -c 'find src public tests -name "*.php" -exec php -l {} \;'`.

## 4. Claude API

- Volání jde přes curl (`CurlClaudeClient`), hlavička `anthropic-version: 2026-10-21`. Oficiální PHP SDK potřebuje novější PHP.
- Neposílej `temperature`, `top_p`, `top_k` ani `budget_tokens`; nové modely je odmítají. Uvažování je `thinking: {type: "adaptive"}`, hloubku řídí `output_config.effort`.
- Odpověď asistenta se do dalšího kola vrací beze změny, včetně bloků `thinking`.

## 5. Konfigurace a tajemství

- `.env` v kořeni repozitáře obsahuje jen `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `ANTHROPIC_API_KEY` a `APP_PASSWORD`. Další nastavení patří do SQLite (stránka Nastavení).
- Klíč API, heslo aplikace ani heslo k DB nikdy nevracej v odpovědi API, nezapisuj do logu, chybové hlášky ani testu.
- `/api/source` zveřejňuje jen soubory z pevného seznamu v `SourceBrowser`. Klient vybírá jméno ze seznamu, nikdy cestu.

## 6. Přihlášení heslem

Aplikace běží i na internetu a celá je za jedním heslem `APP_PASSWORD` (`Http\Auth`): prohlížeč dostane podepsanou cookie, MCP klienti posílají `Authorization: Bearer`. Nová routa je chráněná automaticky; veřejné jsou jen `/api/health`, `/api/auth`, `/api/login` a `/api/logout`, další přidávej jen s dobrým důvodem. Heslo nikdy nevracej v odpovědi, nezapisuj do logu ani ho nevkládej do textů UI.

## 7. Jazyk a styl

- Kód, názvy, komentáře a `README.md` anglicky. Texty UI, systémový prompt, popisy nástrojů pro model, `docs/architektura.md` a tento soubor česky.
- Žádné zbytečné komentáře. Komentář jen tam, kde vysvětluje *proč* (neočividné rozhodnutí, omezení PHP 8.0, ochrana DB). Žádné docblocky, které opakují název a typy, a žádné komentáře ke krokům v JSX.
- Frontend: komponenty shadcn v `src/components/ui` jsou generované, ručně je neupravuj. Formátuje prettier, lintuje biome.

## 8. Nástroje pro model

- Nový nástroj: třída v `backend/src/Tools/` (dědí `AbstractTool`) a registrace v `Services::tools()`. Chat i MCP ho převezmou automaticky.
- Popis a schéma piš pro model: kdy nástroj použít, odkud vzít vstupy, co nevrací. Chybové zprávy piš jako radu pro další krok, ne jako technický kód.
- Výsledky drž krátké: jen pole, která model potřebuje. Ceny zatím nejsou, `price` je vždy `null`.

## 9. Ověření před předáním

- `vendor/bin/phpunit` v `backend/` (na PHP 8.0, bez sítě a DB).
- `npm run typecheck`, `npm run lint` a `npm run build` ve `frontend/`.
- Při změně Dockerfilů nebo proxy: `docker compose up --build` a kontrola, že odpověď chatu na `http://localhost:8080` přichází postupně.

## 10. Git

Nic necommituj ani nepushuj bez výslovného pokynu autora.
