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
- **One database per tenant**, using `spatie/laravel-multitenancy` (see [Tenancy](#tenancy)).

## Stack

| Concern | Choice | Notes |
|---|---|---|
| Backend | Laravel (latest) | Larastan at a high level from the first commit |
| Frontend | React + TypeScript via Inertia | Decided 2026-12-19. The official React starter kit uses shadcn, so `components/ui` and the pure logic in `src/lib` carry over. No non-browser client is planned; add a Sanctum API if one appears. |
| Types | `strict` TypeScript, `spatie/laravel-data` + `typescript-transformer`, Wayfinder | Generated TS types for page props and DTOs, and typed routes. The type checker is the main safety net for LLM-written code. |
| Hosting | Laravel Cloud | Decided 2026-12-18. Supports streamed responses and long-running processes, so LLM output streams directly. |
| Database | Laravel Cloud Postgres | One landlord database plus one database per tenant on the same cluster |
| Tenancy | `spatie/laravel-multitenancy` 4.x, multi-database mode | See [Tenancy](#tenancy) |
| Queues | Laravel Cloud queue workers | Replaces edge functions doing background work. Jobs are tenant-aware by default. |
| Cache | Valkey (Redis-compatible) on Laravel Cloud in staging and production; the database store locally and in tests | Decided 2026-12-19. Tenants get a cache prefix switched in place on the store, and the rate limiter follows it. Purging a tenant must delete its keys by prefix, which on Valkey needs a `SCAN` + `DEL` implementation (see the build plan, Stage 3). |
| Scheduler | Laravel scheduler | Replaces the 3 `pg_cron` jobs and the `pg_net` calls. Tenant work loops over tenants, making each current in turn. |
| File storage | S3 via `Storage` | Replaces the 4 buckets: `dam-assets`, `avatars`, `tenant-logos`, `brand-knowledge`. Tenant files go under a per-tenant prefix. |
| Realtime | Reverb on Laravel Cloud | Bell, Communication panel and the time-registration prompt. Channel names include the tenant. |
| Auth | Session auth, with the login flows written in the app | Decided 2026-12-19. Email first, then an emailed 6-digit code or a password; password reset by emailed code; invitations; admin-created users. No login or reset links, because email scanners use them up. Fortify's login isn't email-first and its reset is link-based, so Fortify is removed in Stage 1. |
| SSO | Socialite with `socialiteproviders/microsoft` (OIDC) | Decided 2026-12-18. Entra ID first, not in v1. See [SSO](#sso). |
| Roles and permissions | `spatie/laravel-permission` in each tenant database | Fixed role → permission seeds. Direct per-user permissions are available for later overrides. Its tables live in the tenant database, so its teams feature isn't needed, but its cache needs a tenant prefix. Superuser is a flag on the landlord user plus `Gate::before`. Spatie is the preferred source for third-party packages. |
| Impersonation | A small server-side service of our own | Decided 2026-12-19. No admin tokens in the browser (closes M4). The flow is specific to Briefish: a one-time link for a private window, the Tenant Admin limits, audit entries and a session shared across subdomains. `lab404/laravel-impersonate` would cover only the session swap. |
| Audit log | Our own tables in the landlord and tenant databases | Decided 2026-12-19 (P-58). Made append-only by a Postgres trigger that refuses `UPDATE` and `DELETE`. `spatie/laravel-activitylog` records model changes, and its rows can be edited. |
| LLM calls | Laravel AI SDK (`laravel/ai`) | Decided 2026-12-19. Stable since March 2026 and built on Prism; use Prism directly only where the SDK falls short. Behind one service that handles credit accounting and rate limiting. |
| Tests | Pest against local Postgres (Sail/Docker), Playwright for acceptance | |

## Supabase

The old app uses Supabase for Auth, Storage, Realtime, edge functions, PostgREST and JWT-based RLS. The new architecture replaces every one of those, which leaves only managed Postgres. Laravel Cloud's Postgres serves that better. Supabase stays only as the old app's local reference environment.

## Tenancy

*Decided 2026-12-18.*

**One database per tenant**, using `spatie/laravel-multitenancy` 4.x in multi-database mode. A landlord database holds tenants, users and platform data. Each tenant has its own Postgres database on the same cluster.

### Why

- There are few tenants, and each is added after a sales process, so creating one can be a manually started step.
- Separating or deleting a tenant's data happens at a database boundary, not through a `where` clause on every query.
- Tenant tables need no `tenant_id`, global scope or composite keys. Third-party packages with their own tables work unchanged in the tenant database.
- It works with connection poolers. RLS and schema-per-tenant both rely on a session-level `SET`, which is lost between transactions in pgbouncer's transaction mode (Laravel Cloud's pooler). With a database per tenant, the database name is part of the connection.
- One tenant can be restored from a point-in-time backup: restore the cluster to a copy, then bring back that tenant's database.

### Alternatives considered

- **Shared database with `tenant_id`.** Spatie's single-database mode does no query scoping, so the scope, composite keys and the isolation suite would all be ours to write and maintain.
- **Schema per tenant.** Same pooler problem as RLS, and Spatie doesn't support it.
- **`stancl/tenancy`.** It does more automatically: creates and migrates databases, syncs central users into tenant databases, and swaps many services per tenant. It is also more widely installed. But v3 is about to be replaced by a v4 with breaking changes, and as of December 2026 v4 has no tagged release (`dev-master` only). Its main automation, creating databases, matters little when onboarding is manual. With Spatie, each tenant-specific behaviour is a small class in our repo that can be read and tested. Worth another look if v4 is tagged before Phase 2 and its resource syncing is clearly better than writing our own.

### What the database boundary doesn't cover

- **One Postgres role can connect to every tenant database.** Isolation depends on the right tenant being current. The risks are a job dispatched with no tenant, or a long-running worker or scheduled loop that doesn't reset the tenant. Mitigations: tenant-aware queues by default and the isolation tests in Phase 2. A Postgres role per tenant is not used in v1 (see [Creating tenant databases](#creating-tenant-databases)).
- **State outside the database needs a tenant prefix:** cache (a switch task that changes the store's prefix in place), S3 paths, broadcast channels, rate-limiter keys, any search index, and `spatie/laravel-permission`'s cache.
- **Deleting a tenant** means dropping its database plus its S3 files, cache entries, landlord rows and any data held by LLM providers. Point-in-time backups keep the data for the retention window (7 days on Laravel Cloud's Prod preset). Say so in any data-processing agreement.
- **No cross-database joins, foreign keys or transactions in Postgres.** Anything that spans landlord and tenant takes two queries and isn't atomic.

### Where data lives

| Landlord database | Tenant database |
|---|---|
| tenants and their database names | members: role, freelancer flag, capacity, start day, copy of name and avatar |
| users and authentication, SSO connections and identities | user tags, brands, per-user brand access |
| which tenants each user may enter | briefs, projects, milestones, tasks and the rest of the domain |
| Superuser flag, platform audit log (including impersonation and tenant entry) | credit wallet and ledger |
| sessions, failed jobs, job batches, login events | tenant configuration, notifications, tenant audit log |
| platform data: `llm_models`, model prices and markup | reference data: system rows (with `system_key`) and the defaults copied from the template tenant |
| LLM call usage log (one row per call, with the tenant's uuid) | package tables (permissions, media) |

### Creating tenant databases

*Decided 2026-12-19, after checking Laravel Cloud's documentation.*

Laravel Cloud Serverless Postgres runs on Neon. A cluster holds up to 500 databases. An environment attaches to one of them through `DB_DATABASE`, which becomes the landlord database. Tenant connections reuse the same host and credentials with another database name.

The provisioning job creates databases through a `TenantDatabaseCreator` interface with two drivers:

- **SQL** (`CREATE DATABASE`), used locally and in CI, and in production if the check below passes.
- **Laravel Cloud API** (`POST /databases/clusters/{cluster}/databases`), the documented route. It is asynchronous (`creating` → `available`), so the job polls. It accepts an `Idempotency-Key`, which helps make the job safe to re-run. Names must match `[a-z0-9_-]` and be 2–40 characters long. It needs a Cloud API token with `database.create` in the environment.

Before writing the production driver, check on a Dev cluster:

1. whether the injected user has `CREATEDB` (`select rolcreatedb from pg_roles where rolname = current_user`)
2. whether a database created by SQL appears in the Cloud dashboard and is included in a point-in-time restore
3. whether the injected user can create tables in `public` of a database created through the API (from Postgres 15, only the database owner can by default)

Use SQL in production if checks 1 and 2 pass. Otherwise use the API.

**Database names follow the subdomain** (decided 2026-12-19), with a prefix: tenant `acme` has the database `tenant_acme`. That makes it easy to see which database is which while working. The prefix keeps tenant databases apart from the landlord database and Postgres's own. Subdomains are limited to 33 characters of `[a-z0-9-]`, so the name stays within the Cloud API's 40. Renaming a tenant should be very rare. It is a manual Superuser procedure that also renames the database, which needs no open connections to it (`ALTER DATABASE … RENAME TO …`).

**No Postgres role per tenant in v1.**

- Cloud-managed database users exist only for MySQL and RDS clusters. RDS is available only with Private Cloud.
- Neon allows `CREATE ROLE` and `REVOKE CONNECT … FROM PUBLIC` through SQL. But the injected owner role still reaches every database, the `postgres` database can't be locked down, and pgbouncer keeps a separate pool for each database and role pair.
- Spatie's database switch task changes only the database name, so per-tenant credentials would need a custom task and stored secrets.
- The main risk is the wrong tenant being current, and the app would load that tenant's credentials along with its database name, so per-tenant roles would add little protection against it.

The related decisions are recorded under [Phase 2: Decide up front](#decide-up-front).

## SSO

*Decided 2026-12-18.*

Microsoft Entra ID is the first SSO provider. It is integrated with **Laravel Socialite and the `socialiteproviders/microsoft` driver**, using OpenID Connect on Entra's v2.0 endpoint. SSO is not in v1, but auth and the landlord schema are built so it can be added without rework.

### Why

- It is the most widely used route, and the driver is actively maintained. It validates the ID token and exposes its claims, roles and groups.
- It sits alongside the app's own login. Users, sessions, code and password login stay in the app, and nothing changes for tenants without SSO.
- There are no per-connection fees. With tens of tenants, a hosted provider that charges per SSO connection costs more than the small amount of code it saves.

### Alternatives considered

- **WorkOS AuthKit**, Laravel's official starter-kit variant. The strongest hosted option: SAML and OIDC for every major identity provider, a portal where customer IT sets up the connection, and SCIM directory sync. But it replaces the app's own login, keeps users and sessions outside the app, and costs about $125 per connection per month. Worth another look if many customers need providers other than Entra, or need SCIM.
- **SAML** (`scaler-tech/laravel-saml2`, the maintained fork of `24slides/laravel-saml2`). Entra supports OIDC natively, which is simpler. Keep it for a customer whose identity provider only does SAML.

### Design

- **One multi-tenant app registration** in the agency's own Entra tenant, using the `organizations` authority. Each customer's Entra admin grants admin consent once, so no per-customer secrets are stored. A customer that insists on its own registration can have its client id and secret on its connection instead.
- **Landlord tables:**
  - `sso_connections`: the Briefish tenant, the Entra tenant id (`tid`), the email domains it covers, and whether SSO is enforced for them. Set by the Superuser.
  - `user_identities`: provider, `tid` and `oid`, pointing at a landlord user. This is the design's "table of identities".
- **Login.** Email first, as in the design. If the email's domain belongs to a connection, redirect to Entra with `login_hint` and `domain_hint`. Otherwise offer the code or password. After the callback, Laravel's normal session takes over and tenant selection works as usual.
- **Callback checks:**
  - `validate_id_token` is on, so an unknown signing key fails the login instead of silently dropping the claims
  - `tid` must belong to a configured connection, because the `organizations` endpoint accepts any Entra tenant
  - the user is found by `tid` + `oid`, never by email

### Identity rules

Entra's `email` and `preferred_username` claims can be changed by users and aren't verified, and Microsoft says never to use them for authorization. Taking over an account by putting someone else's email on a user in an attacker-controlled Entra tenant ("nOAuth") still worked against real SaaS apps in 2025.

- A first SSO login links to an existing account by email only when the token's `tid` is the connection that owns that email's domain. Optionally also require the `xms_edov` claim (email domain verified by the Entra tenant).
- Guest users in a customer's Entra tenant are separate identities, as Microsoft advises.
- Pest tests cover: an unknown `tid` is refused, and a matching email from the wrong `tid` neither logs in nor links.

### Open questions for when SSO is built

- **Enforce by email domain or by membership.** P-55 lets a tenant turn off password login for its members. A user can belong to several tenants, so enforcing per email domain, through the connection, is cleaner.
- **Just-in-time joining.** Whether a first SSO login from a covered domain joins the tenant as Briefer, as domain self-signup does.
- **Roles from Entra.** v1 keeps roles in Briefish. Mapping Entra app roles or groups can come later; the driver already exposes both.
- **Deprovisioning.** Without SCIM, someone removed in Entra can no longer log in, but their Briefish membership stays until an admin removes it.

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
   - cross-tenant (platform scope) features, which each need a decision under the [tenancy model](#tenancy)
3. **Cross-reference the design spec.** Mark every row with a decision and link to the spec section.
4. **Review the list** before Phase 2 starts.

Suggested columns:

| Feature | Old e2e specs | Old code (pages, hooks, RPCs, functions) | Decision | Design spec ref | Notes |
|---|---|---|---|---|---|
| | | | keep / rework / drop / new | | |

Features won't map 1:1, and that's expected. The inventory exists so that dropping or reworking something is a deliberate choice, not a side effect of how the build went.

## Phase 2: Foundations

### Decide up front

All decided. Except for hosting and realtime, the decisions were taken on 2026-12-19.

| Decision | Outcome | Why it matters early |
|---|---|---|
| Hosting | **Laravel Cloud** (2026-12-18) | Background: Vapor sits behind API Gateway, which buffers responses and times out at about 30 s, so LLM output can't stream directly. The old app streams in Debrief/Debriefer (`_shared/llm/sse.ts`). Cloud supports streaming and long-running processes. |
| Tenant databases on Laravel Cloud | **Created through a `TenantDatabaseCreator` interface with SQL and Cloud API drivers.** Which one runs in production depends on a short check on a Dev cluster. No Postgres role per tenant. See [Creating tenant databases](#creating-tenant-databases). | Laravel Cloud attaches one database per environment through `DB_DATABASE`. Provisioning has to create the others. |
| Inertia or API | **Inertia.** No non-browser client is planned: D-01 drops inbound MCP and D-08 has no customer API keys. | Shapes every controller and page |
| Tenant identification | **Subdomain**, e.g. `acme.briefish.app/tasks/<uuid>`, which keeps the design's paths. Login and the tenant picker are on the apex domain. The session cookie is set on the parent domain, so one login covers every tenant the user belongs to. The tenant finder reads the host and checks membership on every request. Spatie's `EnsureValidTenantSession` isn't used: with a shared session it would reject requests from a second tab open in another tenant. Production uses a Laravel Cloud wildcard domain, preview environments use wildcard subdomains, and local dev uses `briefish.localhost` as the apex with tenants at `<tenant>.briefish.localhost` (checked 2026-12-19 in Chromium and Firefox: one login on the apex works on two tenant subdomains, CSRF-protected posts from a subdomain are accepted, and logging out on one ends the session everywhere). Custom domains per tenant remain possible later. | The old app switches tenant in the session. With separate databases, a second browser tab would then post to the wrong tenant's database. Shapes routing, Wayfinder routes and cookies. |
| Users and memberships | **As proposed.** Users live in the landlord database. A `members` table in each tenant database, keyed by the landlord user's uuid, holds the role and a copy of the profile. The landlord only records which tenants a user may enter. | Tenant rows reference users (assignees, `created_by`, tags and brand access) and can't join across databases. The role must live in one place. Profile changes are copied to each tenant the user belongs to. |
| Cross-tenant views | **As proposed.** The super admin "All tenants" view of tenant data is dropped, so super admins step into one tenant at a time. Platform reporting comes from landlord tables or a job that loops over tenants. | The old app reaches every tenant's data through `is_platform_scope()` (see `USERS_AND_ROLES.md`) |
| Global reference data | **Three kinds (D-10).** System values are PHP enums, mirrored as tenant rows with a `system_key` so that references are ordinary foreign keys. A new value reaches existing tenants through a tenant migration. Defaults (including `work_types` and `format_prompts`) are copied from the template tenant at provisioning and are never pushed to existing tenants. Platform data (`llm_models`, and the model prices and markup that replace `credit_costs` under P-50) is landlord only and read live. | `work_types` and `format_prompts` mix global rows with tenant rows and overrides |
| Platform-wide logs | **Split by owner.** Each LLM call writes a usage row to the landlord (tenant uuid, model, tokens, cost, provider request id) for the daily reconciliation and the Superuser's graph. Its credit debit goes to the tenant's ledger. The two writes aren't atomic. `api_call_logs` is not carried over (P-18). | P-50's reconciliation needs every tenant's usage in one place |
| Realtime provider | **Reverb** | Follows from Laravel Cloud |
| LLM library | **Laravel AI SDK** (`laravel/ai`), using Prism directly only where the SDK falls short | One gateway service either way (see `LLM_GATEWAY.md` for the old design) |

### Build

1. **Skeleton.** Laravel + Inertia React starter kit, strict TS, Larastan, Pint, generated types, CI running Pest and Playwright against local Postgres.
2. **Auth.** Login (email first, then an emailed code or a password), password reset by emailed code, invitations, admin-created users, account closure, soft delete.
3. **Tenancy core.**
   - landlord and tenant connections, with every model on `UsesLandlordConnection` or `UsesTenantConnection`
   - a tenant finder that reads the tenant from the subdomain, checked against the user's memberships on every request
   - switch tasks for the database, cache prefix, S3 prefix, broadcast channels and rate-limiter keys
   - queues tenant-aware by default
   - tenants, users, members, brands and per-user brand access, re-modelled from `DATABASE_MODEL.md` and `USERS_AND_ROLES.md`
   - super admin and impersonation, stepping into one tenant at a time
4. **Permissions.** Roles and permissions with `spatie/laravel-permission` in each tenant database, Policies and Gates, exposed to the frontend as a permission list for a `useCan()` equivalent.
5. **Tenant provisioning and deletion.**
   - Provisioning is a job with a status on the tenant row (provisioning, active, failed). It creates the database through `TenantDatabaseCreator`, runs the tenant migrations, seeds the system rows from the enums, and copies the defaults from the template tenant. The copy is done in PHP, since there are no cross-database queries, and keeps the uuids so that references between the copied rows still hold, for example from the brief template to Field Library fields.
   - The template tenant is created by seeders in the repo, which also give dev and test tenants their defaults. After that, the Superuser maintains it in the app.
   - `CREATE DATABASE` can't run inside a transaction, so the job must be safe to re-run after a failure.
   - A deletion command covers everything listed under [What the database boundary doesn't cover](#what-the-database-boundary-doesnt-cover).
   - A command reports each tenant's migration status. A deploy migrates tenants one at a time, so a failure part-way leaves tenants on different schema versions.
6. **Isolation tests.** Pest runs against a landlord database and at least two tenant databases, with per-process database names for parallel runs. The tests cover:
   - a tenant model fails when no tenant is current
   - every model declares its connection
   - a job runs in the tenant that dispatched it, and a worker resets the tenant between jobs
   - switching tenant changes the cache and storage prefixes
   - a user can't reach a tenant they aren't a member of by changing the URL
   - impersonation

### Schema principles

- uuid primary keys and real timestamp columns everywhere
- no `tenant_id` on tenant tables. Landlord and tenant tables refer to each other by uuid, without foreign keys.
- tenant migrations stay backward compatible, because during a deploy some tenants are still on the old schema
- values code relies on are PHP enums, mirrored as tenant rows with a `system_key`. A tenant migration adds a new value's row to every tenant.
- `tasks` as a proper relational model: status, priority, assignees, tags and custom fields in related tables, not jsonb
- one typed configuration model in place of the ~7 old stores
- one field system in place of three (`FIELD_CATALOG.md`)
- multi-step creation (initiatives and the like) in a single transaction in a service class. Tenant creation is the provisioning job.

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
| M3 | Service-role functions load records by id without a tenant check | Each request and job connects to the current tenant's database only, plus Policies. There is no service role. |
| M11 | `getTimeEntries` reads tenant-wide | Policies plus scoped queries |
| M1 | Users can give themselves the planner or creator role | Role changes go through a Policy-gated admin action |
| M4 | Impersonation keeps admin tokens in sessionStorage | Server-side impersonation |
| M7 | CORS allows any origin | Same-origin Inertia app, no CORS needed |
| M10 | NULL `tenant_id` rows readable by everyone | No `tenant_id`. Global data lives in the landlord database or is copied into each tenant. |
| M2 | Loose storage policy on brief attachments | Private S3 bucket, downloads through signed URLs after a Policy check |
| M5 | Markdown links not sanitised | Sanitise on render. Add a test. |
| H2 | Email senders | Laravel Mail with notifications gated by Policies and rate limits |
| H3b | No credit accounting on LLM calls | Built into the LLM gateway service from the start |
| H3c | No rate limiting | `RateLimiter` on auth, LLM and email routes |

## What carries over from the old repo

- `components/ui` and the pure logic in `src/lib` (schedule engine, task helpers, field catalogues) with their unit tests
- the domain knowledge in `docs/`: `DATABASE_MODEL.md`, `USERS_AND_ROLES.md`, `FIELD_CATALOG.md`, `LLM_GATEWAY.md`, `LLM_USAGE.md`, `NOTIFICATIONS.md`, `EMAIL.md`, `SCHEDULE_PLANNING.md`, `STORAGE.md`, `VIEW_PREFERENCES.md`
- the tenant template contents, as the seeders that create the template tenant
- the security patterns: tenant derived on the server, required auth on every LLM call, outbound fetches restricted (`safeFetch`)
- the Playwright UI flows, as acceptance tests

## Open decisions

- whether production creates tenant databases by SQL or through the Cloud API: run the checks under [Creating tenant databases](#creating-tenant-databases)
- SSO details, when it's built: see [Open questions for when SSO is built](#open-questions-for-when-sso-is-built)
