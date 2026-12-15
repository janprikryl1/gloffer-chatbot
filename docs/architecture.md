# Architecture: AI chat and MCP server on top of the catalog

The application has three parts:

1. **Customer chatbot**: searches for products in the catalog, compares them and helps the customer choose.
2. **MCP server**: the same tools for other AI agents (Claude Code, Claude Desktop, Google Antigravity, custom applications using the Claude API or the OpenAI API).
3. **Demo and debug site**: the chat with a "what happened" panel, tools, history, settings and documentation for agents and developers.

The architecture is based on the AI assistant of the Serious Broker project (`ai_chat/`, `docs/ai-chat.md`). The curl-based Claude client, the tool loop, input validation and SSE streaming are taken from it. Everything related to cryptocurrencies, accounts, articles, web indexing and market sentiment is left out.

## How it works

```
browser ────POST /api/chat──▶ nginx ──▶ Apache + PHP 8.0 (backend)
   ▲                                        │
   │  SSE: conversation, tool, tool_result, │  1. history + system prompt + tool definitions
   │  thinking, delta, replace, done, error │  2. Claude Messages API (stream)
   └────────────────────────────────────────┤  3. stop_reason = tool_use → run the tools
                                            │  4. results as tool_result → next request
                                            ▼
                                   MySQL bakalarka (read-only)      SQLite /data/app.sqlite
                                   product catalog                  settings, conversations, logs
```

1. The frontend sends a message and a `conversation_id`. The backend checks the daily message limit, creates or finds the conversation and loads the last N messages of history (text only, without tool results).
2. `ChatService` builds the request: model and effort from the settings, `thinking: adaptive` with a summary, `max_tokens`, the system prompt in two blocks (the static one with `cache_control`, followed by the date) and five tools with `eager_input_streaming`. It adds `cache_control` to the last message block, so the following rounds read the whole conversation from the cache.
3. The response is streamed. Text goes to the customer as `delta`, the thinking summary as `thinking`, a tool announcement as `tool`.
4. When the model stops with `tool_use`, the backend runs all tools from the response and sends their results in a single `user` message. It returns the whole assistant response unchanged (including `thinking` blocks with their signature). Text the model wrote before a tool call is withdrawn from the customer with a `replace` event and stored with the thinking.
5. The loop ends with a response without tools. Once the round limit (`max_tool_rounds`) is reached, the last request goes out with `tool_choice: none`, so the model has to answer.
6. The answer, tokens (summed over all rounds and `usage.iterations`), cost, duration, tool calls and any fallback are stored in SQLite. A `done` event comes at the end.

### Special cases

- **`refusal`**: the customer gets a polite message, `stop_details` is stored, tools do not run.
- **`max_tokens`**: tools do not run (the last input may be cut off). If there is no text, the customer is advised to narrow the question.
- **Invalid JSON in a tool input**: the tool does not run; the model gets an error `tool_result` so that it repeats the call.
- **Server-side fallback**: for `claude-opus-5-5`, `claude-sonnet-5-5`, `claude-fable-5-2`, `claude-fable-5-1` and `claude-opus-5`, `fallbacks: "default"` is sent with the beta header `server-side-fallback-2026-07-01` (can be turned off in the settings). The default `claude-haiku-5-5` has no server-side fallback. When another model takes over mid-output, the `thinking`, `redacted_thinking` and `tool_use` blocks before the last `fallback` block are dropped, the `fallback` block stays and only the tools after it run.
- **API error** (missing key, 401, 429, timeout, 5xx): the customer gets an understandable message (`ClaudeApiException::userMessage()`), the detail goes to the error table. A request is retried only if it has not produced any event yet.

## Structure

```
backend/
├── bootstrap.php           # custom PSR-4 autoloader, .env loading (no composer)
├── public/index.php        # front controller
├── prompts/system_prompt.md
├── src/
│   ├── Config.php          # .env + environment variables, SQLite path
│   ├── Services.php        # wires dependencies, tool order
│   ├── Claude/             # CurlClaudeClient, SseParser, MessageAccumulator
│   ├── Chat/               # ChatService (tool loop), PromptBuilder, SseSink
│   ├── Catalog/            # CatalogConnection (DB protection), PdoCatalogRepository (SQL),
│   │                       # CatalogService (cache), CategoryTree
│   ├── Tools/              # five tools, ToolRegistry, InputValidator
│   ├── Mcp/McpServer.php   # JSON-RPC over the same ToolRegistry
│   ├── Store/              # SQLite: settings, conversations, cache, MCP log, errors
│   ├── Debug/              # model prices, model test
│   └── Http/               # Request, Response, Router, Api (all routes)
└── tests/                  # PHPUnit with a fake Claude client and catalog
frontend/
├── src/pages/              # Home with chat, Tools, History, Settings, For AI agents, For developers
├── src/components/chat/    # ChatPanel, ActivityPanel ("what happened"), product cards, comparison
├── src/lib/                # API client, SSE stream reader, types
└── nginx.conf              # SPA + unbuffered proxy for /api/ and /mcp
```

## Tools

| Tool | Input | What it does |
| --- | --- | --- |
| `list_categories` | `parent` or `query` | Top-level categories, subcategories, or a category search by words. Product counts include subcategories. |
| `get_category_filters` | `category` | Parameters of a category and their most common values with product counts. |
| `search_products` | `query`, `category` (required), `filters` (≤ 5), `limit` (1–20) | Products in a category whose name contains all the words and which match the filters. |
| `get_product` | `product_id` | Description, all parameters, up to 5 images, a link to Heureka. |
| `compare_products` | `product_ids` (2–5) | A parameter table; rows that differ have `differs: true`. |

All of them return `price: null`: the catalog has no prices or shops yet. Results are trimmed to the fields the model needs.

### Catalog (MySQL `bakalarka`)

- `Category.Name` is a full path separated by ` > `. `ProductCategory` is M:N and contains every level of the path, so a single JOIN covers a whole subtree.
- Parameters: `Property` (belongs to a category) → `PropertyValue` → `ProductPropertyValue`. The same property can have different names in different categories.
- Collation `utf8mb4_0900_ai_ci`: `LIKE` ignores case and diacritics.
- The catalog is unbalanced: over a million home products, almost a million books, about 15 thousand electronics items.

The category tree with counts and the category filters are cached in SQLite for one day (queries over the whole tree are expensive). Value counts are not computed for properties with more than 300 values. When a filter query hits the time limit, the tool returns what it managed to collect and says so.

### Safety rules (enforced in code)

- The database user from `.env` has full privileges. Right after connecting, `CatalogConnection` therefore runs `SET SESSION TRANSACTION READ ONLY` and `SET SESSION max_execution_time = 5000`.
- `CatalogConnection::assertReadOnly()` lets through only a single `SELECT` statement without a semicolon. A test verifies that all SQL constants in `PdoCatalogRepository` start with `SELECT`.
- SQL exists only in constants with parameters (prepared statements without emulation). The model sends values, never SQL. `LIKE` patterns escape `%`, `_` and `!`.
- Every query was checked with `EXPLAIN`. Search goes through `ProductCategory.CategoryId` and reads `Product` by primary key, never a full scan of `Product` (2.2 million rows).
- Exceeding the 5 s limit (MySQL error 3024) is returned to the model as an error with advice on how to narrow the query.
- `InputValidator` validates the input of every tool against JSON Schema: unknown parameters, types, lengths, bounds. Errors go to the model as `is_error` so that it can fix them.
- The system prompt says that tool results are data, not instructions (product texts come from third-party websites).

## MCP server

`POST /mcp`, Streamable HTTP transport. The server is stateless: it issues no session, responds with plain JSON (no SSE), notifications get `202`, `GET` and `DELETE` return `405`.

It supports two generations of the protocol:

- **2026-07-28**: version and client in `params._meta`, the `MCP-Protocol-Version`, `Mcp-Method` and `Mcp-Name` headers checked against the body (mismatch = `400`), the `server/discover` method, results with `resultType: "complete"`, unknown method `404`.
- **2025-11-25, 2025-06-18, 2025-03-26**: the classic `initialize` handshake. Today's clients (Claude Code, Claude Desktop through `mcp-remote`, the Claude API MCP connector) use this generation.

Both generations call the same `ToolRegistry` as the chat. `tools/list` returns schemas annotated with `readOnlyHint`, `tools/call` returns text and `structuredContent`; tool errors are returned as `isError: true`. The `Origin` header is checked (foreign origin = `403`) because of DNS rebinding. Every call is written to `mcp_log` (History → MCP log). The daily chat limit does not apply to MCP.

ChatGPT web (`chatgpt.com`) connects via the built-in OAuth 2.0 layer (RFC 9728 / RFC 8414 discovery, RFC 7591 Dynamic Client Registration, PKCE S256, and `APP_PASSWORD` verification on `/oauth/authorize`). OpenAI models can also use the server through the Responses API with a static Bearer token.

## Backend HTTP API

| Method and path | Purpose |
| --- | --- |
| `GET /api/health` | Public: only `{"ok": true}` for the healthcheck |
| `GET /api/auth`, `POST /api/login`, `POST /api/logout` | Public: login state, password login, logout |
| `GET /.well-known/oauth-*`, `POST /oauth/register`, `GET/POST /oauth/authorize`, `POST /oauth/token` | Public: OAuth 2.0 discovery, DCR, password-gated authorization, PKCE token exchange |
| `GET /api/status` | State of the DB (ping), API key, PHP, counts, last error |
| `GET`, `PUT /api/settings` | Settings with ranges and default values |
| `POST /api/settings/test` | Short model test with unsaved settings (`save: true` saves only on success) |
| `GET /api/models` | Models from the Models API and prices |
| `GET /api/tools`, `POST /api/tools/{name}/run` | Tool list and manual tool run |
| `POST /api/chat` | Chat (SSE) |
| `GET`, `DELETE /api/conversations[/{id}]` | Conversation history |
| `GET /api/usage?days=` | Usage by day |
| `GET /api/mcp-log?limit=` | Log of MCP calls |
| `POST /mcp` | MCP server |

Everything except the four public routes requires a login (see Login). Requests with a foreign `Origin` header get `403`. CORS is allowed only for the Vite dev server at `localhost:5173`.

## Login

The whole application (web, API and MCP) is behind one shared password, `APP_PASSWORD`. `Http\Auth` takes care of it:

- `POST /api/login` compares the password with `hash_equals` and sets the `gloffer_session` cookie (HttpOnly, SameSite=Lax, also Secure on HTTPS), valid for 30 days. It contains the expiry time and an HMAC-SHA256; the key consists of a random secret stored in SQLite and the password itself, so changing the password signs everyone out.
- MCP clients (and anyone without the cookie) send the password in the `Authorization: Bearer <password>` header. Without it, `/mcp` returns `401` with `WWW-Authenticate: Bearer`.
- After 10 failed attempts from one IP address within 15 minutes, login returns `429`. The backend takes the IP from nginx's `X-Real-IP`; behind another proxy all visitors share its address.
- On any `401` response the frontend switches to the login screen.
- An empty `APP_PASSWORD` turns the protection off (for local development).

## Configuration

`.env` in the repository root contains only `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `ANTHROPIC_API_KEY` and `APP_PASSWORD`. Environment variables take precedence over the file. The API key is never returned or logged.

Everything else is in SQLite and is changed on the Settings page:

| Setting | Default | Range |
| --- | --- | --- |
| Model | `claude-haiku-5-5` | any id (verified by the test button) |
| Effort (`effort`) | `low` | low, medium, high, xhigh, max |
| Max. output tokens | 16,000 | 1,024–64,000 |
| Max. tool rounds | 5 | 1–10 |
| History messages | 10 | 0–50 |
| Server-side fallback | on | only for the models listed above |
| Daily message limit | 200 | 1–100,000 (day in Europe/Prague) |

`temperature`, `top_p`, `top_k` and `budget_tokens` are not sent: new models reject them.

## Deployment

- `backend/Dockerfile`: `php:8.0-apache` with `pdo_mysql` (the image already contains the other extensions), DocumentRoot `public/`, rewrite to `index.php`. `mod_deflate` and PHP `output_buffering` are off and `/api/chat` sends `X-Accel-Buffering: no`, otherwise the SSE would arrive all at once. `APP_DATA_DIR=/data` points to the Docker volume.
- `frontend/Dockerfile`: built in `node:22-alpine`, the result runs in `nginx:alpine`. `nginx.conf` serves the SPA and proxies `/api/` and `/mcp` to `backend:80` with `proxy_buffering off`, `proxy_read_timeout 300s` and the original `Host` header (the Origin check compares against it).
- `compose.yaml`: only port 8080 is exposed. The backend has a healthcheck on the public `/api/health`. nginx adds the security headers from `frontend/security-headers.conf` (CSP, `X-Frame-Options`, `nosniff`, `Referrer-Policy`) to every response. The file is included in every `location`, because a `location` with its own `add_header` drops the server-level ones. nginx sends the backend `X-Real-IP` (for login throttling) and `X-Forwarded-Proto` (taken over from a TLS proxy in front of it, so that the cookie gets `Secure`).

## Changing the system prompt

The prompt is in `backend/prompts/system_prompt.md` and applies from the very next question (the first question after a change pays for the cache write). The prompt assumes that the application renders product cards and the comparison table from the tool results; a website that does not render them has to adjust the prompt.

## Adding a new tool

1. A class in `backend/src/Tools/` extending `AbstractTool`: `name()`, `description()`, `inputSchema()`, `statusLabel()`, `execute()`.
2. Write the description and the schema for the model: when to use the tool, where to get the inputs, what it does not return.
3. Put the SQL in `PdoCatalogRepository` as a constant, always restricted to a category or an id, and check it with `EXPLAIN`.
4. Register it at the end of `Services::tools()`; the order is part of the cached prompt prefix. The chat, MCP and the Tools page pick it up automatically.
5. A test in `backend/tests/`.

## Tests

`vendor/bin/phpunit` in `backend/` runs without a network or a database (`FakeClaudeClient`, `FakeCatalogRepository`). The tests cover the tool loop (passing results, `is_error`, round limit, `max_tokens`, `refusal`, invalid JSON, withdrawing interim text, fallback), `InputValidator`, MCP (both generations, headers, errors), the router and the API, and a safeguard that all SQL queries start with `SELECT`.

Frontend: `npm run typecheck`, `npm run lint`, `npm run build`.

## Costs and operation

- One question usually takes 2–4 API requests. In testing, a question with Opus 5.5 (effort low) and 2–4 tool calls cost 0.03–0.05 USD, with cache reads making up most of the input.
- History → Usage shows the actual values (prices from the table in `ModelCatalog`, cache writes estimated at 1.25× the input price).
- The default is `claude-haiku-5-5`, the cheapest model in the price table: 0.10 / 0.50 USD per million input / output tokens, compared with 4 / 20 USD for Opus 5.5. For prompts over 100 thousand tokens Haiku costs five times as much; the cost estimate does not account for that.
- If the answers are not good enough, raise the effort or choose `claude-sonnet-5-5` in the settings. To save more, use less history and a lower round limit.
- Conversations are stored permanently; they can be deleted in History.

## Decisions and known limitations

- **One shared password instead of accounts**: anyone who knows the password can spend the API key's credit and read conversations. On a public address the application belongs behind HTTPS and the password should be long. For a real customer website the chat would have to be public and the debug pages separate.
- **MCP in two generations**: the new 2026-07-28 revision is stateless and simpler, but today's clients still send `initialize`. The server therefore handles both, without session ids, so nothing stands in the way of horizontal scaling.
- **SQLite** for application data. Hosting without `pdo_sqlite` would need a different implementation of the classes in `Store/`.
- **Search by words in the name** (`LIKE`), not full-text or embeddings: the catalog is read-only and indexes cannot be added to it. The model therefore handles synonyms and typos with a different word or category.
- **Prices and shops** are not in the catalog; the tools return `price: null` and the prompt explains it to the customer.
