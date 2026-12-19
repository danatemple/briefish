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
php artisan tenants:fresh --seed
```

`tenants:fresh --seed` rebuilds the whole dev world: it drops the dev tenant databases, runs `migrate:fresh` on the landlord, then the base seed provisions the `template`, `acme` and `zenith` tenants and adds the people listed in [the Stage 1 spec](docs/specs/01-tenancy-auth-people.md#base-seed). Every seeded password is `briefish-dev-password`. Run it again whenever you want a clean world; plain `migrate:fresh` would leave the old tenant databases behind, and new tenants refuse a name whose database already exists.

Tenant databases are named `<TENANT_DATABASE_PREFIX>tenant_<subdomain>`, so in dev a tenant `acme` lives in `briefish_tenant_acme`. Tests build their own databases the same way (`briefish_test_*`, or `briefish_test<N>_*` per process with `--parallel`) when each test process starts.

### Tenant commands

| Command | What it does |
|---|---|
| `tenant:create <subdomain> <name> [--demo]` | Registers the tenant and queues its provisioning (run `composer dev`, or `php artisan queue:work`, for the queue) |
| `tenant:provision <subdomain>` | Runs provisioning again, now, for a tenant that failed or never finished |
| `tenant:create-template` | Creates and provisions the template tenant. Only one can exist. |
| `tenant:rename`, `tenant:deactivate`, `tenant:reactivate` | Display name and status |
| `tenant:delete`, `tenant:restore`, `tenant:purge` | Soft delete, undo it, and remove for good (asks for the subdomain again) |
| `tenants:migrate`, `tenants:status` | Run, or list, pending tenant migrations, one tenant at a time |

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
