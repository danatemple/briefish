# Specific skills to this project

## Current porting info

Assuming you are in ~/www/briefish:
This project is a ground-up rewrite of the project checked out at ~/www/in-house.

That repo is "live" and can be used to run a local reference server (typically at localhost:7000) and test suites, etc. for inspecting functionality.

You can add code there for probing or whatever purpose needed - the initial pre-port state is at tag "reference-final-1".

## Where things are decided

- `docs/BRIEFISH_DESIGN.md`: what the product does
- `docs/LARAVEL_PORT_PLAN.md`: architecture and technical decisions
- `docs/BUILD_PLAN.md`: build stages, slices and their status. Tick a slice off when it lands.
- `docs/specs/`: the behaviour spec for each stage, written and reviewed before its slices are built

A decision made during the build goes into the design or the port plan, not only into code or a commit message.

## Running locally

- Services: `docker compose -f docker/dev/compose.yaml up -d --wait` (Postgres 17 on 5433, Mailpit SMTP 1026 and UI on 8026)
- App: `composer dev`, then http://briefish.localhost:8300. Tenants are at `<tenant>.briefish.localhost:8300`.
- The env file is `env_briefish`; `.env` is a symlink to it. Edit the real file.
- psql: `docker compose -f docker/dev/compose.yaml exec db psql -U briefish -d briefish_landlord`
- The app's database role is not a superuser, on purpose. Don't work around a permission error by switching to `postgres`.

## Checks

`composer check` must pass before a slice is done. See `.llm/skills/linting/SKILL.md`.

## Users and members

- **User** (`users` table, landlord database) is the account: email, password, Superuser flag, SSO identities. It's what `auth()->user()` returns.
- **Member** (`members` table, tenant database) is a person within one tenant: role, freelancer flag, capacity, start day, brand access. Its id is the user's uuid.
- Tenant code works with `Member`. Tenant models never relate to `User`, because it lives in another database.

## Tenant context

- Tenant routes go in the `Route::domain('{tenant}.<apex>')` group in `routes/web.php`, behind `auth` and `EnterTenant`. The middleware takes the tenant from the host only, refuses with the same 404 for every reason, and forgets the tenant after the response.
- Use tenant models only while their tenant is current, including reading their date attributes: Laravel asks the model's connection for its date format, and the tenant connection throws with no tenant current. In tests, read what you need inside `inTenant()`.
- Inertia shared props that depend on the tenant must be closures, because `HandleInertiaRequests` runs before `EnterTenant`.
- In tests, `browser()` is one browser with its own cookies and session (`tests/Support/Browser.php`); `tenantUrl('acme', '/path')` builds a tenant URL; `registerTenantTestRoutes()` adds `/_test/current` and `/_test/widgets` to the tenant domains.

## Permissions

- Check permissions with the enum: `Gate::allows(Permission::PeopleManage)`, `Gate::authorize(Permission::WorkEdit)`, or in a policy `Gate::forUser($user)->allows(...)`. `Gate::before` answers every ability that is a `Permission` from `MemberPermissions`; other abilities go to their policies.
- Don't call Spatie's `hasPermissionTo()` on `User`: the landlord account has no roles. Roles and permissions belong to the tenant's `Member`.
- A grant change is an edit to `Role::permissions()`. `tenants:migrate` syncs it into every tenant, and the parity snapshot test fails until it is updated with `--update-snapshots`.

## Brands

- A model owned by a brand gets a required `brand_id` and `use BelongsToBrand`. Its queries then return only rows in brands the logged-in member can see, including route-model binding, so an unseen item is a 404 like a missing one. Don't add brand filters by hand.
- With nobody logged in (jobs, console) the scope filters nothing. To check someone else, use `app(BrandAccess::class)->visibleTo($query, $user)`.
- Validate a brand chosen for a new or moved item with `new AssignableBrand($user)`. Offer brands from `BrandAccess::offeredTo($user)`.
- In tests, a query run while `actingAs()` someone is filtered for them; use `withoutGlobalScopes()` to read everything.

## People and accounts

- Anything that adds someone to a tenant writes two databases: go through `EnrolInTenant`, which writes the landlord rows first and deletes them again if the tenant transaction fails.
- Throw `ActionRefused` for a broken business rule; a request gets it back as a validation error on `action`.
- Don't switch tenants inside a transaction on the tenant connection: `Tenant::execute()` reconnects it. `RenameAccount::copyToTenants()` switches tenants, so call it after the transaction.
- Member route binding (`{member}`) only finds listed members: not removed, not a Superuser's hidden row.
- Middleware appended to the `web` group runs after `auth` and `EnterTenant` (priority sorting moves those forward). Anything that must run before authentication goes in the priority list, as `EndInvalidImpersonation` does in `bootstrap/app.php`.
- While impersonating, `Impersonation::impersonatorId($request->session())` is the real person. Routes that act for the account itself take the `not-impersonating` middleware.
