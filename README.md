# Gloffer AI chatbot

A customer chatbot and an MCP server on top of a read-only product catalog (about 2.2 million products scraped from Heureka). Claude calls five catalog tools (categories, filters, search, product detail, comparison), and a demo and debug web UI shows what happens on each step: tool calls, tokens, cost, conversation history, settings and the tool source code.

How the chat, the tools and the MCP server work: [docs/architektura.md](docs/architektura.md) (Czech).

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

5. Open <http://localhost:8080> (on a Raspberry Pi `http://<rpi-ip>:8080`), sign in with `APP_PASSWORD` and check that both dots in the header (DB and API) are green.

App data (settings, conversations, token usage, MCP log) is stored in SQLite at `/data/app.sqlite` on the `app-data` Docker volume. `docker compose down` keeps it, `docker compose down -v` deletes it.

## Raspberry Pi

The same steps work on a Raspberry Pi with a 64-bit OS (arm64). The images are built directly on the Pi, as both base images (`php:8.0-apache`, `node`, `nginx:alpine`) are multi-arch.

- Find the IP address with `hostname -I` and open `http://<rpi-ip>:8080` from another device on the same network.
- The first build takes roughly 10 to 15 minutes on a Pi 4 (most of it is `npm ci` and the frontend build). Later builds reuse the cached layers.
- The VPN must be connected on the Pi itself, not on the computer you browse from.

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

The MCP endpoint is `http://localhost:8080/mcp` (Streamable HTTP, JSON responses, no session). It offers the same tools as the chat. Clients send `APP_PASSWORD` as a Bearer token. For example, with Claude Code:

```bash
claude mcp add --transport http gloffer http://localhost:8080/mcp --header "Authorization: Bearer <APP_PASSWORD>"
```

The **Pro AI agenty** page (`/pro-agenty`) describes the setup for Claude Code, Claude Desktop and the Claude API MCP connector, lists the live tools and lets you try a call.

## Troubleshooting

- **The database is unavailable** (red DB dot, the chat finds nothing): connect to the school VPN on the machine that runs Docker, then reload the page. The Settings page shows the connection error.
- **The chat answer arrives all at once instead of word by word**: something between the browser and the backend buffers the response. The bundled nginx and Apache configs turn buffering off; an extra proxy or CDN in front of port 8080 needs `proxy_buffering off` (or its equivalent) and no compression for `/api/chat`.
- **Invalid API key** (red API dot, or the chat says the service is unavailable): check `ANTHROPIC_API_KEY` in `.env`, then run `docker compose up -d` again so the container picks up the change. The Test button on the Settings page shows the exact error.
- **The login page keeps coming back**: the session cookie is valid for 30 days and is tied to `APP_PASSWORD`; changing the password signs everyone out. After 10 wrong attempts from one IP address the login is blocked for 15 minutes.
- **Port 8080 is already in use**: change the left side of `ports` in `compose.yaml`, for example `"8081:80"`.

## Security note

The whole app (web UI, API and MCP) is behind one shared password, `APP_PASSWORD`. Anyone who knows it can use the chat on your API key, change settings and read or delete stored conversations, so share it only with people and agents you trust, and prefer a long password.

- **Use HTTPS on a public address.** The bundled nginx listens on plain HTTP; put a TLS reverse proxy (Caddy, Cloudflare Tunnel, a hosting load balancer) in front of port 8080 and forward `X-Forwarded-Proto`. Without TLS the password and the session cookie travel in clear text.
- The browser gets a signed `HttpOnly`, `SameSite=Lax` cookie (also `Secure` behind HTTPS). Wrong passwords are throttled per client IP (10 attempts per 15 minutes). Behind an extra proxy all visitors share that proxy's IP, so the limit then applies to everyone together.
- nginx sends security headers to every response (`frontend/security-headers.conf`): a Content Security Policy that allows scripts only from the app itself, `X-Frame-Options: DENY`, `nosniff` and `Referrer-Policy: no-referrer`.
- Signing out deletes the cookie in that browser only. To end every session (for example after a leaked cookie), change `APP_PASSWORD`.
- An empty `APP_PASSWORD` turns the login off. Never run it like that on a public address.
- The daily message limit on the Settings page caps API spending.

The catalog database `bakalarka` is only read: the app opens a read-only session with a 5-second query limit and accepts nothing but single `SELECT` statements.
