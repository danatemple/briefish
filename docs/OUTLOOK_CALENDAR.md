# Outlook calendar sync

*Spec and build plan, drafted 2026-12-18. Status: planned for after v1. This replaces the "feasibility study" item that was deferred in [BRIEFISH_DESIGN.md](BRIEFISH_DESIGN.md#open-decisions).*

**How to read this.** Statements without a marker have been decided. Statements marked **(proposed)** are defaults that still need confirming. They are collected under [Open questions](#open-questions). Anything marked **(spike)** depends on a result from [Phase 0](#phase-0-spike).

## Summary

Briefish reads each person's Outlook free/busy time and schedules work around it, the same way it already schedules around bookings.

- The app reads calendars as itself, using an app-only Microsoft Graph token. No user signs in to connect their calendar.
- The customer's IT admin grants access once, limited to a scope they choose. This uses Exchange Online's *RBAC for Applications*.
- Briefish reads free/busy only (start, end and status), using Graph's `getSchedule`. Exchange expands recurring meetings on its side, so Briefish never handles recurrence rules.
- Changes are found by polling every 10 minutes during working hours, and again when a Planner presses Refresh. There are no webhooks.
- By default, only the start, end and status of each busy block are stored. A tenant setting can also allow meeting subjects, if the customer's IT agrees during onboarding. Locations, attendees and bodies are never stored.

## Goals and non-goals

Goals:

* The scheduler doesn't plan work into time when someone is in a meeting or out of office in Outlook.
* Planners can see that time on the Calendar, without anyone entering it twice.
* Customer IT can approve it: least privilege, a clear scope, easy to revoke.

Not included:

* Writing Briefish tasks or bookings into Outlook. That needs `Calendars.ReadWrite`, which IT departments are far less likely to approve.
* Calendars that aren't Microsoft 365, such as Google Workspace or on-premises Exchange. The provider interface leaves room for Google later (its `freebusy.query` is the equivalent).
* Room and resource calendars.
* Using meeting content other than the optional subject: no locations, attendees or bodies.

## How it works

```
Laravel scheduler (every 5 min)
  └─ calendar:dispatch-syncs ── for each tenant that is due ──▶ SyncTenantCalendars job (tenant-aware)
                                                                   │
                       app-only token per directory (cached) ◀─────┤
                                                                   ▼
                                     POST /users/{anchor}/calendar/getSchedule   (≤ 20 people per call)
                                                                   │
                                                                   ▼
                                        external_busy_blocks (tenant DB) — replaced per person per window
                                                                   │
                         scheduler input: bookings ∪ blocking Outlook blocks = unavailable time
```

## Access model

### App registration

* There is one **multi-tenant app registration** in the agency's Entra tenant, separate from the SSO registration. Its display name is the configured app name plus "Calendar" (e.g. "Briefish Calendar"). Keeping it separate means consenting to SSO never grants calendar access, and the other way round.
* Supported account types: "Accounts in any organizational directory".
* **API permissions: only delegated `User.Read`.** This is there so the admin-consent screen has something to show. **No calendar permission is configured in Entra.** Calendar access is granted only through Exchange RBAC in each customer's directory, because Entra grants and RBAC grants add together. An Entra grant would cover every mailbox and cancel out the scope.
* Redirect URI: a public page, `/calendar-consent`, that tells the admin consent is done and shows the Directory ID that came back, so they can send it to us.
* Credential: **a certificate**, not a client secret. The private key is a Laravel Cloud secret. When rotating, keep both certificates registered until the new one is in use.

### Calendar connections

A *calendar connection* is one customer directory (Entra tenant) that has granted access. Connections live in the landlord database.

* **Only a Superuser creates a connection and links it to Briefish tenants.** The customer's grant goes to our one shared app, not to a particular Briefish tenant. So whoever links a directory to a tenant decides who sees its free/busy data. That choice stays with the Superuser, as with SSO connections.
* One connection can be linked to several Briefish tenants. The typical case is the agency's own directory, whose staff work in many tenants.
* One Briefish tenant can have several connections. Typically that's the customer's directory for Briefers and Creators, plus the agency's directory for Planners.
* Each connection lists the **email domains** it covers. A domain belongs to at most one connection. A person's calendar address picks the connection through its domain.

### Scope in the customer's directory

The customer's admin chooses one of two modes. The [instructions for the IT admin](#appendix-a-instructions-for-the-customers-it-admin) cover both.

**Anchor mode (preferred, spike).** The app gets `Application Calendars.Read` on **one dedicated mailbox only**, such as a shared mailbox `briefish-calendar@customer.com`. Every `getSchedule` call is sent to that mailbox, and the call returns free/busy for the people listed in the request body. Their data then follows the organisation's normal calendar sharing. By default that is "free/busy only", which is exactly what any colleague sees in Outlook's Scheduling Assistant. The app can't read anyone's events in detail. This depends on Exchange checking only the mailbox in the URL, which one public report says it does. **Phase 0 must confirm this.**

**Group mode (fallback).** The app gets `Application Calendars.Read` limited to a mail-enabled security group (direct members only) or an Entra administrative unit holding the relevant staff. Each call is sent to one in-scope member. The app could technically read those people's full events, but Briefish asks only for free/busy. The customer has to keep the group up to date as staff change. Briefish helps by listing people whose calendars it can't read.

A connection has an `anchor_mailbox`. If it is set, the connection is in anchor mode. If it is empty, the connection is in group mode, and each batch uses one of its own members as the anchor, rotating between batches.

## Reading availability

### The call

```http
POST https://graph.microsoft.com/v1.0/users/{anchor}/calendar/getSchedule
Authorization: Bearer {app-only token for the directory}
Prefer: outlook.timezone="UTC"

{ "schedules": ["a@customer.com", "b@customer.com", …],   // at most 20
  "startTime": { "dateTime": "…", "timeZone": "UTC" },
  "endTime":   { "dateTime": "…", "timeZone": "UTC" },
  "availabilityViewInterval": 15 }
```

* Only `scheduleItems` is used. `availabilityView` is ignored, and so is `workingHours` for now (see [Later](#later)).
* `location` is dropped as soon as the response is parsed. `subject` is dropped too, unless the tenant setting **"Store meeting subjects"** is on (see [Meeting subjects](#meeting-subjects)). Neither is ever written to logs.
* The time window must be under 62 days, and a call takes at most 20 addresses. Both are Graph limits.

### Meeting subjects

The tenant setting `calendar_store_subjects` is off by default.

* **When it's off,** subjects are dropped on parsing, as above.
* **When it's on,** the subject is stored with the block, unless the item has `isPrivate: true` or comes back without one. It is shown wherever the block is shown (see [UI](#ui)). Exchange returns a subject only when the person's calendar sharing allows it:
  * **Anchor mode:** the customer has to give colleagues *Limited details* on each person's calendar (the "Default" permission). That also changes what employees see of each other in Outlook, so it is the customer's decision. Appendix A has the script.
  * **Group mode:** the spike checks whether `getSchedule` sent to the person's own mailbox returns their subjects. If it doesn't, group mode reads subjects with `GET /users/{id}/calendarView?$select=subject,start,end,showAs,isPrivate`. That costs one call per person instead of per 20, but Exchange still expands recurring meetings. **(spike)**
* **Turning the setting off** clears every stored subject in the tenant straight away.
* Subjects are not filtered by brand. A meeting title can mention a brand, and people who can see the calendar will see it even without access to that brand. The customer accepts this when they turn the setting on.

### Settings agreed at onboarding

The following two settings are a matter for the customer's IT department, not a planning preference. They are agreed during onboarding, at the same time as SSO, and the **Superuser** sets them. Tenant Admins can see them but not change them.

| Setting | Default | Question for the customer's IT |
|---|---|---|
| Store meeting subjects | off | May the app store meeting subjects (not locations, attendees or bodies), and will you share calendars with *Limited details* so that Exchange returns them? |
| Tentative counts as busy | on **(proposed default)** | Should work be planned around meetings marked tentative? |

The same conversation settles the scope mode (anchor or group), the email domains and the Directory ID. Appendix A's step 5 collects all of them.

### Windows

| Window | Range | How often | Calls per 20 people |
|---|---|---|---|
| Near | from the start of today (tenant time zone) to +56 days | every 10 min during the tenant's working hours on working days, hourly otherwise; also on demand (below) | 1 |
| Far | +56 days to +178 days | daily at 03:00 tenant time | 2 (two windows of 61 days) |

The far window exists because holidays booked months ahead matter for Gantt planning. **(proposed)**

**Replace, don't merge.** For each person and window, one transaction deletes their stored blocks that *start* inside the window and inserts the blocks just returned. Returned blocks are first clipped to the window, so a holiday that started last week is stored from the window start and gets replaced cleanly next time. A block that runs past the window end is clipped as well, and the next window picks up the rest.

**Past blocks** are never fetched again once their day has passed. They are kept for the time-registration row and deleted after 90 days. **(proposed)**

### Statuses

Graph returns `free`, `tentative`, `busy`, `oof`, `workingElsewhere` or `unknown` for each item.

| Graph status | Stored as | Blocks the scheduler | Calendar label |
|---|---|---|---|
| `busy` | `busy` | always | Busy (Outlook) |
| `oof` | `oof` | always | Out of office |
| `tentative` | `tentative` | only if the tenant setting **"Tentative counts as busy"** is on (default on **(proposed)**, agreed at [onboarding](#settings-agreed-at-onboarding)) | Tentative (Outlook) |
| `workingElsewhere` | `working_elsewhere` | never | Working elsewhere (shown faintly) |
| `free`, `unknown` | not stored | – | – |

The actual status is always stored, so the UI can show "Tentative" and "Out of office" whatever the setting is. The setting only decides what the scheduler treats as unavailable.

### Recurrence, time zones and all-day events

* **Recurrence:** Exchange expands series, including edited and cancelled occurrences, before replying. Each occurrence arrives as a plain block. **(spike: check a series with exceptions)**
* **Time zones:** everything is requested and stored in UTC (`timestamptz`) and shown in the tenant's time zone.
* **All-day events** come back as a block from midnight to midnight in the time zone of the person's mailbox. Briefish stores them as returned. An all-day `oof` that covers someone's whole working day counts the same as an all-day booking (see [Time registration](#time-registration)).

### Refresh on demand

When the Calendar page loads, or someone presses its Refresh button, and the tenant's near window is more than 2 minutes old **(proposed)**, the request runs the near sync inline before working out the schedule.

* A per-tenant lock means overlapping refreshes don't stack up. A request that finds the lock taken uses the data already stored.
* The inline sync has an 8-second limit. If it runs over, the page renders with the stored data and the job finishes in the background.
* The Calendar header shows "Outlook updated 10:42". It shows a warning when the data is more than 30 minutes old **(proposed)**.

Other pages that run the scheduler, such as the Task Card, the alert icon and Home, use the stored data and never call Graph.

### Errors

| Problem | Where it shows | What happens |
|---|---|---|
| Getting a token fails (app not consented, certificate wrong) | connection status `failing`, System Settings; alert icon in linked tenants | The last data stays in use and is marked stale |
| `403` / `ErrorAccessDenied` on the anchor | connection `failing`, with "scope missing or not yet active (allow up to 2 hours)" | as above |
| `429` | – | Honour `Retry-After`, up to 3 tries, then fail the job; the next run picks it up |
| Per-person error in `scheduleInformation.error` (not found, no access) | that person's calendar status on the People page; alert icon after 24 h **(proposed)** | Their stored blocks are left alone until a fetch succeeds |
| No connection covers the person's domain | person's status `no_connection` | Nothing is fetched for them |

The alert icon shows connection problems to Planners and Tenant Admins once a connection has been failing for 30 minutes **(proposed)**.

### Why not webhooks or delta query

* Graph change notifications for events still arrive in bursts. One edit often produces several notifications, including a `created` and `updated` pair, and even dismissing a reminder counts as an update. Microsoft guarantees neither exactly-once delivery nor ordering. Subscriptions expire after at most 7 days, and there are lifecycle events (re-authorisation, removed, missed) and a public endpoint to keep running. The only safe way to use them is as a "this person changed" signal followed by a fresh fetch. That is what polling already does.
* Delta query on `calendarView` encodes a fixed date range in its token, so a rolling planning window means starting over regularly. Delta on a whole calendar is beta-only. Both return full events, which would put us back to handling recurrence ourselves.
* Polling is cheap at Briefish's scale. With tens of tenants of under 100 people, a poll is at most 5 calls per tenant. Exchange's limit is 10,000 requests per 10 minutes for each app and mailbox pair.

If 10 minutes ever turns out to be too stale, webhooks can be added later as a trigger that marks a person dirty and starts a sync. Nothing else would change.

## Data model

### Landlord

```
calendar_connections
  id                uuid
  provider          'microsoft'
  name              e.g. "Contoso A/S"
  directory_id      Entra tenant id (tid), unique
  anchor_mailbox    nullable; set = anchor mode, null = group mode
  status            pending | active | failing
  last_success_at   timestamptz null
  last_failure_at   timestamptz null
  last_error        text null
  created_by        user uuid
  timestamps

calendar_connection_domains
  connection_id, domain          domain unique

calendar_connection_tenant
  connection_id, tenant_id       unique pair
```

### Tenant

```
tenant configuration (the typed config model)
  calendar_sync_enabled           bool, default false
  calendar_tentative_blocks       bool, default true   — set by the Superuser
  calendar_store_subjects         bool, default false  — set by the Superuser
  calendar_meetings_work_type_id  uuid null — the time-registration row (off when null)

members
  calendar_address   text null — null means use the login email
  calendar_sync      bool, default true — the Tenant Admin can leave a person out

member_calendar_status
  member_id          unique
  status             ok | not_found | no_access | no_connection | error
  last_error         text null
  synced_at          timestamptz null

external_busy_blocks
  id                 uuid
  member_id
  connection_id      landlord uuid, no FK
  starts_at          timestamptz
  ends_at            timestamptz
  status             busy | tentative | oof | working_elsewhere
  subject            text null — only when calendar_store_subjects is on
  fetched_at         timestamptz
  index (member_id, starts_at)

calendar_sync_state
  window             near | far   (unique)
  last_started_at, last_success_at
```

`external_busy_blocks` is cached input, not something the scheduler writes. That doesn't conflict with the design's rule that schedules aren't stored: the schedule is still worked out from scratch every time.

## Scheduler integration

* Before the engine runs, an `UnavailabilityLoader` builds each person's unavailable time. It takes the union of their bookings and their *blocking* Outlook blocks: `busy`, `oof`, and `tentative` when the tenant setting is on. A meeting that is both a booking and an Outlook event is therefore counted once.
* The engine sees plain unavailable intervals and doesn't know where they came from. Everything that already applies to bookings applies to Outlook blocks too: work is placed around them, and a pin that falls inside one is handled the same way as a pin inside a booking.
* Blocks outside the person's working hours have no effect, just like bookings.
* Data that is out of date is still used, because the last known calendar is better than none. The staleness warning tells Planners.

**What v1 should do so this slots in without rework:**

* The ported engine takes unavailable time as a list of intervals per person, each tagged with a source (`booking`, later `outlook`). It must not read bookings directly.
* Calendar rendering supports read-only blocks that aren't bookings and can't be clicked.
* The typed config model and the `members` table are easy to add fields to. That's true already.

## UI

**System Settings → Calendar connections** (Superuser)

* A list of connections: name, Directory ID, domains, mode, linked tenants, status, last success.
* Create and edit: Directory ID, name, email domains, anchor mailbox (optional), linked Briefish tenants.
* For each linked tenant, the [settings agreed at onboarding](#settings-agreed-at-onboarding): "Store meeting subjects" and "Tentative counts as busy".
* **Test connection** gets a token and runs `getSchedule` for today, for the anchor or an address the Superuser enters. It shows the raw result or error with a hint about the likely cause. Test results are not stored.
* **IT admin instructions**: Appendix A as a printable page, filled in with the app name, App ID, consent link and the suggested mailbox alias, ready to send to the customer.

**Tenant Settings → Calendar sync** (Tenant Admin)

* The linked connections, read-only, with their status.
* "Sync Outlook calendars" on/off.
* "Tentative counts as busy" and "Store meeting subjects", read-only, with the note "Agreed with your IT department; contact {{SUPPORT_CONTACT}} to change".
* "Register Outlook meeting time as" with a work-type picker, or *off*.
* People Briefish can't read, with the reason, and the last sync times.

**People page.** A "Calendar" status column. A person's edit form gets "Calendar address", which defaults to the login email and must be in a domain of a linked connection, and "Sync Outlook calendar", on by default. Changes to either are written to the audit log.

**Calendar.** Outlook blocks are drawn as hatched, read-only blocks with the labels from [Statuses](#statuses). If a subject is stored, it replaces "Busy (Outlook)" as the block's label, and the status is shown next to it. Hovering shows the times, the status and "from Outlook". Clicking does nothing, and empty time next to a block still opens the booking dialog. Whoever can see a person's calendar can see their Outlook blocks: the person themselves, plus Planners and admins. Brand rules don't apply, because blocks have no brand. See [Meeting subjects](#meeting-subjects) for what that means for subjects.

**Booking dialog.** For a person whose calendar is synced, a hint says: "Meetings in this person's Outlook calendar are already included."

**Profile.** "Your Outlook calendar is synced (busy times only)", or "(busy times and meeting subjects)" when subjects are stored. People can see what is being read about them.

**Alert icon.** A failing connection, and people whose calendars can't be read (see [Errors](#errors)).

## Time registration

This is off unless the tenant picks a work type under "Register Outlook meeting time as".

* When it's on, the registration screen adds a prefilled row for each owed day. The subject is that work type. The hours are the total duration of the person's `busy` blocks that day, plus `tentative` ones if they count as busy, within their working hours. Time that overlaps a Briefish booking already prefilled for that day is subtracted. The total is rounded to the nearest 15 minutes.
* `oof` and `working_elsewhere` are never counted in this row.
* The row is a suggestion like the rest of the screen. Nothing is written until the person confirms, and they can change or remove it.
* A working day fully covered by `oof` counts the same as a day covered by an all-day booking.

## Security and privacy

* Least privilege on the customer's side: anchor mode, or group mode with a scope. No permission in Entra. Read-only.
* The Superuser links directories to tenants (see [Calendar connections](#calendar-connections)).
* **Calendar addresses are restricted.** A member's calendar address must be in an email domain of a connection linked to their tenant, and changing it is audited. Otherwise a Tenant Admin could point a member at anyone in the customer's organisation, or at another customer's directory that has granted the shared app access.
* Start, end and status are stored. The subject is stored only when the tenant's "Store meeting subjects" setting is on, and never for private events. Locations, attendees and bodies are never stored. None of it is ever logged.
* **Deletion:**
  * a person's blocks when they're removed from the tenant or sync is turned off for them
  * all of a tenant's blocks when the tenant turns sync off or loses its last connection
  * blocks older than 90 days, nightly
  * everything, as part of tenant deletion
* The token cache is keyed by Directory ID and lives in a cache store that isn't switched per tenant, so a token is never mixed up between tenants. The token itself doesn't depend on the tenant.
* The data-processing agreement should mention free/busy processing, and subjects where the tenant stores them.
* Customers can revoke access at any time on their side (see the appendix). Briefish then sees `403` responses and marks the connection as failing.

## Laravel implementation

| Piece | Notes |
|---|---|
| `config/services.php` → `microsoft_calendar` | `client_id`, certificate and private key (env), `authority` = `https://login.microsoftonline.com/{tid}/oauth2/v2.0/token` |
| `MicrosoftTokenProvider` | Client credentials with a certificate assertion, a JWT signed with `lcobucci/jwt`. Cached per Directory ID until 5 min before expiry. |
| `GraphScheduleClient` | Laravel `Http` client; one method, `getSchedule(connection, anchor, addresses, window)`. 15 s timeout, retries `429` using `Retry-After`, maps errors to typed exceptions. No Graph SDK. |
| `AvailabilityProvider` interface | `MicrosoftAvailabilityProvider`, plus `FakeAvailabilityProvider` for tests and local dev (reads fixtures). Leaves room for a Google provider. |
| `calendar:dispatch-syncs` | Runs every 5 minutes in the Laravel scheduler. Loops over tenants with sync on and an active connection, works out which windows are due, and dispatches jobs. |
| `SyncTenantCalendars` job | Tenant-aware, `ShouldBeUnique` per tenant and window. Groups members by connection, batches 20, picks anchors, writes blocks and status. A per-connection concurrency limit of 2 keeps it under Exchange's 4 concurrent requests per mailbox. |
| `ExternalBusyBlocks::replaceWindow()` | The transaction described under [Windows](#windows) |
| `UnavailabilityLoader` | Merges bookings and blocking Outlook blocks for the engine |
| `calendar:prune` | Nightly; deletes blocks older than 90 days |
| Permissions | `calendar-sync.manage` for Tenant Admins. Seeing blocks reuses the existing "see other people's calendars" rule. Connections check the Superuser flag. |

An agency person who belongs to several tenants is fetched once per tenant. That is fine at this scale.

## Tests

* **Pest, unit and feature:**
  * status mapping, and the tentative setting both ways
  * clipping and replacing within a window
  * the union with bookings, and overlap being subtracted in the registration row
  * error mapping: token failure, `403`, `429` with `Retry-After`, per-person errors
  * anchor selection in both modes
  * with "Store meeting subjects" off, subjects appear nowhere in the database or the logs
  * with it on, subjects are stored, except for private events; turning it off clears them
  * only the Superuser can change the settings agreed at onboarding
  * a tenant can't use a connection it isn't linked to
  * address domain validation
  * deletion when sync is turned off or a member is removed
  * the job runs in the tenant that dispatched it
* **Fixtures:** recorded `getSchedule` responses from the Phase 0 developer tenant, replayed like the LLM fixtures. CI never calls Graph.
* **Playwright:** blocks seeded through the test-only endpoint. Check that the Calendar draws them, that the schedule moves around them, the settings pages, and the registration row.

## Build plan

### Phase 0: Spike

Use a Microsoft 365 developer tenant, with a throwaway script rather than Briefish code. Exit criteria:

1. **Anchor mode.** With `Application Calendars.Read` scoped to one shared mailbox, `getSchedule` sent to that mailbox returns free/busy for out-of-scope users. Check with users at default sharing, and with one user whose sharing for "Default" is `None`.
2. **Token with an RBAC grant only.** A client-credentials token, with no calendar permission in Entra, is accepted for the scoped mailbox and refused for others.
3. **Group mode** works with a mail-enabled security group, and nested members are refused.
4. **Shapes:** a recurring series with an edited and a cancelled occurrence, an all-day out-of-office, a multi-day out-of-office, a private event, a tentative event. Record these as fixtures.
5. **Timing:** response time for 20 people over 56 days.
6. **Consent:** the admin-consent link for an app with only `User.Read` creates the service principal and returns the Directory ID.
7. **Cross-directory:** a second directory (standing in for the agency) works with the same app.
8. **Subjects:**
   * In anchor mode, subjects come back once a person's "Default" permission is *LimitedDetails*, and not while it is *AvailabilityOnly*.
   * In group mode, check whether `getSchedule` sent to a person's own mailbox returns their subjects. If not, confirm that `calendarView` with `$select` does, with recurring meetings expanded.

If check 1 fails, anchor mode is dropped. Group mode becomes the only mode, and Appendix A loses Option A.

### Phase 1: Connections and sync

App registration and certificate, landlord tables, token provider, Graph client, the sync job and dispatcher, tenant tables, pruning. Superuser screen with Test connection. Exit: blocks for a connected developer tenant appear in the database and update within 10 minutes.

### Phase 2: Scheduler and Calendar

`UnavailabilityLoader`, Calendar rendering, refresh on demand, staleness indicator. Exit: the schedule moves when a meeting is added in Outlook and Refresh is pressed.

### Phase 3: Settings, people and alerts

Tenant Settings page, People column and fields, alert icon entries, the printable IT instructions, the consent landing page.

### Phase 4: Time registration

The prefilled meetings row.

## Open questions

Defaults marked **(proposed)** above:

* the far window up to +178 days, refreshed daily
* keeping past blocks for 90 days
* "Tentative counts as busy" on by default
* refreshing on demand when the data is more than 2 minutes old, and warning when it's more than 30 minutes old
* alert thresholds: 30 minutes for a failing connection, 24 hours for a person's error

## Later

* **Working hours from Outlook.** `getSchedule` returns each person's Outlook working hours. They could be shown next to the person's Briefish capacity and day start, or used to suggest them.
* **Webhooks** as a "this person is dirty" trigger, if polling ever proves too slow.
* **A Google Workspace provider.**

---

## Appendix A: Instructions for the customer's IT admin

*Draft. Text in `{{…}}` is filled in by the System Settings page. Pending Phase 0: if anchor mode isn't confirmed, Option A is removed.*

---

### Connecting {{APP_NAME}} to your Outlook calendars

{{APP_NAME}} plans your in-house team's creative work. With this connection, it can see when people are busy in Outlook and avoid planning work into their meetings and time off.

#### What {{APP_NAME}} can and can't do

* It reads **free/busy information**: when someone is busy, tentative, out of office or working elsewhere. It keeps **meeting subjects** only if you agree to it (see step 5). It never stores locations, attendees, bodies or attachments, or the subjects of meetings marked private.
* It cannot read email, cannot write to any calendar and cannot send anything on anyone's behalf.
* Access is limited to the scope you choose below. You can revoke it at any time.

#### What we store

For each connected person: the start time, end time and status of each busy period, plus its subject if you allow it, from today to about six months ahead. It's refreshed every 10 minutes during working hours, kept for 90 days and deleted sooner if the person leaves {{APP_NAME}} or you disconnect. Data is hosted in {{HOSTING_REGION}}.

#### Before you start

You'll need:

* an account with the **Cloud Application Administrator** (or Application Administrator) role for step 1
* an account with the **Exchange Administrator** role for steps 2–4
* the Exchange Online PowerShell module: `Install-Module ExchangeOnlineManagement`

Our app details:

| | |
|---|---|
| App name | {{APP_NAME}} Calendar |
| Application (client) ID | `{{APP_ID}}` |
| Publisher | {{AGENCY_NAME}} |

#### Step 1: Add the app to your directory

Open this link, sign in as an administrator and accept:

`https://login.microsoftonline.com/organizations/adminconsent?client_id={{APP_ID}}&redirect_uri={{CONSENT_REDIRECT_URL}}`

The only permission requested is "Sign in and read user profile". It is needed to register the app in your directory; it gives no calendar access. The page you land on afterwards shows your **Directory (tenant) ID**. Keep it for step 5.

*Alternative:* create the service principal yourself with Microsoft Graph PowerShell: `New-MgServicePrincipal -AppId {{APP_ID}}`.

Then find the app's **Object ID**: Entra admin center → Enterprise applications → search for "{{APP_NAME}} Calendar" → Overview → *Object ID*. Use the Object ID from **Enterprise applications**, not from App registrations.

> **Don't** add any calendar permission (such as `Calendars.Read`) to this app under *API permissions* in Entra. A permission there applies to every mailbox and overrides the scope you set in step 3.

#### Step 2: Register the app in Exchange Online

```powershell
Connect-ExchangeOnline

New-ServicePrincipal -AppId {{APP_ID}} -ObjectId <Object ID from step 1> -DisplayName "{{APP_NAME}} Calendar"
```

#### Step 3: Choose what the app can reach

**Option A: one dedicated mailbox (recommended).** The app gets read access to a single empty mailbox you create for it. Through that mailbox it can see free/busy for colleagues, exactly as any employee can in Outlook's Scheduling Assistant, and nothing more. You don't need to maintain any group membership.

```powershell
New-Mailbox -Shared -Name "{{APP_NAME}} Calendar" -Alias {{ANCHOR_ALIAS}} -PrimarySmtpAddress {{ANCHOR_ALIAS}}@<your domain>

New-ManagementScope -Name "{{APP_NAME}} Calendar scope" -RecipientRestrictionFilter "Alias -eq '{{ANCHOR_ALIAS}}'"

New-ManagementRoleAssignment -Name "{{APP_NAME}} Calendar read" -Role "Application Calendars.Read" `
  -App <Object ID> -CustomResourceScope "{{APP_NAME}} Calendar scope"
```

A shared mailbox needs no licence. People's calendars must allow colleagues to see their free/busy time. This is the Microsoft 365 default (the "Default" calendar permission is *AvailabilityOnly*). To check one person:

```powershell
$folder = (Get-MailboxFolderStatistics -Identity person@<your domain> -FolderScope Calendar |
           Where-Object FolderType -eq 'Calendar').Name
Get-MailboxFolderPermission -Identity "person@<your domain>:\$folder" -User Default
```

The calendar folder name depends on the mailbox language (e.g. "Kalender" in Danish), which is why the script looks it up. If the result is `None`, that person's free/busy time is hidden from colleagues and from {{APP_NAME}}.

**Option B: a group of people.** The app gets read access to the calendars of the members of a group you maintain. Use this if your policy doesn't allow Option A.

```powershell
New-DistributionGroup -Name "{{APP_NAME}} calendar users" -Type Security -Alias {{GROUP_ALIAS}}
Add-DistributionGroupMember -Identity {{GROUP_ALIAS}} -Member person@<your domain>   # repeat per person

$dn = (Get-Group {{GROUP_ALIAS}}).DistinguishedName
New-ManagementScope -Name "{{APP_NAME}} Calendar scope" -RecipientRestrictionFilter "MemberOfGroup -eq '$dn'"

New-ManagementRoleAssignment -Name "{{APP_NAME}} Calendar read" -Role "Application Calendars.Read" `
  -App <Object ID> -CustomResourceScope "{{APP_NAME}} Calendar scope"
```

Only **direct** members count; members of nested groups are not in scope. When people join the team, add them to the group. {{APP_NAME}} lists anyone whose calendar it can't read. (You can use an Entra administrative unit instead of a group: replace `-CustomResourceScope …` with `-RecipientAdministrativeUnitScope <admin unit id>`.)

#### Step 4: Check it

```powershell
Test-ServicePrincipalAuthorization -Identity <Object ID> -Resource <the mailbox from Option A, or a group member> | Format-Table
```

`Application Calendars.Read` should show `InScope = True`. For someone outside the scope (Option B), it should show `False`.

Changes can take **30 minutes to 2 hours** to take effect in Exchange.

#### Step 5: Decide and send us these details

* Directory (tenant) ID (from step 1)
* The option you chose, and for Option A the mailbox address
* The email domains your staff use in {{APP_NAME}}. {{APP_NAME}} only reads calendars at these domains.
* **Meeting subjects: yes or no.** If yes, {{APP_NAME}} stores subjects (never for private meetings) and shows them on its planning calendar to the person and their planners. With Option A, Exchange only returns subjects to colleagues who have *Limited details* access, so you would also need to run this for each person:

  ```powershell
  $folder = (Get-MailboxFolderStatistics -Identity person@<your domain> -FolderScope Calendar |
             Where-Object FolderType -eq 'Calendar').Name
  Set-MailboxFolderPermission -Identity "person@<your domain>:\$folder" -User Default -AccessRights LimitedDetails
  ```

  This also lets every colleague see that person's meeting subjects and locations in Outlook. Only do it if that fits your policy.
* **Tentative meetings: plan around them or not.** If yes, {{APP_NAME}} won't plan work into meetings marked tentative.

Send them to {{SUPPORT_CONTACT}}. We'll confirm when the connection is working.

#### Removing access

Either of these stops all access straight away. Exchange may take up to 2 hours to notice.

```powershell
Remove-ManagementRoleAssignment "{{APP_NAME}} Calendar read"
```

or delete "{{APP_NAME}} Calendar" under Entra admin center → Enterprise applications, which also removes the Exchange registration and its role assignment.

---

## Appendix B: Research notes

Findings from the feasibility research (2026-12-18) behind the decisions above:

* **RBAC for Applications** in Exchange Online replaces Application Access Policies. Scopes can be management scopes (recipient filters, including `MemberOfGroup`) or administrative units. Grants in Entra and in RBAC add together. Nested group members are out of scope. Changes take 30 min–2 h to apply. There is no scoped *ReadBasic* calendar role. [Microsoft Learn](https://learn.microsoft.com/en-us/exchange/permissions-exo/application-rbac)
* **getSchedule** works app-only. Limits: 20 addresses per call, a window under 62 days. Returns `busy`/`tentative`/`oof`/`workingElsewhere`/`free` items and working hours. Subject and location appear only when the person's sharing allows it. [API](https://learn.microsoft.com/en-us/graph/api/calendar-getschedule), [guide](https://learn.microsoft.com/en-us/graph/outlook-get-free-busy-schedule)
* **Scope covers only the mailbox in the URL**, according to an unanswered public report. This is the basis of anchor mode. [Tech Community](https://techcommunity.microsoft.com/discussions/officegraph/how-to-limit-getschedule-access-to-list-of-calendars/4071695)
* **Throttling:** 10,000 requests per 10 minutes and 4 concurrent requests for each app and mailbox pair. [Microsoft Learn](https://learn.microsoft.com/en-us/graph/throttling-limits#outlook-service-limits)
* **Change notifications:** Outlook event subscriptions last at most 10,080 minutes, or 1,440 with resource data. Up to 1,000 subscriptions per mailbox. Latency for events is listed as "unknown". [Microsoft Learn](https://learn.microsoft.com/en-us/graph/change-notifications-overview). Duplicates and created+updated pairs are still reported in 2026: [Q&A](https://learn.microsoft.com/en-us/answers/questions/5756062/receiving-multiple-change-notifications), [Q&A](https://learn.microsoft.com/en-us/answers/questions/1599963/microsoft-graph-api-webhook-sending-created-update), [Hookdeck guide](https://hookdeck.com/webhooks/microsoft-graph/guide-duplicates-ordering-retries-timeouts), [PnP blog, Sep 2026](https://pnp.github.io/blog/post/one-outlook-edit-became-two-microsoft-graph-events/)
* **Delta query on calendarView** encodes the date range in its token. Delta without a date range is beta-only. [Microsoft Learn](https://learn.microsoft.com/en-us/graph/delta-query-events)
* **EWS** in Exchange Online is being disabled from 2026-10-01, with full retirement on 2027-04-01. Graph is the only route. [MC1227454](https://mc.merill.net/message/MC1227454)
* **Free/busy across directories** between Microsoft 365 organisations is configured with cross-tenant access policies. It isn't needed here, because each directory gets its own connection. [Microsoft Learn](https://learn.microsoft.com/exchange/sharing/migrate-to-m365-xtap)
