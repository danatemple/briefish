# Briefish

A multi-tenant tool for managing creative teams. Laravel 13, Inertia and React, Postgres, with one database per tenant.

The product spec is [docs/BRIEFISH_DESIGN.md](docs/BRIEFISH_DESIGN.md), the architecture is [docs/LARAVEL_PORT_PLAN.md](docs/LARAVEL_PORT_PLAN.md), and the build order and progress are in [docs/BUILD_PLAN.md](docs/BUILD_PLAN.md).

## Requirements

- PHP 8.4 with `pdo_pgsql` and `intl`
- Composer 2
- Node 22 or later, with npm
- Docker with Compose

## Setup

```bash
# Postgres 17 on port 5433 and Mailpit (SMTP 1026, web UI http://localhost:8026)
docker compose -f docker/dev/compose.yaml up -d --wait

# Env file: the real file is env_briefish, and .env is a symlink to it
cp .env.example env_briefish
ln -s env_briefish .env

composer setup          # composer install, npm install, npm run build
php artisan key:generate
php artisan migrate
```

Tenant databases are named `<TENANT_DATABASE_PREFIX>tenant_<subdomain>`, so in dev a tenant `acme` lives in `briefish_tenant_acme`. Tests create and migrate their own databases (`briefish_test_*`, or `briefish_test<N>_*` per process with `--parallel`) on first run.

## Running

```bash
composer dev
```

This starts the web server, a queue listener, the log viewer and Vite. The app is at http://briefish.localhost:8300. Tenants will be at `http://<tenant>.briefish.localhost:8300`. `*.localhost` names resolve to this machine without any `/etc/hosts` entries, and the session cookie is on `.briefish.localhost`, so one login covers the apex and every tenant.

## Checks

```bash
composer check
```

This runs everything that has to pass before a commit: Pint, Larastan (level 9, no baseline), TypeScript type generation from PHP, the frontend lint and format check, `tsc`, and Pest. `composer lint` fixes PHP formatting, and `npm run check:fix` fixes frontend formatting.

## Database access

```bash
docker compose -f docker/dev/compose.yaml exec db psql -U briefish -d briefish_landlord
```

The app connects as `briefish`, a role with `CREATEDB` but not superuser rights, like the role Laravel Cloud gives the app. The `postgres` superuser (password `postgres`) is for admin work only.

## Claude Code

`CLAUDE.md`, `boost.json` and `.mcp.json` are committed. Laravel Boost generates its skills into `.claude/skills` (not committed) and refreshes the Laravel section of `CLAUDE.md`:

```bash
php artisan boost:update
```

Project-specific guidance lives in `.llm/skills`.
