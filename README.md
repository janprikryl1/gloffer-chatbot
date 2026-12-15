# Gloffer AI chatbot

A customer chatbot and an MCP server on top of a read-only product catalog (about 2.2 million products scraped from Heureka). Claude calls five catalog tools (categories, filters, search, product detail, comparison), and a demo and debug web UI shows what happens on each step: tool calls, tokens, cost, conversation history and settings.

How the chat, the tools and the MCP server work: [docs/architecture.md](docs/architecture.md).

## Requirements

- Docker with Compose v2. For development without Docker: PHP 8.0 (with `pdo_mysql`, `pdo_sqlite`, `curl`, `mbstring`) and Node.js LTS.
- **The school VPN** (or a connection from the school network). The database server `158.196.145.50:3307` is not reachable from the internet. Without the VPN the app starts, but the status shows the database as unavailable and the chat finds no products. This also applies to a Raspberry Pi: the VPN must run on the device that runs Docker.
- An Anthropic API key.

## Setup

1. Clone the repository:

   ```bash
   git clone https://github.com/janprikryl1/gloffer-chatbot.git
   cd gloffer-chatbot
   ```

2. Create `.env` and fill in `DB_USER`, `DB_PASSWORD`, `ANTHROPIC_API_KEY` and `APP_PASSWORD`:

   ```bash
   cp .env.example .env
   ```

   `.env` belongs in the **repository root** (next to `compose.yaml`), not in `backend/` or `frontend/`.

   | Variable | Description |
   | --- | --- |
   | `DB_HOST` | Catalog database host, `158.196.145.50` |
   | `DB_PORT` | Catalog database port, `3307` |
   | `DB_NAME` | Catalog database name, `bakalarka` |
   | `DB_USER` | Database user |
   | `DB_PASSWORD` | Database password |
   | `ANTHROPIC_API_KEY` | Key for the Claude API. It is never returned by the API or written to logs. |
   | `APP_PASSWORD` | Shared password for the whole app (web UI, API and MCP). Leave empty only for local use: an empty value turns the login off. |

   Model, effort and limits are not in `.env`; change them on the Settings page.

3. Connect to the school VPN.

4. Build and start:

   ```bash
   docker compose up --build -d
   ```

App data (settings, conversations, token usage, MCP log) is stored in SQLite at `/data/app.sqlite` on the `app-data` Docker volume. `docker compose down` keeps it, `docker compose down -v` deletes it.

## Local development without Docker

Run both from the repository root. The backend reads `.env` from the same root; app data goes to `data/app.sqlite`.

```bash
php -S localhost:8000 -t backend/public
```

```bash
cd frontend
npm install
npm run dev
```

Open <http://localhost:5173>. Vite proxies `/api` and `/mcp` to `http://localhost:8000`.

## Tests

Backend (PHPUnit, no network or database needed):

```bash
cd backend
composer install
vendor/bin/phpunit
```

Without PHP 8.0 installed locally, run the same in a container: `docker run --rm -v "$PWD/backend:/app" -w /app composer:2 install` and then `docker run --rm -v "$PWD/backend:/app" -w /app php:8.0-cli vendor/bin/phpunit`.

Frontend (type check, lint and production build):

```bash
cd frontend
npm run typecheck
npm run lint
npm run build
```

## MCP

The MCP endpoint is `http://localhost:8080/mcp` (Streamable HTTP, JSON responses, no session). It offers the same tools as the chat. Clients can connect in two ways:

- **Bearer token**: send `APP_PASSWORD` in `Authorization: Bearer <APP_PASSWORD>`. For example, with Claude Code:

  ```bash
  claude mcp add --transport http gloffer http://localhost:8080/mcp --header "Authorization: Bearer <APP_PASSWORD>"
  ```

- **OAuth 2.0 (ChatGPT web and other OAuth MCP clients)**: when exposed over HTTPS (for example via a Cloudflare Tunnel), the server provides OAuth 2.0 discovery (`/.well-known/oauth-protected-resource`, `/.well-known/oauth-authorization-server`), Dynamic Client Registration (`/oauth/register`), PKCE `S256` authorization (`/oauth/authorize`, gated by `APP_PASSWORD`), and token exchange/refresh (`/oauth/token`). In `chatgpt.com`, add a custom MCP plugin with the `https://<your-domain>/mcp` URL and `OAuth` authentication.

The **Pro AI agenty** page (`/pro-agenty`) describes the setup for Claude Code, Claude Desktop, the Claude API MCP connector, Google Antigravity, ChatGPT (web) and the OpenAI API, and lets you try a call.

## Troubleshooting

- **The database is unavailable** (red DB dot, the chat finds nothing): connect to the school VPN on the machine that runs Docker, then reload the page. The Settings page shows the connection error.
- **The chat answer arrives all at once instead of word by word**: something between the browser and the backend buffers the response. The bundled nginx and Apache configs turn buffering off; an extra proxy or CDN in front of port 8080 needs `proxy_buffering off` (or its equivalent) and no compression for `/api/chat`.
- **Invalid API key** (red API dot, or the chat says the service is unavailable): check `ANTHROPIC_API_KEY` in `.env`, then run `docker compose up -d` again so the container picks up the change. The Test button on the Settings page shows the exact error.
- **The login page keeps coming back**: the session cookie is valid for 30 days and is tied to `APP_PASSWORD`; changing the password signs everyone out. After 10 wrong attempts from one IP address the login is blocked for 15 minutes.
- **Port 8080 is already in use**: change the left side of `ports` in `compose.yaml`, for example `"8081:80"`.
