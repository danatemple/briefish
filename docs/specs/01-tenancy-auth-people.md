# Spec 01: Tenancy, auth and people

*Stage 1 of [BUILD_PLAN.md](../BUILD_PLAN.md). Reviewed 2026-12-19: every question answered as recommended, except Q7.*

This is the behaviour spec for Stage 1: the backend multi-tenant core. It turns the design, the port plan and the inventory rows below into rules, and gives each rule the tests that prove it. Where the design leaves a choice open, the spec makes one and lists it under [Questions for review](#questions-for-review).

Stage 1 has no UI. Every rule here is enforced and tested on the server. Stage 2 adds the pages.

## Contents

- [Scope](#scope)
- [Words used here](#words-used-here)
- [Data model](#data-model)
- [Starter kit removal](#starter-kit-removal)
- Rules and tests: [Tenants](#tenants) · [Tenant context](#tenant-context) · [Login](#login) · [Sessions and passwords](#sessions-and-passwords) · [Entering a tenant](#entering-a-tenant) · [Roles and permissions](#roles-and-permissions) · [Brands](#brands) · [People](#people) · [Invitations and self-signup](#invitations-and-self-signup) · [Accounts and profile](#accounts-and-profile) · [Impersonation](#impersonation) · [Audit log](#audit-log)
- [Routes](#routes)
- [Base seed](#base-seed)
- [Test approach](#test-approach)
- [Questions for review](#questions-for-review)

## Scope

### Inventory rows covered

| Rows | What Stage 1 does with them |
|---|---|
| AUTH-01–04, AUTH-06, AUTH-07, AUTH-09–12 | Login, sessions, sign out, passwords, login events. AUTH-08 (session-expired prompt) is UI: Stage 2 builds it on the 401/419 responses defined here. |
| AUTH-05 | Replaced: no email link carries a token (see [Invitations](#invitations-and-self-signup)) |
| AUTH-16, NEW-04 (01) | Only the `user_identities` table, so SSO can be added later |
| ONB-01–10, NEW-01, NEW-02 | Invitations, self-signup, memberships, tenant choice, Superuser entry, removal |
| ACCT-01, ACCT-03–07 | Account closure, impersonation, the audit log, profile data |
| TEN-01, TEN-03, TEN-05–09, NEW-03 (01) | Tenant isolation, provisioning, the template tenant, lifecycle. TEN-09 is only the demo flag; seeding demo data is a later stage. |
| PPL-01, PPL-02, PPL-04–08, PPL-10, PPL-11, PPL-14, PPL-16 | The People backend: list, search, add, edit, freelancer flag, capacity, start day, impersonation, removal |
| ROL-01–03, ROL-06, ROL-10, ROL-13, ROL-14, FRB-01, FRB-04 | Roles, permissions, guards, the permission-parity snapshot, the base seed |
| BRD-01, BRD-04–07, NEW-03 (02) | Brands, brand grants and the brand-isolation mechanism |
| NEW-07 (01) | The app name comes from `APP_NAME` everywhere: emails and page titles |

### Not in Stage 1

- **Pages and the app shell** (SHELL-*, AUTH-08, NEW-05, NEW-06, NEW-08, NEW-09): Stage 2.
- **System Settings over HTTP.** Stage 1 builds the tenant lifecycle as services with artisan commands. Stage 2 adds the screens and their routes.
- **The tenant audit-log screen and the Superuser's audit viewer:** Stage 2. Stage 1 writes the entries and has a query service for them.
- **Avatars** (needs file storage), **skills** (SKL-*), **user tags** (P-05), **brand configuration and wording** (BRD-02, BRD-03): later stages.
- **Brand-aware person pickers** (PPL-13): the rule is in [People](#people), but the pickers come with the items they assign.
- **Direct messages** (PPL-09): the messaging stage.
- **SSO login:** after v1.

## Words used here

| Word | Meaning |
|---|---|
| **Apex domain** | `briefish.localhost` locally, the bare app domain in production. Login, the tenant picker, the profile and (later) System Settings live here. |
| **Tenant domain** | `<subdomain>.<apex>`. Everything inside a tenant lives here. |
| **User** | An account, in the landlord database: email, password, Superuser flag, SSO identities. What `auth()->user()` returns. |
| **Membership** | A landlord row saying a user may enter a tenant: pending (invited to a tenant while already having an account, and not yet accepted) or active. |
| **Member** | The person inside one tenant, in that tenant's database: role, freelancer flag, capacity, start day, brand grants. Its id is the user's id. |
| **Current tenant** | The tenant whose database the request or job is connected to. Set only from the request's host, or from the tenant a job was dispatched in. |
| **Current member** | The logged-in user's member row in the current tenant. |
| **Superuser** | A user with the Superuser flag. Not a member of any tenant by role, but can enter any tenant (see [Entering a tenant](#entering-a-tenant)). |

## Data model

uuid primary keys (Laravel's ordered UUIDv7) and `timestamptz` timestamps throughout. Landlord and tenant tables refer to each other by uuid without foreign keys. Columns are indicative; the migrations may refine them.

### Landlord database

| Table | Columns | Notes |
|---|---|---|
| `tenants` | id, name, subdomain (unique), database (unique), status (`provisioning`, `failed`, `active`, `deactivated`), is_template, is_demo, provisioning_error, provisioned_at, deleted_at, timestamps | Soft deletes. Status and deletion are separate, so a restore returns the tenant to its previous status. |
| `users` | id, email (unique, lower-case), name, password (nullable), is_superuser, email_digest (bool, default true), last_tenant_id, last_login_at, closed_at, closed_by, timestamps | No `remember_token`: there is no "remember me" (see [Sessions](#sessions-and-passwords)). `email_digest` is the Profile preference from P-44. |
| `user_identities` | id, user_id, provider, provider_tenant (Entra `tid`), provider_subject (Entra `oid`), timestamps | Unique on (provider, provider_tenant, provider_subject). Empty until SSO. |
| `memberships` | id, user_id, tenant_id, status (`pending`, `active`), invited_by, accepted_at, last_entered_at, timestamps | Unique on (user_id, tenant_id). Removing a person deletes the row. Their member row in the tenant keeps the history. |
| `tenant_email_domains` | id, tenant_id, domain (unique), created_by, timestamps | Self-signup domains. In the landlord because login on the apex domain must find the tenant before any tenant is current. |
| `auth_codes` | id, email, purpose (`login`, `password_reset`, `signup`), code_hash, expires_at, attempts, consumed_at, created_at | One live code per (email, purpose): issuing a new one consumes the old one. |
| `impersonation_tokens` | id, token_hash, issued_by, target_user_id, tenant_id, expires_at, consumed_at, created_at | |
| `login_events` | id, user_id, method (`code`, `password`, `impersonation`), ip, user_agent, created_at | Feeds "last login" and later reporting |
| `audit_log` | id, occurred_at, actor_user_id, impersonator_user_id, tenant_id, action, subject_type, subject_id, outcome (`succeeded`, `refused`), ip, user_agent, context (jsonb) | Platform events. Append-only (see [Audit log](#audit-log)). |
| `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` | Laravel's standard tables | `sessions.user_id` lets account closure end every session the user has. |

### Tenant database

| Table | Columns | Notes |
|---|---|---|
| `members` | id (= user id), name, email, status (`invited`, `active`, `removed`), kind (`person`, `superuser`), is_freelancer, capacity_hours (nullable: tenant standard), start_on, joined_at, removed_at, timestamps | `name` and `email` are copies for display, search and history. A `superuser` member exists only so that tenant rows can name a Superuser who acted there (see Q1). It isn't listed, assignable or scheduled. |
| `brands` | id, name, colour, archived_at, timestamps | Name unique per tenant, ignoring case |
| `brand_member` | brand_id, member_id, granted_by (member id), created_at | Primary key on (brand_id, member_id) |
| `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` | `spatie/laravel-permission`, with uuid morph keys | The models are subclassed to use the tenant connection. The teams feature is off. |
| `audit_log` | as the landlord table, without tenant_id | Tenant events |

`users` and `members` never join: they are in different databases. Code inside a tenant uses `Member`. An architecture test stops tenant models from relating to `User`.

## Starter kit removal

The kit's auth is replaced, not adapted:

- Fortify, passkeys, two-factor authentication, registration and email verification are removed, together with their routes, actions, config, migrations, tests and React pages.
- The kit's profile and security settings pages go too. Their replacements are in [Accounts and profile](#accounts-and-profile).
- What remains of the frontend is just enough for `npm run build` and `tsc` to stay green. Inertia responses from Stage 1 controllers name page components that Stage 2 will create. Tests don't require the page files to exist (`inertia.testing.ensure_pages_exist` is off).

## Tenants

| ID | Rule | Tests |
|---|---|---|
| T1 | A subdomain is 2–33 characters of `[a-z0-9-]`, doesn't start or end with `-`, and isn't reserved: `www`, `app`, `api`, `admin`, `mail`, `static`, `assets`, `system`, `template` (the template tenant is created by its own command, which bypasses this). | valid and invalid subdomains; each reserved name refused |
| T2 | A tenant's database is named `<prefix>tenant_<subdomain>`, with hyphens kept. The prefix comes from config (empty in production), so dev, test processes and e2e lanes each have their own set. | name built from the prefix; two prefixes never collide |
| T3 | `tenant:create <subdomain> <name> [--demo]` inserts the tenant as `provisioning` and dispatches `ProvisionTenant`. The tenant can't be entered until it is `active`. A subdomain used by any tenant, deleted or not, is refused, and so is one whose database already exists, so a leftover database never hands its rows to a new tenant. | creating returns a provisioning tenant; entry refused while provisioning; taken subdomain and existing database refused |
| T4 | `ProvisionTenant` runs these steps in order, and each step checks whether it has already been done: create the database (if missing), run tenant migrations, seed roles and permissions from code, copy defaults from the template tenant, then mark the tenant `active` with `provisioned_at`. | full run from clean; for each step, a run that fails at that step leaves status `failed` with the error, and a re-run completes |
| T5 | `tenant:provision <subdomain>` re-runs provisioning for a `failed` or `provisioning` tenant. It refuses an `active` tenant. | re-run after failure; refusal for active |
| T6 | The template tenant (subdomain `template`, `is_template`) is created by `tenant:create-template` and provisioned without the copy step. Only one can exist. | created once; a second attempt refused |
| T7 | The copy step copies each registered template table into the new tenant, keeping uuids so references between copied rows still hold. Stage 1 provides the mechanism and a test table; later stages register their own tables. Provisioning fails while the template tenant is missing or not active. | rows and their references arrive intact; a re-run doesn't duplicate rows; no template means failed |
| T8 | `tenant:rename <subdomain> <name>` changes the display name only. Changing a subdomain is a manual procedure, documented in the runbook, which also renames the database. | rename; subdomain unchanged |
| T9 | `tenant:deactivate` and `tenant:reactivate` switch between `active` and `deactivated`. | members refused while deactivated (see E3); allowed again after reactivation |
| T10 | `tenant:delete` soft-deletes; `tenant:restore` brings it back with its previous status. A deleted tenant can't be entered by anyone. | entry refused after delete; restored tenant enterable again |
| T11 | `tenant:purge <subdomain>` works only on a deleted tenant, and asks for the subdomain to be typed again. It drops the database, deletes the tenant's files and cache entries, its memberships, email domains and impersonation tokens, then the tenant row. Accounts left with no membership (other than Superusers) are closed (X3). | refused for a tenant that isn't deleted; after purge the database, files, cache keys and landlord rows are gone; an account left with no tenant is closed, one with another tenant isn't |
| T12 | `tenants:migrate` migrates tenant databases one at a time and stops at the first failure, saying which tenant failed. It covers active and deactivated tenants, deleted or not, so a restored tenant is up to date. `tenants:status` lists each tenant's pending migrations. | a deliberately broken migration stops the run and leaves earlier tenants migrated; status reports both states |
| T13 | Every lifecycle command writes a landlord audit entry (A3). | entry per command |

## Tenant context

| ID | Rule | Tests |
|---|---|---|
| C1 | Every model uses either the landlord or the tenant connection, explicitly. | architecture test over `app/Models` |
| C2 | No tenant table has a `tenant_id` column. | schema test over a migrated tenant database |
| C3 | Using a tenant model when no tenant is current throws an error. It doesn't fall back to any database. | query with no current tenant |
| C4 | Making a tenant current switches: the tenant database connection, the cache prefix, the storage path prefix (`tenants/<tenant id>/`), the `spatie/laravel-permission` cache key, and the rate-limiter key prefix (the limiter uses the cache store, so it follows the cache prefix). A helper builds broadcast channel names that include the tenant id. With no tenant current, the tenant disk and the channel helper throw, as the tenant database does. | each value before, during and after switching between two tenants |
| C5 | Jobs are tenant-aware by default: a job dispatched while a tenant is current runs with that tenant current. Landlord jobs are marked explicitly. A tenant-aware job dispatched with no current tenant fails instead of running. | dispatch from acme runs in acme; dispatch with no tenant fails; a landlord job runs with no tenant |
| C6 | A queue worker forgets the tenant between jobs. | two jobs for different tenants on one worker; a landlord job after a tenant job sees no tenant |
| C7 | A loop over tenants (scheduled work, `tenants:migrate`) leaves no tenant current when it ends, including after an exception. | state after a normal loop and after a loop that throws |

## Login

All login routes are on the apex domain. Email addresses are trimmed and lower-cased everywhere.

"Has access" means: the account exists, isn't closed, and is a Superuser or has at least one membership (pending or active) in a tenant that is enterable. An address with no account, at a domain in `tenant_email_domains`, can sign up (SU2).

| ID | Rule | Tests |
|---|---|---|
| L1 | Step 1 takes only the email and offers two ways on: a code or a password. Its response is the same for every address. | identical responses for an unknown, a closed, a no-access and a valid address |
| L2 | Asking for a code always answers "If this address has access, we've sent a code". A code is sent only if the address has access or can sign up. The email is sent from the queue, so the response takes the same time either way. | code sent only for an address with access; same response and status for all four kinds of address; mail queued |
| L3 | A code is 6 digits, stored hashed, valid for 15 minutes and usable once. Asking again replaces the earlier code. After 5 wrong attempts the code is dead. | expiry; single use; a replaced code no longer works; the 6th attempt fails even with the right code |
| L4 | A correct code logs the user in. An unknown, wrong, expired or used code gets the same error. | each case gives the same error |
| L5 | Password login checks the password against the account and gives "Wrong email or password" for every failure, including accounts with no password and closed accounts. | wrong password, no password, closed account, unknown address all give the same error |
| L6 | Rate limits (keys include the email and the IP): asking for codes, 1 per minute and 5 per hour per email; checking codes, 10 per minute per IP; password attempts, 5 per minute per email and IP; password-reset requests as for codes. Hitting a limit answers 429 without saying whether the address exists. | each limit trips; a limit on one email doesn't block another |
| L7 | A successful login regenerates the session, sets `last_login_at` and writes a login event. | session id changes; event written with method |
| L8 | After login the user goes to the page they originally asked for, if that was a path on the apex or on a tenant domain they may enter. Anything else, including other hosts and `//` paths, goes to the default: the tenant picker, or straight into the only tenant (E5). | intended tenant URL kept; foreign host and `//evil` refused |
| L9 | A logged-in user visiting the login page is sent on as in L8. | redirect |
| L10 | Logout ends the session (on every subdomain, as it is one session) and lands on the login page. Other browsers stay logged in. | session invalid on apex and tenant domains; a second session of the same user survives |

## Sessions and passwords

| ID | Rule | Tests |
|---|---|---|
| S1 | Sessions are stored in the database, the cookie is on the parent domain (`.briefish.localhost` locally), and a session ends after 48 hours without a request. There is no "remember me". | cookie domain; a session idle for 48 hours is refused; activity extends it |
| S2 | When a session has ended, an Inertia request (and one that fails CSRF because its session is gone) gets a 401 that Stage 2 turns into the "log in again" prompt, keeping the person's place. A normal browser request is redirected to login with the intended URL. | Inertia request after expiry gets 401; CSRF failure after expiry gets 401; normal request redirected |
| S3 | A new password must be at least 10 characters (Laravel's `Password` rule; see Q10 for the breach check). | 9 characters refused; 10 accepted |
| S4 | Password reset: the user asks for a reset code by email (same answer for every address, as L2), then sends the email, the code and the new password. The password is set, every session of that user ends, and the user is **not** logged in: they log in with the new password. | reset works; old sessions end; not logged in afterwards; wrong or expired code refused with the generic error |
| S5 | Changing your own password needs the current one. A user who has never set a password can set one only within 15 minutes of logging in by code. | current password required; first password allowed after a code login, refused 15 minutes later |
| S6 | Changing a password ends the user's other sessions. | other session refused afterwards |

## Entering a tenant

A request on a tenant domain is handled in this order: find the tenant from the host, check the user may enter it, make it current.

| ID | Rule | Tests |
|---|---|---|
| E1 | The tenant is found only from the host. No request data (header, query, body, session) can choose or change it. | a request to acme carrying zenith's id anywhere still acts on acme |
| E2 | A guest on a tenant domain is redirected to login on the apex, keeping the intended URL. | redirect |
| E3 | A user may enter if the tenant is `active`, not deleted, not the template, and either (a) the user has an active membership and their member row isn't removed, or (b) the user is a Superuser. A Superuser can also enter the template tenant, and a deactivated tenant (Q4). | each combination of tenant state × kind of user |
| E4 | Every refusal, including an unknown subdomain, answers 404 with the same body, so nobody can learn which tenants exist or who is in them. | unknown subdomain, non-member, removed member, pending member, deactivated, deleted, provisioning and failed all give the same 404 |
| E5 | The tenant picker (apex) lists the tenants the user may enter, with the last-used one marked, and pending invitations separately. A user with exactly one enterable tenant and no pending invitations goes straight into it. Superusers always get the picker, with every enterable tenant. | lists for a one-tenant user, a two-tenant user, a user with a pending invitation, and a Superuser |
| E6 | Entering a tenant sets `last_tenant_id`, and `memberships.last_entered_at` at most once per session per tenant. A member's first entry turns them from `invited` to `active` and sets `joined_at`. | first entry activates the member; later entries don't change `joined_at` |
| E7 | A Superuser entering a tenant writes a `tenant.entered` entry to that tenant's audit log, once per session per tenant. On first entry their `superuser` member row is created, or its name refreshed. | one entry per session; member row created and never listed |
| E8 | Two tenants open in two tabs on one session each act on their own tenant. | interleaved requests to acme and zenith with one session write to the right databases |
| E9 | A member whose membership ends, or a tenant that is deactivated or deleted, is refused from the next request on. Nothing is cached in the session that would let them in. | remove a member mid-session; deactivate mid-session |

## Roles and permissions

Roles: `briefer`, `creator`, `planner`, `tenant_admin`. Each member has exactly one. Superuser is the account flag, not a role.

Permissions follow the capability table in the design. Each is a case of a PHP enum and is seeded from code. Most aren't used until later stages, but they are all seeded now so that the parity snapshot covers the whole table from the start.

| Permission | Briefer | Creator | Planner | Tenant Admin | Design row |
|---|---|---|---|---|---|
| `briefs.create` | ✓ | | ✓ | ✓ | Create, edit and submit own Briefs; answer De-Briefer questions on them |
| `briefs.process` | | | ✓ | ✓ | Run De-Briefer on any Brief, accept, run Maistro, create Projects |
| `projects.view` | ✓ | ✓ | ✓ | ✓ | See Projects in granted brands (Briefer read-only) |
| `tasks.view` | | ✓ | ✓ | ✓ | See Tasks in granted brands (freelancer limit is a policy rule) |
| `work.edit` | | | ✓ | ✓ | Edit any field on a Task or Project |
| `tasks.work-own` | | ✓ | ✓ | ✓ | On own assigned Tasks: status, remaining time, assets, comments |
| `work.archive` | | | ✓ | ✓ | Archive Projects and Tasks |
| `milestones.prioritise` | | | ✓ | ✓ | Reorder milestone priority |
| `calendars.view-others` | | | ✓ | ✓ | See other people's calendars |
| `bookings.manage-own` | ✓ | ✓ | ✓ | ✓ | Book own unassignable time |
| `bookings.manage-others` | | | ✓ | ✓ | Book anyone's, including all-in-tenant |
| `schedule.pin` | | | ✓ | ✓ | Pin and drag tasks |
| `time.register` | | ✓ | ✓ | ✓ | Register time |
| `time.view-others` | | | ✓ | ✓ | See other people's registrations |
| `reports.view-own` | | ✓ | ✓ | ✓ | Own hours |
| `reports.view` | | | ✓ | ✓ | Reports |
| `ai.ghostwriter` | | ✓ | ✓ | ✓ | GhostwrAIter |
| `proofs.send` | | ✓ | ✓ | ✓ | Send proofs for review |
| `alerts.view` | | | ✓ | ✓ | Alert icon |
| `people.manage` | | | | ✓ | People management |
| `people.impersonate` | | | | ✓ | Log in as another user |
| `tenant-settings.manage` | | | | ✓ | Tenant settings, Brand knowledge builder |
| `brands.see-all` | | | | ✓ | See all brands without grants |
| `audit.view` | | | | ✓ | Audit log (own tenant) |

"Review and approve proofs when named as reviewer" needs no permission: being named is the check, in the proofing stage's policy. System settings check the Superuser flag.

| ID | Rule | Tests |
|---|---|---|
| R1 | The role → permission mapping above is defined in code and synced into the tenant after every tenant migration run, which includes provisioning. A change to the mapping reaches every tenant on the next deploy; a permission dropped from the code is deleted with its grants. | seeded tenant matches the table; a drifted tenant is put back by `tenants:migrate` |
| R2 | A permission-parity snapshot test records the exact permission set of each role. Any change to a grant changes the snapshot, so it shows up in review. | the snapshot |
| R3 | A Superuser passes every permission check through `Gate::before`, but only while a tenant is current, and never for `time.register` (a Superuser has no schedule to register against). Outside a tenant nobody has any permission, and a removed member has none. | Superuser in a tenant passes; outside any tenant fails; `time.register` fails; removed member fails |
| R4 | Policies check the permission first, then rules a permission can't express: brand access, freelancer scope, "own". | covered by the policy tests in [Brands](#brands) and [People](#people) |
| R5 | The current member's permission names are shared with every Inertia response in the tenant, for Stage 2's `useCan()`. They only show or hide UI. | prop present; matches the role |
| R6 | Nobody can change their own role. | refused and audited as refused |
| R7 | A tenant always keeps at least one Tenant Admin who isn't removed (invited counts, so a new tenant's first admin can be invited). Demoting or removing the last one is refused. | refused for the last admin; allowed when there are two |
| R8 | A role change is one transaction: the role, and the freelancer flag if it no longer applies (P4). | a failure part-way leaves the old role |

## Brands

Stage 1 builds brands, grants, and the mechanism that every brand-owned model will use. A throwaway brand-owned test model, existing only in tests, proves the mechanism until Projects exist.

| ID | Rule | Tests |
|---|---|---|
| B1 | A Tenant Admin (`tenant-settings.manage`) can create, rename, recolour, archive and unarchive brands. Brands are never deleted. Names are unique per tenant, ignoring case. Colours are `#rrggbb`. | each action; duplicate name refused; no delete route; non-admins refused |
| B2 | A member sees a brand if they hold `brands.see-all` or have a grant for it. Superusers see every brand. | each role with and without grants |
| B3 | A brand-owned model has a required brand, and a scope that limits queries to the brands the current member can see. Lists, search and lookups by id all go through it. | list, search and find by id for a granted and an ungranted brand |
| B4 | An item in a brand the member can't see answers 404, exactly as for an item that doesn't exist. The brand's name never appears in any response to that member. | direct link to an ungranted item gives the not-found body; response contains no brand name |
| B5 | Creating or moving an item into a brand needs access to that brand, and the brand must not be archived. A brand the member can't see is refused exactly like one that doesn't exist. | create in an ungranted brand refused |
| B6 | Lists of brands offered to a member (pickers and filters alike) contain only brands they can see. Archived brands are left out of pickers but still shown on items that already have them. | picker contents per role; archived brand hidden from the picker, kept on the item |
| B7 | Brand grants are set per member as a whole set, in one transaction, by someone with `people.manage`. Each change writes an audit entry listing the brands added and removed. | set replaced; failure leaves the old set; audit entry |

## People

All of this is inside a tenant and needs `people.manage`, unless the rule says otherwise.

| ID | Rule | Tests |
|---|---|---|
| P1 | The People list shows members who aren't removed: name, email, role, status (`invited` shows as Invited), freelancer flag, capacity, start day and brand grants. Superuser member rows are never listed. Search (name, email) and filters (role, brand, status) run on the server, with paging. | contents; invited shown; superuser and removed hidden; search and filters; paging |
| P2 | Adding a person takes email, name, role, brand grants, capacity, start day and the freelancer flag. See [Invitations](#invitations-and-self-signup) for what happens to the account. | covered there |
| P3 | Editing a person can change role (R6–R8), brand grants (B7), capacity, start day and the freelancer flag, saved as one transaction. Their name and email belong to the account and change only as in X5 (see Q2). | each field; one failing part leaves everything unchanged |
| P4 | The freelancer flag is allowed only on Creators. Changing a Creator to another role clears it. | flag refused on a Planner; cleared on role change |
| P5 | Capacity is hours per day, 0–24 with up to two decimals, or empty for the tenant standard. | bounds |
| P6 | Start day is a date. It defaults to the day the person was added. Changing it to today is how "mark everything before today as done" works. | default; change |
| P7 | Removing a person: you can't remove yourself, and R7 applies. Their landlord membership is deleted, their member row becomes `removed` with `removed_at`, and their role and brand grants are cleared. Their name stays on history. If they have no other membership and aren't a Superuser, their account is closed (X3). Audited. | self refused; last admin refused; membership gone; member row kept as removed; account closed only when no other tenant; entry refused from the next request |
| P8 | Any member can read a short profile of any other listed member: name and role (skills come later). The full profile (email, brand grants, capacity, start day, member since, last login) is for the person themselves and for `people.manage`. | short and full profile per role |
| P9 | Person pickers (in later stages) offer only members who can see the item's brand. Stage 1 provides the query for "members who can see brand X". | query results per brand |
| P10 | Someone removed is still shown by name, marked as no longer in the workspace. An id with no member row at all shows as "No longer in this workspace". | resolver on a removed id and an unknown id |

## Invitations and self-signup

No email link carries a login token, a code or anything that acts when opened. Links in emails only open a page in the app. That keeps them safe from email security scanners.

| ID | Rule | Tests |
|---|---|---|
| I1 | Adding a person whose email has no account creates the account (no password), an **active** membership and an **invited** member with the role, grants and other details. The invitation email links to the login page with the email filled in. The person logs in by code. | records created; email content has no token; first login and entry make the member active |
| I2 | Adding a person whose email has an account creates a **pending** membership and an invited member. The email tells them to log in and accept. Pending grants nothing. | pending membership can't enter (E4); email content |
| I3 | Accepting a pending invitation (apex, from the user menu in Stage 2) makes the membership active. It doesn't enter the tenant. Declining deletes the membership and marks the member removed, even if they were the only (invited) Tenant Admin. Neither is possible while impersonating. | accept; decline; both refused while impersonating |
| I4 | Re-inviting someone who was removed or who declined reuses their member row, with the new details. | member row reused; status invited |
| I5 | Adding a person who is already an active or invited member is refused with a clear message. Adding a Superuser's address is refused (Q9). Adding a closed account's former address creates a new account, because the closed account's email was scrubbed. | each case |
| I6 | Adding a person writes to two databases. The landlord rows are written first, then the tenant rows in one transaction. If the tenant transaction fails, the landlord rows written by this request are deleted again, including the account if it was created by this request. The email is sent only after both have succeeded. | a forced tenant failure leaves no account, membership or email; a forced landlord failure writes nothing in the tenant |
| SU1 | Self-signup: a Tenant Admin (`tenant-settings.manage`) lists email domains for their tenant. A domain can belong to only one tenant; the refusal never names the other tenant. | domain added; domain taken by another tenant refused with a message that doesn't name it |
| SU2 | An address with **no account** at a listed domain can ask for a code (L2). Entering it creates the account (named from the address, changeable on the profile), an active membership and an active **Briefer** member with no brand grants, and logs them in (P-11). | flow end to end; role Briefer; no grants |
| SU3 | An address that already has an account isn't added to a tenant by its domain. They need an invitation. | existing account at the domain gets no membership |
| SU4 | Someone removed from a tenant can't rejoin it by self-signup, even if their account was closed and the address now has no account (Q3). | removed person's address refused for that tenant, allowed for another domain tenant |

## Accounts and profile

| ID | Rule | Tests |
|---|---|---|
| X1 | Superusers are created only by `user:create-superuser <email> <name>`, never over HTTP. `user:revoke-superuser` refuses to remove the last one. Both are audited. | create; last one refused; no HTTP route can set the flag |
| X2 | A closed account can't log in by any method, and its sessions end. | code, password and impersonation all refused after closure; existing session refused |
| X3 | Closing an account sets `closed_at` and `closed_by`, replaces the email with `closed-<user id>@closed.invalid`, removes the password, deletes its sessions, impersonation tokens and pending codes, and keeps the name. Closing is idempotent. Audited. | each effect; second close is a no-op |
| X4 | A user can read and edit their own profile on the apex: name, password (S5), and the email-digest preference. Email changes aren't in v1. | edit name and preference |
| X5 | A name change is copied to the user's member row in every tenant they belong to (pending or active), by a tenant-aware job per tenant. A Superuser's hidden member rows take the new name when they next enter. | after the jobs run, every tenant shows the new name |
| X6 | "Last login" comes from `users.last_login_at`. "Member since" is the member's `joined_at`. | values on the profile |

## Impersonation

| ID | Rule | Tests |
|---|---|---|
| IM1 | Who may impersonate whom: a member with `people.impersonate` (Tenant Admin) may impersonate members of the current tenant who aren't removed, aren't Tenant Admins and aren't Superusers. A Superuser may impersonate any member of the current tenant except other Superusers (Q5). Impersonation always happens inside one tenant. | each allowed and refused pair, refusals audited |
| IM2 | Starting is a one-time link: the server creates a token (stored hashed) valid for 5 minutes and single use, and returns the link to the admin. Issuing is audited. | link issued; audit entry |
| IM3 | Opening the link shows a confirmation page. Only the button's POST uses the token, so a link preview or scanner can't. The link is meant for a separate, logged-out window (a private window), so the admin keeps their own session; it needs no login. Opened in a logged-in window, the page says that going ahead replaces that session. Using links is rate-limited per IP. | GET doesn't consume; POST does; second POST refused; works logged out and leaves the admin's session alone; warns in a logged-in window; rate limit |
| IM4 | Using the token starts a new session as the target, in that tenant only, with the real person recorded in the session. The impersonated session can't enter other tenants, see the tenant picker beyond that tenant, accept or decline invitations, change the password or preferences, or issue impersonation links. Audited. | each restriction |
| IM5 | In production, an impersonated session ends 2 hours after it started, whatever the activity (Q7). In every other environment it has no limit beyond the normal idle timeout, because staging is used for long demos and manual tryouts. It also ends by its POST route, and when the real person's account is closed. Ending logs the session out and is audited. | limit applies in production; no limit elsewhere; end route; audit |
| IM6 | Every audit entry written during impersonation records the real person as `impersonator_user_id`. Shared Inertia props say who is being impersonated, for Stage 2's banner. | entry fields; prop |

## Audit log

| ID | Rule | Tests |
|---|---|---|
| A1 | Two tables: landlord `audit_log` for platform events and tenant `audit_log` for events inside a tenant. Each entry records actor, impersonator, action, subject, outcome, IP, user agent, time and context. | entry shape |
| A2 | Rows can't be updated, and can be deleted only once older than 2 years. A Postgres trigger enforces this on both tables. It guards against application bugs; it can't stop someone holding the database owner role. | UPDATE refused; DELETE of a recent row refused; DELETE of a 2-year-old row allowed |
| A3 | Landlord entries: tenant created, provisioned, failed, renamed, deactivated, reactivated, deleted, restored, purged; Superuser created and revoked; account closed when not done from inside a tenant. | entry per action |
| A4 | Tenant entries: Superuser entered the tenant; impersonation link issued, refused, started and ended; role changed or refused; brand grants changed; person added, removed, removal refused; account closed as part of a removal; email domain added or removed. | entry per action, including refusals |
| A5 | A query service returns a tenant's entries, filtered by actor, action and date, for `audit.view`. Stage 2 adds the screen and the Superuser's cross-tenant view. | filters; non-admins refused |
| A6 | A scheduled job prunes entries older than 2 years in the landlord and in each tenant. | old rows removed, recent kept |

## Routes

Indicative. Names follow `area.action`. Every tenant route is in a domain group on `{tenant}.<apex>`.

| Domain | Method and path | Purpose |
|---|---|---|
| apex | GET `/login`, POST `/login/email`, POST `/login/code/send`, POST `/login/code`, POST `/login/password` | L1–L9 |
| apex | POST `/logout` | L10 |
| apex | POST `/password/forgot`, POST `/password/reset` | S4 |
| apex | GET `/tenants` | Picker (E5) |
| apex | POST `/invitations/{membership}/accept`, `/decline` | I3 |
| apex | GET, PATCH `/profile`; PUT `/profile/password` | X4, S5 |
| apex | GET `/impersonate/{token}`, POST `/impersonate/{token}`, POST `/impersonation/end` | IM3–IM5 |
| tenant | GET `/people`, POST `/people`, GET `/people/{member}`, PATCH `/people/{member}`, DELETE `/people/{member}` | P1–P8, I1–I6 |
| tenant | POST `/people/{member}/impersonation-link` | IM2 |
| tenant | GET `/brands`, POST `/brands`, PATCH `/brands/{brand}`, POST `/brands/{brand}/archive`, `/unarchive` | B1 |
| tenant | GET `/settings/email-domains`, POST, DELETE `/{domain}` | SU1 |
| tenant | GET `/audit` | A5 |

## Base seed

One seeder builds this world. Pest uses it, and Stage 2 makes it the base seed for the Playwright lanes. Every password is `briefish-dev-password`. Email domains use the reserved `.test` top-level domain.

Names start with the role (or the state), so typing the role finds the person in autocomplete.

| Person | Email | acme | zenith | Notes |
|---|---|---|---|---|
| Super Sam | super.sam@briefish.test | – | – | Superuser |
| Admin Ada | admin.ada@acme.test | Tenant Admin | – | |
| Planner Pia | planner.pia@acme.test | Planner (Acme Cola) | pending invitation | For accept and decline tests |
| Creator Cai | creator.cai@acme.test | Creator (Acme Cola) | – | |
| Freelancer Fay | freelancer.fay@acme.test | Creator, freelancer (Acme Cola) | – | |
| Briefer Bo | briefer.bo@acme.test | Briefer (Acme Cola) | – | |
| Invited Ivy | invited.ivy@acme.test | Creator, invited, never logged in | – | |
| Multi Max | multi.max@briefish.test | Planner (both brands) | Creator (Zenith Air) | One person, two roles |
| Admin Zed | admin.zed@zenith.test | – | Tenant Admin | |
| Planner Zoe | planner.zoe@zenith.test | – | Planner (Zenith Air) | |
| Closed Cleo | (scrubbed) | removed | – | Closed account, still named on acme's history |

Tenants: the template tenant, `acme` and `zenith`, all active. Brands: acme has Acme Cola, Acme Snacks and the archived Acme Legacy; zenith has Zenith Air. `acme.test` is a self-signup domain for acme.

## Test approach

- **Databases.** One landlord and the acme and zenith tenant databases, with the configured prefix and the parallel-process token, migrated and seeded once per process (`tests/Support/TestDatabases.php`). Before each test, any database the previous test wrote to is truncated and refilled from a snapshot taken after seeding. Per-test transactions don't work, because switching tenant purges the tenant connection and its transaction with it (decided in slice 1.2, with timings in the build plan).
- **Provisioning tests** create and drop real databases in their own group, with names that can't clash with the fixed ones.
- **Helpers.** `inTenant($tenant, fn)`, `actingAsMember($email)`, `onTenantDomain($tenant)`, and helpers that assert the standard 404 and the standard login responses.
- **Naming.** Test names start with the rule ID, e.g. `it('E4: refuses a removed member with the standard 404')`, so each rule can be traced to its tests.
- **Mail.** `Mail::fake()` in Pest. One test sends a real login code through Mailpit, to prove the mail settings.
- **Architecture tests:** C1, C2, no tenant model referring to `User`, no `env()` outside config, strict types.

## Questions for review

Answered on 2026-12-19: all as recommended, except Q7, where the limit applies in production only. The rules above follow the answers.

| # | Question | Recommendation | Rules |
|---|---|---|---|
| Q1 | How do tenant rows refer to a Superuser who acted inside a tenant (created a brand, invited someone)? | A hidden member row of kind `superuser`, created when they first enter. Never listed, assigned or scheduled. Every reference to a person stays an ordinary member id. | E7, P1 |
| Q2 | Who may change a person's name? It belongs to the account and is shared by every tenant they're in. | The person themselves, always. A Tenant Admin only while the person is still Invited (to fix typos in an invitation). A Superuser always. | P3, X4 |
| Q3 | Can someone removed from a tenant rejoin it through domain self-signup? | No. The tenant keeps the removed member's email on their member row, and self-signup checks it. | SU4 |
| Q4 | Can a Superuser enter a deactivated tenant? | Yes, audited as any entry, so they can inspect it. Not a deleted one. | E3 |
| Q5 | Can a Superuser impersonate another Superuser? | No. | IM1 |
| Q6 | Login code lifetime and attempts | 15 minutes, 5 attempts, 1 send per minute and 5 per hour per address | L3, L6 |
| Q7 | Impersonated session limit | 2 hours from start, whatever the activity. **Decided: production only**, because staging is used for long demos and manual tryouts. | IM5 |
| Q8 | Login-link-free invitation: the email links to the login page with the address filled in, and the person logs in by code. Is that enough, or should the invitation also carry a first code? | Link only. A code in the email would be a second way in to protect, and the code login is one step. | I1 |
| Q9 | Can a Superuser's address be added as a member of a tenant? | No. Superusers enter tenants as Superusers. | I5 |
| Q10 | Should new passwords also be checked against known breaches (`uncompromised()`, which sends a 5-character hash prefix to the Have I Been Pwned API)? | Yes in production, not in tests. | S3 |
