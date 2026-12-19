# Build plan

*Drafted 2026-12-19. Follows on from [LARAVEL_PORT_PLAN.md](LARAVEL_PORT_PLAN.md), whose Phase 0 (reference environment) and Phase 1 (feature inventory) are done, and whose Phase 2 decisions are all taken.*

The port plan says **what** is built and **why**. This plan says **in what order**, **how far each stage goes**, and **how we know a stage is finished**. It is the working document during the build: slices are ticked off here as they land.

Stages are numbered separately from the port plan's phases, so "Stage 1" never gets confused with "Phase 1", or with a task's revision phases.

## How we work

- **Stages and slices.** A stage has a goal, a scope, a list of slices and exit criteria. A slice is a piece of work that fits in one commit or a small series of commits, and leaves everything green.
- **Spec before code.** Each stage from Stage 1 onwards starts with a short behaviour spec in `docs/specs/`: rules, permissions, edge cases and the list of tests that prove them. It is built from the design, the inventory rows and the old app, as in the port plan's Phase 3. The product owner reviews it before the slices start. Questions found while writing it are answered then, not halfway through a slice.
- **Plan mode per slice, this doc for the whole.** Claude Code's plan mode suits planning one slice just before it is built: it reads the code as it stands, proposes the steps, and waits for approval. Its plans are not kept in the repo. The stages, slices and their status live here.
- **Green means all of it.** `composer check` runs Pint, Larastan, Pest and the TypeScript checks. Once Playwright exists, the relevant lanes run too. No slice is finished while any of these fail.
- **Security rules come with tests.** A rule in the design that protects data (tenant isolation, brand isolation, role guards, enumeration-safe responses) gets a test in the same slice that implements it. The isolation suite only grows.
- **Decisions go back to the source.** A decision made during the build is written into BRIEFISH_DESIGN.md or LARAVEL_PORT_PLAN.md, not only here or in a commit message.
- **Review at the end of each stage.** The product owner checks the exit criteria before the next stage starts.

## Prerequisites

### On this machine

Checked on 2026-12-19.

| Need | State | Action |
|---|---|---|
| PHP 8.4 | 8.4.24 installed (from the ondrej PPA) | None |
| PHP `pdo_pgsql`, `pgsql` | **Missing** | Install `php8.4-pgsql`. See below. |
| PHP `intl` | **Missing** | Install `php8.4-intl`. Laravel's `Number` helpers and some packages need it. |
| Composer | 2.10.2 | None |
| Node, npm | Node 24, npm 12 | None. The starter kit uses npm. |
| Docker, Compose | 24.0, 2.18 | None |
| Postgres server | **None**, apart from the old app's Supabase container on 54322 | Run it in Docker from the repo (see [Why Postgres in Docker](#why-postgres-in-docker)). Nothing to install. |
| `psql` client | Missing | Optional. `docker compose exec db psql` works. Install `postgresql-client` only if you want it on the host. |
| Mail catcher | Mailpit image already pulled | Runs in the same compose file. E2E tests read login codes from it. |
| Laravel installer | Missing | Optional: `composer global require laravel/installer`. `composer create-project` does the same job. |

The ondrej PPA was disabled when the machine was upgraded to noble (`/etc/apt/sources.list.d/ondrej-ubuntu-php-jammy.sources` has `Enabled: no`). The installed PHP is still the jammy build. Re-enable the PPA for noble, then install the two extensions:

```bash
sudo add-apt-repository ppa:ondrej/php
sudo apt update
sudo apt install php8.4-pgsql php8.4-intl
php -m | grep -E 'pdo_pgsql|intl'
```

apt will probably upgrade the other `php8.4-*` packages to the noble build at the same time, since extension versions must match. That's the same PHP version, so other projects on 8.4 (agent, beercalc) shouldn't notice. Check that the old jammy `.sources` file doesn't end up enabled twice.

### Why Postgres in Docker

- **Version match.** The image is pinned to the major version of the Laravel Cloud cluster (assumed 17; confirm when the cluster is created).
- **Many databases on one server.** Tenancy needs a landlord database plus several tenant databases, and test runs and e2e lanes each need their own set. One container holds hundreds of databases cheaply, and a lane or test run can drop and recreate its own set.
- **Disposable.** `docker compose down -v` gives a clean start. No system service is added, and the old app's Supabase container is unaffected.
- **Same pattern as beercalc** (`docker/e2e-db`).

A native server would also work. The only thing it would add is speed of a few milliseconds per connection, which doesn't matter at this scale.

### Accounts and services, needed later

| Need | Needed by |
|---|---|
| Laravel Cloud organisation, with this GitHub repo connected | Stage 3: Dev environment, the tenant-database checks, wildcard domains, preview environments |
| A Laravel Cloud API token with `database.create` | Only if the checks choose the Cloud API driver |
| Gemini API key and billing account for development only, separate from production | The AI stage. The design requires separate provider accounts so cost reconciliation stays correct. |
| S3 bucket for development (or MinIO in Docker) | The proofing and files stage. Earlier stages use the local disk with tenant prefixes. |
| Email provider for production | Stage 3, when a Cloud environment sends real email |

### Decisions taken before the build

Taken on 2026-12-19:

- **The code lives in this repo**, with the Laravel app at the root and `docs/` alongside it.
- **P-58 (audit log) and P-11 (self-signup as Briefer) are confirmed.** Both are built in Stage 1.
- **The Stage 1 technical choices** in [Decided for Stage 1](#decided-for-stage-1).

P-04, P-05, P-28 and P-51 aren't needed until later stages.

## Stage 0: Skeleton and dev environment

**Goal:** an empty app that installs, runs and checks itself, with the development conventions in place.

- [x] **0.1 Install.** Laravel 13 with the official React starter kit (Inertia 3, React 19, TypeScript, shadcn, Wayfinder, Fortify), at the root of this repo. The unmodified kit is its own commit, so later changes show as diffs against it. The kit's GitHub workflow was left out until CI is wanted.
- [x] **0.2 Local services.** `docker/dev/compose.yaml` runs Postgres 17 on 5433 and Mailpit (SMTP 1026, web UI 8026). The app connects as a role with `CREATEDB` but not superuser rights, like the role Laravel Cloud gives the app, so nothing passes locally only because it ran as a superuser. `env_briefish` is the real env file, with `.env` as a symlink. Tests run against Postgres (`briefish_test`).
- [x] **0.3 Quality tools.**
  - Pest 5 (on PHPUnit 13), with architecture tests in `tests/Arch`
  - Larastan at level 9, with no baseline. The kit's own code was fixed to pass.
  - Pint, with `declare(strict_types=1)` enforced in every PHP file
  - TypeScript `strict`, and the kit's Vite+ lint and format check (`vp check`), scoped away from `docs/` and `.llm/`
  - `spatie/laravel-data` and `typescript-transformer` 3, generating `resources/js/generated/generated.d.ts` (gitignored, regenerated by `composer check`)
  - `composer check` runs all of it
- [x] **0.4 Local domains spike.** Done on 2026-12-19, and the result is in the port plan's Tenant identification decision.
  - The apex is `briefish.localhost` and tenants are `<tenant>.briefish.localhost`, with the session cookie on `.briefish.localhost`.
  - `*.localhost` resolves to `::1` only on this machine, so the dev server listens on `[::]`, which accepts IPv4 too. `composer dev` does this, taking the port (8300) from `APP_URL`.
  - In Playwright's Chromium and Firefox: a login on the apex works on two tenant subdomains, a CSRF-protected post from a subdomain is accepted, and logging out on one subdomain ends the session everywhere.
  - Playwright's WebKit can't run on this machine yet: it needs system libraries (`sudo npx playwright install-deps webkit`). Safari matters for Mac users, so this is a prerequisite for Stage 2 if the lanes are to cover WebKit.
- [x] **0.5 Project skills.** `.llm/skills/project/SKILL.md` covers running the app, the services, the checks and the User/Member naming rule, and `.llm/skills/linting/SKILL.md` covers the checks. Laravel Boost is installed for Claude Code only. `CLAUDE.md` holds project overrides above Boost's generated guidelines: comments, `docs/specs`, and replacing the kit's Fortify flows.
- [x] **0.6 README.** Setup steps for a fresh clone.

**Exit criteria:** a fresh clone, following the README, ends with `composer check` passing and the welcome page served on a tenant-style subdomain.

## Stage 1: Backend multi-tenant core

**Goal:** a backend-only multi-tenant app. Tenants can be provisioned. People can log in, enter a tenant, be given roles and be managed, and both isolation boundaries (tenant and brand) are enforced. A Pest suite proves the security rules and every function at this level.

"Backend only" means routes, middleware, controllers, actions, policies, jobs, commands and emails. Controllers return Inertia responses, and tests assert their props and component names without React pages existing; page-existence checks are turned off in tests. There is no UI work. The starter kit's auth pages are removed, not adapted.

### Decided for Stage 1

Decided on 2026-12-19 and recorded in the port plan's Stack table and [Creating tenant databases](LARAVEL_PORT_PLAN.md#creating-tenant-databases).

| Question | Decision | Why |
|---|---|---|
| How much of Fortify to keep | Our own small actions for email-first login, code login, password login and code-based reset. Fortify stays only if something useful is left after that, such as password confirmation. **Outcome (1.7): nothing was left, so Fortify is removed.** | Fortify's password reset is link-based, and its login isn't email-first. The design rules out both. |
| Impersonation package | Our own small service, not `lab404/laravel-impersonate` | The flow is specific to Briefish: a one-time link for a private window, the Tenant Admin limits, audit entries, and a session shared across subdomains. The package would cover only the session-swap part. |
| Audit log storage | Our own two tables (landlord and tenant), made append-only by a Postgres trigger that refuses `UPDATE` and `DELETE` | `spatie/laravel-activitylog` records model changes and its rows can be edited. P-58 asks for security events that can't be edited. |
| Tenant database names | `tenant_<subdomain>`, e.g. `tenant_acme`. Subdomains are at most 33 characters of `[a-z0-9-]`. A rename is a manual procedure that also renames the database. | Easy to see which database is which. Renames will be very rare. The Cloud API limits names to 40 characters. |
| Test database strategy | Decided in slice 1.2, after measuring both options | See slice 1.2 |

### Slices

- [x] **1.1 Behaviour spec.** Write `docs/specs/01-tenancy-auth-people.md`, covering the inventory rows in `01-auth-tenancy-shell.md` and the people, roles and brand-access parts of `02-people-roles-brands.md` that fall in this stage. It lists every rule with its test. Reviewed before 1.2 starts. *Reviewed 2026-12-19.*
- [x] **1.2 Connections and test harness.** Done 2026-12-19.
  - `landlord` (the default) and `tenant` connections, and `spatie/laravel-multitenancy` 4.4 in multi-database mode, with our own `SwitchTenantDatabase` task
  - **a guard Spatie doesn't have:** with no current tenant, Spatie leaves the tenant connection with no database name, and Postgres then connects to a database named after the role, which may exist. Our task makes any use of the tenant connection without a current tenant throw `NoCurrentTenant` instead (C3).
  - tenant databases are `<prefix>tenant_<subdomain>`, with the prefix from `TENANT_DATABASE_PREFIX` (`briefish_` in dev)
  - a Pest architecture test that every model declares its connection (C1), and a schema test for `tenant_id` (C2)
  - test databases: a landlord plus `acme` and `zenith`, created and migrated once per process, named per process for `--parallel` (`briefish_test3_tenant_acme`)
  - tests-only tenant migrations and a `TestWidget` model in `tests/Fixtures`, for proving tenancy mechanics before real tenant models exist
  - helpers `tenant('acme')` and `inTenant('acme', fn () => ...)`
  - **test reset decided: snapshot and restore.** After building the databases, the harness keeps a copy of every row. Before each test it truncates and refills only the databases the previous test wrote to. Measured: about 16 ms per database written, nothing for a test that only reads, 56 ms when a test writes to the landlord and both tenants. Per-test transactions would cost 0.25 ms but can't work here: Spatie purges the tenant connection on every switch, which drops the open transaction, and later writes would then persist between tests. If the restore gets slow as tables are added, it can be narrowed to the tables a test wrote to.
- [x] **1.3 Base seed (personas).** `Database\Seeders\BaseWorldSeeder` builds the standard world. Pest uses it from 1.4, and it becomes the base seed for the Playwright lanes in Stage 2, so the people in unit tests and acceptance tests are the same. The people are listed in the [spec](specs/01-tenancy-auth-people.md#base-seed). **Decided: the seed grows with each slice** instead of being built in one go, so each part is seeded by the slice that adds its tables:
  - 1.4: accounts, memberships and member rows for `acme` and `zenith`, including the pending invitation, the invited person and the closed account
  - 1.5: the template tenant, and the tenants made by provisioning instead of by the test harness
  - 1.9: roles. 1.10: brands, grants and the archived brand. 1.11: self-signup domains.
- [x] **1.4 Landlord identity.** Users (uuid, lower-cased unique email, name, nullable password, Superuser flag, closed state), `user_identities` (empty until SSO, matched on provider + `tid` + `oid`), and memberships (which tenants a user may enter, pending or active, last entered). An artisan command creates a Superuser. A platform-level guard keeps at least one Superuser.
  - a check constraint keeps emails lower-case and trimmed in the database as well as in the model
  - the tenant `members` table, whose id is the account's id. An architecture test keeps tenant models from referring to `User`.
  - `user:create-superuser` and `user:revoke-superuser`. They aren't audited yet; 1.13 adds that (X1, A3).
- [x] **1.5 Tenants and provisioning.**
  - the tenant model with status (provisioning, active, failed, deactivated, deleted), template and demo flags, subdomain and database name
  - subdomain validation: length, characters, and reserved names such as `www`, `app`, `api`, `admin` and `mail`
  - the `TenantDatabaseCreator` interface with the SQL driver. The Cloud API driver waits for the Stage 3 checks.
  - the `ProvisionTenant` job: create the database, migrate, seed system rows from enums, copy defaults from the template tenant. Safe to re-run after a failure at any step.
  - the template copy mechanism, keeping uuids. In this stage it copies only the tables that exist so far, and each later stage adds its own tables to the copy.
  - commands to migrate tenants one at a time and to report each tenant's migration status
  - deactivate, delete (soft), restore and purge as services with artisan commands. The System Settings UI comes in Stage 2.
  - purge drops the database, removes the tenant's files and cache entries, removes its landlord rows, and closes accounts left with no tenant
  - done as: `TenantProvisioner` runs the steps in `TenantProvisioner::STEPS` (create the database, migrate, copy the template's tables) under a lock, and records a failure on the tenant instead of throwing. Template tables are listed in `config/tenancy.php`, parents first.
  - **Decided:** `tenant:create` refuses a subdomain whose database already exists, because a database left behind would hand its old rows to the new tenant. `tenants:fresh --seed` (refused in production) drops the dev tenant databases and rebuilds the world.
  - **Decided:** provisioning a tenant fails until the template tenant is active, so a new tenant never silently starts without its defaults.
  - **Decided:** `tenants:migrate` includes deleted and deactivated tenants, so a restored tenant has an up-to-date schema.
  - the base seed now provisions template, acme and zenith through the real provisioning, and the test harness uses it. After each test the harness drops any tenant database other than those three, and any table a test created.
  - roles are seeded by provisioning from 1.9. Purge clears email domains (from 1.11) and impersonation tokens (from 1.12); cache entries came with 1.6. The lifecycle commands aren't audited until 1.13 (T13).
  - `CloseAccount` came forward from the accounts work, because purge needs it. It ends sessions; deleting codes and impersonation tokens joins it with those tables.
- [x] **1.6 Tenant context.**
  - switch tasks for the database, cache prefix, filesystem prefix, the `spatie/laravel-permission` cache and rate-limiter keys, plus a helper that builds broadcast channel names (Reverb comes later)
  - queues tenant-aware by default. Landlord jobs are marked explicitly, and a job with no tenant fails rather than running in no tenant or the wrong one.
  - tests: a worker resets the tenant between jobs, a scheduled loop over tenants leaves no tenant current afterwards, and the cache and storage prefixes change with the tenant
  - done as three switch tasks: `SwitchTenantDatabase`, `TenantCache` and `TenantFiles`, plus `TenantChannel::name()`. Queue tenant-awareness is Spatie's: a tenant-aware job that arrives with no tenant id is deleted and throws.
  - **Decided:** the cache prefix is changed in place on the store (`tenant-<tenant id>-`), and a store that can't do that is refused. The rate limiter holds the same store, so its counters are per tenant with no task of their own. The database and Redis stores both qualify; the array store doesn't, so **tests now use the database cache store**.
  - **Decided:** the `tenant` disk is the disk named by `TENANT_FILES_DISK` (default `local`) with its root moved to `tenants/<tenant id>`. Local and S3 disks both support `root`, so no extra Flysystem package is needed. With no tenant current the disk throws, as the tenant database does.
  - purge now clears the tenant's cache entries (database store only; another store would need its own way to delete by prefix).
  - the `spatie/laravel-permission` cache came with 1.9, when the package was installed.
- [x] **1.7 Auth on the apex domain.**
  - email first, then an emailed 6-digit code or a password
  - the same response whether or not the address has access
  - password reset by emailed code, then a normal login with the new password
  - minimum password length 10
  - rate limits on every auth route
  - 48-hour idle timeout
  - return to the page originally asked for
  - logout
  - the session cookie on the parent domain
  - tests for enumeration-safe responses, code expiry and single use, the rate limits, and that closed accounts can't log in
  - remove what the starter kit's Fortify setup brought: registration, email verification, 2FA, passkeys, its password reset, `remember_token`, `email_verified_at`, the two-factor and passkeys migrations, `password_reset_tokens`, and the kit's auth tests and pages
  - done as: routes in a `Route::domain()` group on the apex, controllers in `app/Http/Controllers/Auth`, and the logic in `app/Auth` (`LoginCodes`, `AccountAccess`, `CompleteLogin`, `LoginDestination`, `Sessions`). Changing your own password (S5, S6) came in too, at `PUT /profile/password`.
  - codes are stored as an HMAC of purpose, email and code, keyed with the app key. The code email is a queued Mailable marked as a landlord job, so it is sent with no tenant current.
  - **Decided:** password reset and password change take the new password once, with no confirmation field. A typo is fixed by resetting again.
  - **Decided:** password login doesn't check "has access" (the spec only asks that of codes). Someone with a password but no enterable tenant logs in to an empty picker.
  - **Decided:** tests use the database session driver, so ending sessions, idle expiry and logout are tested as they run in production. `Tests\Support\Browser` acts as one browser: it keeps its cookies and starts each request with nothing in memory.
  - left for later: sign-up codes (SU2) and the Mailpit test come with 1.11. The profile page itself (X4) comes with 1.11.
- [x] **1.8 Entering a tenant.**
  - the tenant finder reads the subdomain and checks membership on every request
  - refused: non-members, and tenants that are provisioning, failed, deactivated or deleted. The template tenant is refused to everyone except Superusers.
  - the tenant picker on the apex domain, with the last-used tenant preselected; the user must choose at every login
  - a Superuser enters any tenant, and each entry is audited
  - tests: changing the URL never reaches a tenant you don't belong to, and two tenants open in two tabs with one session each act on their own tenant
  - done as: our own `EnterTenant` middleware on a `{tenant}.<apex>` route group (Spatie's tenant finder isn't used, because it makes the tenant current before the user is checked). `TenantAccess` holds the rules; `RecordTenantEntry` does the once-per-session bookkeeping and the Superuser's hidden member row (Q1). The tenant home is `GET /` on the tenant domain, page `tenant/home`.
  - `EnterTenant` runs after `auth` and before route-model binding, so bound tenant models load from the right database.
  - after login, a return URL on a tenant domain is kept only if the user may enter that tenant (completes L8). Redirects to a tenant domain use `Inertia::location()`, which works for Inertia and normal requests.
  - picker props are `TenantChoiceData` and `PendingInvitationData`, typed for the frontend through the TypeScript transformer.
  - the Superuser's `tenant.entered` audit entry (E7) comes with the audit log in 1.13.
- [x] **1.9 Roles and permissions.**
  - `spatie/laravel-permission` in the tenant database
  - permissions named from the capability table in the design, kept in a PHP enum
  - the role → permission mapping seeded from code
  - a Superuser `Gate::before` that applies only while a tenant is current
  - a permission-parity snapshot test
  - the permission list for the current member is shared as an Inertia prop, for the future `useCan()`
  - guards: nobody changes their own role, a tenant always keeps one active Tenant Admin, and a role change is one transaction
  - done as: `App\Enums\Permission` and `App\Enums\Role` (whose `permissions()` is the mapping), with Spatie's tables in the tenant database as `TenantRole` and `TenantPermission`. `Member` has the roles. `MemberPermissions` answers for an account in the current tenant; `Gate::before` asks it for any ability that is a `Permission`, and the `permissions` Inertia prop reads the same list. `ChangeMemberRole` holds R6–R8 and P4, with the last-admin check in `TenantAdmins` for removal (P7) to reuse.
  - **Decided:** roles and permissions are synced from code after every tenant migration run (provisioning and `tenants:migrate`), not by writing a migration for each change. A change to the mapping reaches every tenant on the next deploy, and nobody can forget the migration. Permissions dropped from the enum are deleted; roles are never deleted.
  - **Decided:** Spatie's own Gate registration is off (`register_permission_check_method`), because the authenticated model is the landlord `User` and permissions belong to the tenant's `Member`.
  - **Decided:** the last-admin check (R7) locks the `tenant_admin` role row before counting, so two admins demoting each other at the same moment can't both succeed.
  - the permission registrar's in-memory state is reset on every tenant switch by a fourth switch task, `TenantPermissionCache`; its cache entry is per tenant through the cache prefix.
  - the parity snapshot is `tests/.pest/snapshots/Feature/People/RolesTest/`. Pest writes it on the first run; after a deliberate change, update it with `--update-snapshots` and review the diff.
  - refused role changes (R6) are audited with the audit log in 1.13.
  - `DROP DATABASE … WITH (FORCE)` is retried briefly: it can't end an autovacuum worker that has just started on a new database, which showed up as a rare test failure and could also fail a purge.
- [x] **1.10 Brands and brand access.**
  - brands (create, rename, archive; never deleted) and per-member brand grants
  - a reusable brand-scoping concern for brand-owned models, plus Policy helpers. Tenant Admins and Superusers see every brand, and everyone else needs a grant.
  - a brand someone can't see never reveals its name, including in "access denied" responses
  - a throwaway brand-owned test model proves the concern until Projects exist
  - brand configuration (tone of voice and so on) comes in a later stage
  - done as: `Brand` and the `brand_member` grants in the tenant database; `BrandAccess` says who sees what (B2), what may be assigned (B5) and what pickers offer (B6); the `BelongsToBrand` concern gives a brand-owned model its `brand()` relation and the visibility scope. `SetBrandGrants` replaces a member's grants (B7). `BrandController` serves the B1 routes behind `tenant-settings.manage`. The `AssignableBrand` rule is for create and move. The throwaway model is `Tests\Fixtures\Models\TestBrandItem`.
  - **Decided:** visibility is a global scope (`BrandVisibilityScope`) on `Brand` and on every brand-owned model, using the logged-in member. Lists, search and route-model binding are filtered without anyone remembering to, and an unseen item is a plain 404 (B4). With nobody logged in (queued jobs, console) nothing is filtered, because that code acts for the system. `BrandAccess::visibleTo()` checks someone other than the logged-in member.
  - **Decided:** brand management needs `tenant-settings.manage`. A brand someone can't see answers 404 on the management routes too, before the permission check.
  - **Decided:** an archived brand can't be chosen for a new item or a move (B5), even by someone who sees every brand. Items already in it keep it.
  - brand names are unique ignoring case through a `lower(name)` unique index, checked in validation first. Colours are stored as lower-case `#rrggbb`.
  - grants name who granted them (`granted_by`, a member id). The B7 audit entry comes with 1.13; `SetBrandGrants` returns the brands added and removed for it. Setting grants from the People page, behind `people.manage`, comes with 1.11.
  - PHPStan now also analyses `tests/Fixtures`, so the brand concern is checked through the test model that uses it.
- [x] **1.11 People management.**
  - invite a new account (shown as "Invited" until they sign up) and invite an existing account to another tenant (accept or decline)
  - admin-created users with role, brand access, capacity and start day, saved as one transaction
  - edit; remove a member (ends the membership, keeps their name on history, closes the account if no tenant is left)
  - domain self-signup, verified by code, joining as Briefer (P-11)
  - copying profile changes to every tenant the person belongs to
  - the invitation and code emails as Mailables, tested with `Mail::fake` and once against Mailpit
  - done as: actions in `app/Actions/People` (`AddPerson`, `UpdatePerson`, `RemovePerson`, `RespondToInvitation`, with `EnrolInTenant` doing the two-database write of I6 and `MarkMemberRemoved` the tenant side of removal and decline). `PeopleController` serves P1–P8, `EmailDomainController` SU1, `InvitationController` I3 and `ProfileController` X4 on the apex. `DomainSignup` decides and performs self-signup inside the code login. `CopyAccountName` is the tenant-aware job for X5. `BrandAccess::membersWhoCanSee()` is P9 and `PersonReferences` P10.
  - **Decided:** an `ActionRefused` from any request comes back as a validation error on the `action` key (JSON 422 for JSON requests), so pages show refusals like any other form error. It isn't reported to the log.
  - **Decided:** editing a person sends the whole form (role, grants, capacity, start day, freelancer flag); the name is optional. A Tenant Admin may change the name only while the person is invited (Q2); the person themselves and a Superuser always may. The account's name is saved last inside the tenant transaction, so a landlord failure rolls the edit back.
  - **Decided:** a self-signup account is named from its address (`jo.bloggs@` becomes "Jo Bloggs"), since signup asks only for the email; they can change it on their profile.
  - **Decided:** declining an invitation is allowed even when the person is the only (invited) Tenant Admin: it is their own choice. R7 still applies to removal by someone else.
  - **Decided:** P10 keeps the name of someone removed, marked as former, and shows "No longer in this workspace" only for an id with no member row at all. That keeps P7's "their name stays on history".
  - **Decided:** a Superuser's name change isn't copied by X5, because they have no memberships to find their tenants by. Their hidden member rows take the new name when they next enter.
  - removing someone ends their sessions only when it closes their account; otherwise `EnterTenant` refuses them from the next request. Their `last_tenant_id` is cleared if it pointed at the tenant.
  - the Mailpit test (`tests/Feature/Mail/MailpitTest.php`, group `mailpit`) sends the invitation and code emails over SMTP to the local Mailpit and reads them back through its API. It skips itself when Mailpit isn't running, as on CI; `MAILPIT_URL` overrides the API address.
  - auth tests now use `nobody@unlisted.test` as the unknown address, because `acme.test` is acme's signup domain in the base seed.
  - left for later: audit entries for removal (P7), grant changes (B7), refused role changes (R6) and refused additions come with 1.13. Refusing to accept or decline while impersonating (I3) comes with 1.12. Nothing yet stops an admin listing a public mail domain such as `gmail.com`, which would let anyone with an address there join as a Briefer.
- [x] **1.12 Impersonation.**
  - a one-time link (single use, short-lived, audited when issued)
  - the server-side session swap, a banner flag in the shared props, and ending it (audited when started and ended)
  - Tenant Admins can impersonate only non-admins in their own tenant; Superusers can impersonate anyone
  - no nested impersonation
  - done as: `ImpersonationRules` (IM1), `Impersonation` (issuing, using and ending; session keys `impersonation.by`, `.tenant`, `.started_at`), the landlord `impersonation_tokens` table, and `ImpersonationController`. `RefuseWhileImpersonating` (alias `not-impersonating`) guards invitations, profile, password and the impersonation routes. `EndInvalidImpersonation` ends a session past its production limit or whose real person's account is gone or closed. `EnterTenant` and the picker keep the session to its tenant. The `impersonation` shared prop carries the real person's name and, in production, when the session ends.
  - **Decided:** the admin keeps their own session and opens the link in a separate, logged-out window (a private window), so the link works without a login: the token alone identifies the impersonation. It stays protected by being single use, valid for 5 minutes, used only by the confirmation page's POST, and rate-limited (20 tries a minute per IP). Opened in a logged-in window, the confirmation page says so (`replacesSession`) and going ahead replaces that session.
  - **Decided:** the link is issued as JSON (`url`, `expiresAt`), for Stage 2 to fetch with `useHttp` and show to the admin.
  - **Decided:** ending logs out only the impersonating window; the admin's own session is untouched. Starting records a login event of method `impersonation` for the target but doesn't change their "last login".
  - **Decided:** only members who could enter themselves can be impersonated: an invited member with an active membership can, someone with a pending invitation can't.
  - **Found:** middleware appended to the `web` group runs after `auth` and `EnterTenant`, because priority sorting moves those forward. `EndInvalidImpersonation` is in the priority list just before authentication for that reason; a test catches the order.
  - the rules are checked again when the link is used, since either person may have changed in the 5 minutes.
  - audit entries (refusals, issuing, starting, ending, and `impersonator_user_id` on every entry) come with 1.13.
- [ ] **1.13 Audit log.** The landlord and tenant tables, the writer service, append-only enforcement in the database, and entries for everything in this stage that P-58 lists. Refused attempts are logged too. A test proves that an `UPDATE` or `DELETE` on an audit row fails.
- [ ] **1.14 Security review.** Run the `security-review` and `code-review` skills over the whole stage and go through the port plan's Security table for the items that apply now (M1, M3, M4, M10, H3c). Fix what they find, then complete the isolation suite below.

### Exit criteria

The isolation and security suite passes and covers at least:

- [ ] every model declares its connection, and no tenant table has a `tenant_id` column
- [ ] a tenant model fails when no tenant is current
- [ ] a member of `acme` can't reach `zenith` by changing the subdomain, by any route
- [ ] the template tenant and tenants that are deactivated, deleted or still provisioning can't be entered
- [ ] a job runs in the tenant that dispatched it, and a worker resets the tenant between jobs
- [ ] cache, storage, permission-cache and rate-limiter keys differ per tenant
- [ ] brand isolation holds for the test model: lists, direct links and error messages
- [ ] role guards (own role, last Tenant Admin, last Superuser) and their all-or-nothing behaviour
- [ ] the permission-parity snapshot
- [ ] login answers the same for unknown, closed and valid addresses, and the auth rate limits work
- [ ] the impersonation rules, and the audit entries for every audited action
- [ ] provisioning succeeds from a clean state and after a failure at each step

Also:

- [ ] `composer check` is green, and Larastan has no baseline
- [ ] provisioning, migration status, deactivate, delete, restore and purge all work from the command line against the local Postgres
- [ ] the spec in `docs/specs/` matches what was built

## Stage 2: App shell and the e2e harness

**Goal:** the first real UI on top of Stage 1, and the Playwright harness that every later stage extends. Outlined here; detailed when Stage 1 ends.

- the app shell: navbar, user menu with the tenant switcher and pending invitations, impersonation banner, Refresh button, and the spinner-and-dimmer component the design requires everywhere
- the login pages, the tenant picker, Profile with Preferences, Tenant Settings → People and Brands, and System Settings → Tenants and Accounts
- the Playwright harness, following `.llm/skills/e2e-testing`:
  - lanes named by area
  - the Stage 1 personas as the base seed, with extra seeders that a lane can turn on
  - a helper library
  - seeding through a test-only artisan command or endpoint that refuses to run in production (with a test that proves it)
  - login codes read from Mailpit
- first lanes: `auth`, `tenancy`, `people`, `impersonation`
- **To ask the product owner when we get here** (as the e2e skill asks): how parallel lanes get their own backend and database on one machine. One possible approach to discuss: each lane runs its own `artisan serve` port and its own set of databases with a lane prefix, all on the one Postgres container.

## Stage 3: First Cloud deployment

Outlined here; detailed when Stage 2 ends. It can run alongside Stage 4.

- a Laravel Cloud Dev environment with a wildcard domain
- run the port plan's three checks on creating tenant databases and choose the production driver (SQL or Cloud API). Build the Cloud API driver if it is needed.
- confirm the session cookie, subdomains and queue workers behave as they do locally
- try preview environments as a place to run e2e lanes later
- **Valkey as the cache** (decided 2026-12-19) in staging and production, which affects:
  - `TenantCache::forget()`, used by purge, supports only the database store. Add a Valkey branch that deletes the tenant's keys with `SCAN MATCH tenant-<id>-*` and `DEL`, and its cache locks.
  - the store must keep `setPrefix()` working (Laravel's Redis store does), since the tenant cache switch refuses a store without it. Run the cache and rate-limiter isolation tests against Valkey once, for example with Valkey added to `docker/dev/compose.yaml`.
  - choose whether sessions stay in the database (needed for ending a user's other sessions by deleting their rows) or move to Valkey, which would need another way to find a user's sessions. Keeping them in the database is the simpler default.

## Stage 4 onwards: domains

Each domain follows the port plan's Phase 3 steps: spec, schema and models, backend, pages, Pest and Playwright tests, then a check against the reference app. The order follows what depends on what:

1. **Tenant configuration and reference data**: system values (enums with `system_key` rows), the template-tenant defaults, the working day, date format, languages, work types, task statuses, project types, sizes, regions, logo
2. **People, continued**: skills library, user tags (P-05), capacity and start day in use
3. **Field Library** and the brief template
4. **Projects, Milestones and Tasks**, with archiving, the Task List and the Task Card designer
5. **Scheduling**: porting the schedule engine and its unit tests, bookings, the Calendar, the Gantt, the alert icon
6. **Time registration**, the prompt (first use of Reverb) and its emails
7. **Briefs** and their lifecycle
8. **Messaging and notifications**: threads, direct messages, the bell, digest emails
9. **Files and proofing**: S3, signed URLs, versions, annotations, sequences, external links
10. **AI platform**: the gateway, the model catalogue and prices, credits and ledger, rate limits, recorded fixtures, cost reconciliation and platform alerts
11. **AI modules**: De-Briefer, Maistro, GhostwrAIter, the Brand knowledge builder
12. **Reports**
13. **Demo data**: seed and reset for demo tenants

This order will be reviewed at the end of Stage 2.

## Status

| Stage | State |
|---|---|
| 0 Skeleton | Done |
| 1 Backend core | 1.1–1.12 done; 1.13 next |
| 2 Shell and e2e harness | Outline |
| 3 First Cloud deployment | Outline |
| 4+ Domains | Outline |
