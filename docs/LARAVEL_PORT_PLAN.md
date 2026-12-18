# Port plan: Laravel + React rebuild

*Drafted 2026-12-16. Follows on from [CODEBASE_ASSESSMENT.md](CODEBASE_ASSESSMENT.md).*

## Decision

Rebuild the app as a new Laravel + React codebase and move away from the browser querying Supabase tables directly. This is the "port" case in the assessment's [When a port would be the right call](CODEBASE_ASSESSMENT.md#when-a-port-would-be-the-right-call) section.

- **Greenfield.** A new repo, a new schema and a new database. No production data is migrated, and the two apps never share a database.
- **The old app is a reference only.** It runs locally, seeded with demo data, so behaviour can be checked against it while building.
- **Two inputs define what gets built:**
  - the old app's e2e suite, reviewed and used as the reference feature list
  - a separate from-scratch design spec, cross-referenced against that list
- **Supabase is not used in the new app** (see [Supabase](#supabase)).

## Stack

| Concern | Choice | Notes |
|---|---|---|
| Backend | Laravel (latest) | Larastan at a high level from the first commit |
| Frontend | React + TypeScript via Inertia | The official React starter kit uses shadcn, so `components/ui` and the pure logic in `src/lib` carry over. Use a separate Sanctum API only if a non-browser client is planned. |
| Types | `strict` TypeScript, `spatie/laravel-data` + `typescript-transformer`, Wayfinder | Generated TS types for page props and DTOs, and typed routes. The type checker is the main safety net for LLM-written code. |
| Hosting | Laravel Cloud | Decided 2026-12-18. Supports streamed responses and long-running processes, so LLM output streams directly. |
| Database | Laravel Cloud Postgres | |
| Queues | Laravel Cloud queue workers | Replaces edge functions doing background work |
| Scheduler | Laravel scheduler | Replaces the 3 `pg_cron` jobs and the `pg_net` calls |
| File storage | S3 via `Storage` | Replaces the 4 buckets: `dam-assets`, `avatars`, `tenant-logos`, `brand-knowledge` |
| Realtime | Reverb on Laravel Cloud | Bell, Communication panel and the time-registration prompt |
| Auth | Fortify/Sanctum session auth from the starter kit | Covers password login, OTP/magic link, invitations, admin-created users |
| Roles and permissions | `spatie/laravel-permission` with teams keyed on the tenant | Fixed role → permission seeds. Direct per-user permissions are available for later overrides. Superuser is an account flag plus `Gate::before`. Spatie is the preferred source for third-party packages. |
| Impersonation | Server side, e.g. `lab404/laravel-impersonate` | No admin tokens in the browser (closes M4) |
| LLM calls | Prism, or Laravel's own AI package if it's mature enough at build time | Behind one service that handles credit accounting and rate limiting |
| Tests | Pest against local Postgres (Sail/Docker), Playwright for acceptance | |

## Supabase

The old app uses Supabase for Auth, Storage, Realtime, edge functions, PostgREST and JWT-based RLS. The new architecture replaces every one of those, which leaves only managed Postgres. Laravel Cloud's Postgres serves that better. Supabase stays only as the old app's local reference environment.

## Phase 0: Local reference environment

Goal: the old app and its full `bun run test` sequence run entirely against a local Supabase in Docker, with no remote dependency.

1. Run a local Supabase stack with `supabase start` and serve the edge functions locally with `supabase functions serve`.
2. Create a local env file (e.g. `env_in_house_local`) pointing at the local stack, and switch the `.env` symlink to it. Keep `env_in_house` intact for the remote project.
3. Change `scripts/test.ts` and the reset step so they reset the local database instead of `supabase db reset --linked`.
4. Give the edge functions their secrets locally: LLM API keys, email settings and so on. Use the LLM fixtures under `tests/llm-fixtures` where possible.
5. Run the full `bun run test` (unit, database-level suites, demo-data seed and the ~95 Playwright specs) until it passes locally.
6. Tag the old repo (e.g. `reference-final`) once green. From then on the reference is that tag plus the seeded local database.

This also delivers step 0 of the assessment's in-place plan, so it's useful even if the port plan changes.

## Phase 1: Feature inventory

Goal: one reviewed list of what the new app must do, before any building starts.

1. **Build the list from the e2e suite.** One row per feature or flow covered by `tests/e2e`.
2. **Add what the e2e suite doesn't cover.** Look for behaviour that lives below the UI:
   - the 77 RPCs and the triggers, which hold real business rules
   - the 3 cron jobs and anything else triggered by `pg_net`
   - edge functions with no UI flow: email senders, webhooks, LLM jobs
   - permissions and role rules (`USERS_AND_ROLES.md`, the RBAC and domain-authorization test suites)
   - the tenant template and what a new tenant starts with
3. **Cross-reference the design spec.** Mark every row with a decision and link to the spec section.
4. **Review the list** before Phase 2 starts.

Suggested columns:

| Feature | Old e2e specs | Old code (pages, hooks, RPCs, functions) | Decision | Design spec ref | Notes |
|---|---|---|---|---|---|
| | | | keep / rework / drop / new | | |

Features won't map 1:1, and that's expected. The inventory exists so that dropping or reworking something is a deliberate choice, not a side effect of how the build went.

## Phase 2: Foundations

### Decide up front

| Decision | Options | Why it matters early |
|---|---|---|
| Hosting | **Decided: Laravel Cloud** (2026-12-18) | Background: Vapor sits behind API Gateway, which buffers responses and times out at about 30 s, so LLM output can't stream directly. The old app streams in Debrief/Debriefer (`_shared/llm/sse.ts`). On Vapor, LLM work runs as queued jobs and pushes results via Pusher/Ably. Cloud supports streaming and long-running processes. Check the current state of both before choosing. |
| Inertia or API | Inertia unless a non-browser client is planned | Shapes every controller and page |
| RLS underneath the app | App-only (recommended) or RLS as a second layer | With one database role, RLS only works if each request sets a tenant id with `set_config(..., true)` inside a transaction, which complicates pooling. Start app-only, keep it well tested, and revisit later if needed. |
| Realtime provider | **Decided: Reverb** | Follows from Laravel Cloud |
| LLM library | Prism or Laravel's AI package | One gateway service either way (see `LLM_GATEWAY.md` for the old design) |

### Build

1. **Skeleton.** Laravel + Inertia React starter kit, strict TS, Larastan, Pint, generated types, CI running Pest and Playwright against local Postgres.
2. **Auth.** Login (password, OTP/magic link), invitations, admin-created users, account closure, soft delete.
3. **Tenancy core.** Tenants, memberships, profiles, teams, brands and per-user brand access, re-modelled from `DATABASE_MODEL.md` and `USERS_AND_ROLES.md`:
   - a `BelongsToTenant` trait with a global scope, applied to every tenant-owned model
   - tenant resolved on the server from the session, never supplied by the client
   - super-admin platform scope and impersonation
4. **Permissions.** Roles and permissions with `spatie/laravel-permission` (teams = tenant), Policies and Gates, exposed to the frontend as a permission list for a `useCan()` equivalent.
5. **Tenant setup.** The tenant template becomes seeders that run inside a single transaction when a tenant is created.
6. **Isolation tests.** Rebuild the 28-table tenant-isolation suite in Pest, including impersonation, and add a test that fails if a tenant-owned model lacks the scope.

### Schema principles

- uuid primary keys and real timestamp columns everywhere
- `tenant_id` not null on tenant-owned tables. Global reference data goes in separate tables (avoids M10).
- foreign keys between tenant-owned rows can't cross tenants: composite `(tenant_id, id)` keys or enforced validation
- `tasks` as a proper relational model: status, priority, assignees, tags and custom fields in related tables, not jsonb
- one typed configuration model in place of the ~7 old stores
- one field system in place of three (`FIELD_CATALOG.md`)
- multi-step creation (tenants, initiatives) in a single transaction in a service class

## Phase 3: Build domain by domain

For each domain in the reviewed inventory:

1. **Spec.** An agent reads the old pages, hooks, RPCs and edge functions for the domain, plus the design spec, and writes a short behaviour spec: rules, permissions, edge cases. The new code is built from the spec, not translated from the old code. That keeps Lovable-era patterns and old bugs out (for example, the old app queries `phase_brief_field_config` and `task_bookings`, neither of which exists).
2. **Schema and models.** Migrations, models, factories, Policies.
3. **Backend.** Controllers, form requests, actions/services, jobs.
4. **Pages.** Inertia pages reusing `components/ui`. Keep components small and split data from presentation.
5. **Tests.** Pest feature tests, plus Playwright acceptance tests adapted from the old specs. The old UI flows mostly find elements by role and text and can be reused. Their setup code, which uses a service-role client, gets rewritten to seed through factories via a test-only endpoint or artisan command.
6. **Check against the reference.** Compare behaviour with the old app running locally.

Suggested order: tenancy and admin screens first, then the core domains other features depend on (brands, tasks, initiatives/phases), then tools and LLM features.

## Security

Open items from `SECURITY_REMEDIATION_PLAN.md`, and how the new design handles each:

| Item | Issue | Handled by |
|---|---|---|
| M3 | Service-role functions load records by id without a tenant check | Tenant global scope plus Policies. There is no service role. |
| M11 | `getTimeEntries` reads tenant-wide | Policies plus scoped queries |
| M1 | Users can give themselves the planner or creator role | Role changes go through a Policy-gated admin action |
| M4 | Impersonation keeps admin tokens in sessionStorage | Server-side impersonation |
| M7 | CORS allows any origin | Same-origin Inertia app, no CORS needed |
| M10 | NULL `tenant_id` rows readable by everyone | Non-null `tenant_id`, separate global tables |
| M2 | Loose storage policy on brief attachments | Private S3 bucket, downloads through signed URLs after a Policy check |
| M5 | Markdown links not sanitised | Sanitise on render. Add a test. |
| H2 | Email senders | Laravel Mail with notifications gated by Policies and rate limits |
| H3b | No credit accounting on LLM calls | Built into the LLM gateway service from the start |
| H3c | No rate limiting | `RateLimiter` on auth, LLM and email routes |

## What carries over from the old repo

- `components/ui` and the pure logic in `src/lib` (schedule engine, task helpers, field catalogues) with their unit tests
- the domain knowledge in `docs/`: `DATABASE_MODEL.md`, `USERS_AND_ROLES.md`, `FIELD_CATALOG.md`, `LLM_GATEWAY.md`, `LLM_USAGE.md`, `NOTIFICATIONS.md`, `EMAIL.md`, `SCHEDULE_PLANNING.md`, `STORAGE.md`, `VIEW_PREFERENCES.md`
- the tenant template contents, as seeders
- the security patterns: tenant derived on the server, required auth on every LLM call, outbound fetches restricted (`safeFetch`)
- the Playwright UI flows, as acceptance tests

## Open decisions

- whether to add RLS as a second layer under the app-level tenant scope
- LLM library
- whether any client other than the browser app is planned (Inertia vs. API)
