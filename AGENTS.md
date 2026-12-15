# Rules for AI agents

This repository is a demo AI chatbot and an MCP server on top of a product catalog. [docs/architecture.md](docs/architecture.md) describes how it works. The rules below apply to every change.

## 1. The `bakalarka` database is read-only

- No `INSERT`, `UPDATE`, `DELETE`, `ALTER`, `CREATE`, `DROP`, `TRUNCATE` or procedure calls. This applies to the application code and to you during development. The database belongs to other students and shares its server with other databases.
- The user from `.env` has full privileges, so never weaken the protection: after connecting, `CatalogConnection` sets `SET SESSION TRANSACTION READ ONLY` and `SET SESSION max_execution_time = 5000`, and `assertReadOnly()` lets through only a single `SELECT`.
- A new query belongs in `PdoCatalogRepository` as a constant with parameters, never assembled from values supplied by the model. Check it with `EXPLAIN` before wiring it in. No full scan of `Product` (2.2 million rows) without restricting it to a category or an id.
- When debugging, run only `SELECT`, `EXPLAIN`, `SHOW` and `DESCRIBE`, always with a `LIMIT` or a filter.

## 2. Application data belongs in SQLite

Settings, conversations, usage, cache and logs live in `/data/app.sqlite` (a Docker volume; locally `data/app.sqlite` in the repository root). Never store them in `bakalarka`.

## 3. PHP 8.0.30

- Do not use anything from PHP 8.1+: enums, `readonly`, `never`, fibers, first-class callable syntax (`foo(...)`), `new` in parameter initializers, `array_is_list`, pure intersection types.
- No composer in production: classes are loaded by the custom autoloader in `backend/bootstrap.php`. Composer is used only for PHPUnit.
- Syntax check: `docker run --rm -v "$PWD/backend:/app" -w /app php:8.0-cli sh -c 'find src public tests -name "*.php" -exec php -l {} \;'`.

## 4. Claude API

- Calls go through curl (`CurlClaudeClient`) with the `anthropic-version: 2026-10-21` header. The official PHP SDK requires a newer PHP.
- Do not send `temperature`, `top_p`, `top_k` or `budget_tokens`; new models reject them. Thinking is `thinking: {type: "adaptive"}`, its depth is controlled by `output_config.effort`.
- The assistant's response goes back into the next round unchanged, including `thinking` blocks.

## 5. Configuration and secrets

- `.env` in the repository root contains only `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `ANTHROPIC_API_KEY` and `APP_PASSWORD`. Any other setting belongs in SQLite (the Settings page).
- Never return the API key, the app password or the DB password in an API response, and never write them to a log, an error message or a test.
- `/api/source` publishes only files from the fixed list in `SourceBrowser`. The client picks a name from the list, never a path.

## 6. Password login

The app also runs on the internet and sits entirely behind a single password, `APP_PASSWORD` (`Http\Auth`): the browser gets a signed cookie, MCP clients send `Authorization: Bearer`. A new route is protected automatically; only `/api/health`, `/api/auth`, `/api/login` and `/api/logout` are public, and adding another needs a good reason. Never return the password in a response, write it to a log or put it in UI texts.

## 7. Language and style

- Code, names and documentation (`README.md`, `docs/`, this file) are in English. UI texts, the system prompt and the tool descriptions for the model are in Czech, because the app serves Czech customers.
- Do not write explanatory comments; make the code clear through names and structure, and put non-obvious decisions in `docs/architecture.md`. The only exception is PHPDoc with types that PHP 8.0 cannot express (`@param list<string>`, array shapes).
- Frontend: the shadcn components in `src/components/ui` are generated, do not edit them by hand. Prettier formats, biome lints.

## 8. Tools for the model

- A new tool is a class in `backend/src/Tools/` (extending `AbstractTool`) registered in `Services::tools()`. The chat and MCP pick it up automatically.
- Write the description and the schema for the model: when to use the tool, where to get the inputs, what it does not return. Write error messages as advice for the next step, not as a technical code.
- Keep results short: only the fields the model needs. There are no prices yet, `price` is always `null`.

## 9. Checks before handing over

- `vendor/bin/phpunit` in `backend/` (on PHP 8.0, no network or DB).
- `npm run typecheck`, `npm run lint` and `npm run build` in `frontend/`.
- When Dockerfiles or the proxy change: `docker compose up --build` and a check that the chat answer at `http://localhost:8080` arrives gradually.

## 10. Git

Do not commit or push anything without the author's explicit instruction.
