# Feature inventory: InHouse → Briefish

*Phase 1 of [LARAVEL_PORT_PLAN.md](LARAVEL_PORT_PLAN.md). Built 2026-12-17 against InHouse at tag `reference-final-1` (plus the Phase 0 local-Supabase commits).*

This is the cross-reference between what InHouse does and what Briefish will do. The rule from the port plan applies: features won't map 1:1, and every drop or rework must be a deliberate choice, not a side effect of how the build went.

- **The detailed rows** are in [`inventory/`](inventory/), one file per domain. Each row is one user-visible feature or one below-the-UI business rule. Each row records the old e2e specs that cover it, the old code behind it, a decision, and the section of [BRIEFISH_DESIGN.md](BRIEFISH_DESIGN.md) it maps to.
- **The decision register** is [below](#decision-register). It holds the decisions that change many rows at once.
- **The final spec** is [BRIEFISH_DESIGN.md](BRIEFISH_DESIGN.md).

## Files

| File | Domain |
|---|---|
| [00-backend-index.md](inventory/00-backend-index.md) | Everything below the UI, as a completeness checklist: 112 tables, 104 SQL functions, 157 triggers, 4 cron jobs, 57 edge functions, 8 buckets, flags, the tenant template, and dead references |
| [01-auth-tenancy-shell.md](inventory/01-auth-tenancy-shell.md) | Login, onboarding, accounts, tenants, super admin, app shell, admin tabs |
| [02-people-roles-brands.md](inventory/02-people-roles-brands.md) | People, roles and permissions, titles, skills, teams, brands and brand access |
| [03-tasks-fields-config.md](inventory/03-tasks-fields-config.md) | Task list, task card, subtasks, comments, archive, field systems, Task Card designer, configuration |
| [04-scheduling-time-finance.md](inventory/04-scheduling-time-finance.md) | Schedule engine, calendars, bookings, time registration, capacity, workload, finance |
| [05-briefs-initiatives-maistro.md](inventory/05-briefs-initiatives-maistro.md) | Briefs, De-Briefer, Maistro, initiatives, phases and gates, the demo campaign |
| [06-ai-tools-llm.md](inventory/06-ai-tools-llm.md) | GhostwrAIter, brand knowledge, the other AI tools, the LLM platform, credits |
| [07-proofing-comms-platform.md](inventory/07-proofing-comms-platform.md) | Proofing, notifications, email, surveys, metrics, theming, storage, cron and ops |

### Decision values used in the rows

| Value | Meaning |
|---|---|
| `keep` | Same behaviour in Briefish; only the implementation is new |
| `rework` | The feature exists in Briefish, but its behaviour or model changes (the Notes say how) |
| `drop` | Not in Briefish v1 |
| `new` | In Briefish, with no equivalent in InHouse |
| `n/a` | An implementation detail of InHouse with no product meaning (e.g. Supabase plumbing) |

When a row's decision rests on a proposed default (P-nn), the row cites it. If that default changes, those rows change too. Most P-nn defaults have now been confirmed; they keep their IDs so the rows' citations still work.

## Method

1. **Eight parallel passes.** Seven domain passes plus a backend index. Each one read the routes, pages, hooks, RPCs, triggers, edge functions and e2e specs in its domain, plus the old docs. Behaviour was checked in the code wherever docs and code disagreed, and the discrepancies are noted in the rows.
2. **Completeness check.** Every table, RPC, trigger, cron job, edge function, bucket and feature flag is listed in `00-backend-index.md` and assigned to a domain.
3. **Cross-reference against the draft design spec.** This produced about 140 open questions. They were consolidated into the register below. The six questions that cut the most scope were put to the product owner, and recommended defaults were proposed for the rest.
4. **Final spec written,** and every row marked against it.

## Decision register

### Decided

| ID | Decision | Effect |
|---|---|---|
| D-00 | *(From the draft spec.)* Initiatives and the task/subtask hierarchy are dropped. Projects own Tasks and Milestones. Priority comes from milestones and is unique per tenant. Items are archived, never deleted. URL, query-string, static-view and spinner rules as in the draft. | Every `INI-*` row is dropped or reworked onto Projects. `SUB-*` rows are reworked onto Project/Task. |
| D-01 | **AI scope for v1:** De-Briefer, Maistro, GhostwrAIter, Brand knowledge builder. Team Advisor and Task forecast fold into Maistro. Dropped: Image and video generation (OpenArt), AssetBuild'r, DAM, RESEARCH'r, PredictAI, SearchDog, Prepare for end-point, LaunchPad, external tiles, `ai-module-run`, inbound MCP. | `06` rows `IM-*`, `VG-*`, `AB-*`, `DM-*`, `PD-*`, `RS-*` are dropped. `TA-01` and `TF-01` are reworked into Maistro. `BK-*` rows are kept or reworked. Credits now cover LLM calls only, priced from each model's real token cost (P-50). |
| D-02 | **Finance → hours reporting only.** No rates, cost, margin, budgets or job titles. Keep time reports (person, project, brand, task, work type, tag), the billable/non-billable split and CSV. | `FIN-*` rows are dropped except the hours parts. `TTL-*` rows are dropped. `MAI-05` (plan budget) and `FIN-13` are dropped. The Finance Manager role has no purpose. |
| D-03 | **A Reports area with real data** replaces the metrics dashboard. Surveys are dropped. Theming is cut to the tenant logo. The login contact form and `/features` are dropped. | `SRV-*` and `THM-*` rows are dropped, except `THM-06` (logo). `MET-*` rows are reworked into Reports. `AUTH-13`, `AUTH-14` and `EML-13` are dropped. |
| D-04 | **A Brief is its own record with a lifecycle** (draft → submitted → de-briefed → accepted), and accepting it creates the Project. The Brief owns its attachments, De-Briefer runs and Q&A thread. | `BRF-*` rows are reworked. `BRF-07` (brief identity) is now a real entity. |
| D-05 | **A Milestone is a dated checkpoint.** Tasks attach to the milestone they must be finished by. Maistro proposes milestones from the brief's dates. Tasks without a milestone are scheduled after all milestone tasks. Maistro's "tracks" are dropped. | `MAI-01`, `MAI-12`, `SCHED-03` and `SCHED-04` are reworked. |
| D-07 | **Roles:** Briefer, Creator, Planner, Tenant Admin, Superuser. Viewer, User Manager and Finance Manager are dropped. The roles use `spatie/laravel-permission`, with its tables in each tenant database (see [Tenancy](LARAVEL_PORT_PLAN.md#tenancy)), so its teams feature isn't used. Permissions and the role → permission mapping are seeded from code, with no tenant editor in v1. The package's direct per-user permissions are left available for later overrides. Superuser is a flag on the landlord user account plus a `Gate::before`, not a spatie role. A permission-parity snapshot test is kept. *(2026-12-18)* | `ROL-*` rows are reworked onto spatie. `ADM-03` and `ROL-05` (the matrix editor) are dropped. `SHELL-11` and `FIN-14` are dropped. |
| D-08 | **Platform:** hosted on Laravel Cloud (Postgres, queue workers, Reverb; AI output streams directly). No EU data-residency requirement and no customer API keys. Outlook/Graph sync waits for a feasibility study once there is real customer engagement. The calendar scrolls sideways beyond 10 tasks per screen width, as a starting value. *(2026-12-18)* | `LLM-07`, `LLM-10`, `DBR-07`, `BOOK-01`, `NEW-10` (calendar) |
| D-06 | **Strict brand isolation.** Planners need grants; only Tenant Admin and Superuser see all brands. Brand is required on every brand-owned record and enforced on the server. Brand names are hidden from people without access. The schedule is computed on the server over all work, with brands the viewer can't see shown as anonymous busy blocks. | `BRD-05`, `BRD-06`, `BRD-07`, `SCHED-01` and `TL-22` are reworked. |
| D-09 | **Freelancers in messaging.** For messaging, a freelancer Creator is treated like any other Creator: they read and write messages on the items they can see, including messages marked internal only. What they can see is still limited as in P-03. *(2026-12-18)* | `FRB-03`, `ROL-09`, `NEW-07` (07). P-04 changes to match. |
| D-10 | **Reference data.** Three kinds, each handled differently. **System values**, which code relies on, are PHP enums. Each value is also a row in the tenant's table with a `system_key`, seeded at provisioning, so tenant data always refers to an ordinary row. A Tenant Admin can rename or recolour a system row, but can't delete it or change what code relies on (the Task work type is never billable). A value added in a later release reaches existing tenants through a tenant migration. Where code relies on a category rather than a row (a status is open, complete or closed), the category is the enum and a tenant can't remove its last status in a category. **Defaults** are copied from a **template tenant** when a tenant is created, and belong to the tenant from then on. A Superuser edits the template tenant through the normal Tenant Settings screens, and changes reach new tenants only. **Platform data** (the model catalogue, model prices and the markup) stays in the landlord database and applies to every tenant at once. *(2026-12-19)* | `TEN-06`, `CFG-09`, `CFG-16`, `CAP-05`, `GW-03`. P-19 changes to match. |
| D-11 | **No public holidays and no Task Card reset.** The tenant holiday list is dropped. Days off are bookings, and company closures are all-in-tenant bookings (P-36). Once Outlook sync exists, each company decides what to block out in its own calendars. The Task Card designer has no "reset to defaults". *(2026-12-19)* | `SCHED-15` (holidays part), `TCD-04` dropped. P-34 changes to match. |

### Confirmed defaults

The product owner reviewed the proposed defaults on 2026-12-18. These were confirmed (P-11 and P-58 on 2026-12-19). "Today" describes InHouse behaviour, verified in the code. Where the decision differs from what was first proposed, the difference is in **bold**.

| ID | Topic | Today (InHouse) | Decision for Briefish | Rows |
|---|---|---|---|---|
| P-02 | Role-change guards | A user can change their own role (a user_manager can make itself planner); no last-admin guard | Nobody changes their own role; a tenant always keeps ≥1 Tenant Admin | `ROL-02`, `FRB-04` |
| P-03 | Freelancer | Freelancer creators see only assigned tasks, enforced in the UI only | Same rule, enforced on the server, plus the summary of their tasks' projects. **For messaging, freelancers are treated like any other Creator (D-09).** | `FRB-03`, `TL-22` |
| P-10 | Tenant choice at login | The last tenant is remembered on the server; with no stored choice, the oldest membership is used | People with more than one tenant are asked at every login, with the last-used tenant preselected | `ONB-09` |
| P-11 | Self-signup role | Domain self-signup creates an active **viewer** | An active **Briefer** after code verification. No approval step. *(confirmed 2026-12-19)* | `ONB-05` |
| P-12 | Tenant deactivate / delete | `is_active` only hides the tenant from the switcher; tenants can't be deleted; files are never purged | Deactivating blocks entry to the tenant. Deleting is a soft delete**, and a deleted tenant can be restored. There is no automatic purge: only a Superuser can purge a deleted tenant's data and files. Accounts left with no tenant are closed when the tenant is purged.** | `TEN-07`, `TEN-08`, `NEW-03` (01), `STO-06` |
| P-13 | Passwords | No forgot-password flow, minimum length 6 | Reset by **emailed code only, not a link, because email scanners use links up. After the reset the person logs in with the new password.** Minimum 10; login rate-limited; the login gate answers the same way whether or not the address has access | `AUTH-02`, `AUTH-10`, `EML-07` |
| P-14 | Impersonation | A one-time login link, plus an in-session "Switch user" that stores admin tokens in sessionStorage; the edge function also allows user_manager | Server-side impersonation only, started from a one-time link (for the private window). Audited, with a banner. Tenant Admins can impersonate non-admins in their own tenant; Superusers can impersonate anyone. | `ACCT-04`, `ACCT-05`, `ACCT-06`, `PPL-10` |
| P-15 | Removing a user | Remove closes the account by default (email scrubbed, login banned) or, as an option, only revokes the membership | Remove always ends the membership. The account is also closed if there is no other tenant. GDPR erasure is a separate Superuser action. | `ACCT-01`, `ONB-10`, `PPL-11` |
| P-16 | Profile visibility | `/profile/:id` shows anyone's logins, hours and comments, subject to RLS | Members see a short profile (name, role, skills). The person themselves and admins see the full profile. | `ACCT-07` |
| P-17 | Home page | Fixed cards plus a per-tenant role × card visibility editor | Fixed per role in code; no editor | `SHELL-10`, `SHELL-11`, `ROL-08` |
| P-18 | Platform pages | Beta flags, system health and user activity monitors, in-app editable user guide, new-version prompt, demo-data reset, onboarding tours | All dropped**, except demo data**. Hosting observability (Pulse/Nightwatch) replaces the monitors. **A Superuser can seed a new demo tenant with a known demo data set, or reset an existing demo tenant to that state. Only tenants marked as demo when created can be seeded or reset. The same seeder is used in development.** | `TEN-09`–`TEN-12`, `SHELL-08`, `SHELL-12`, `SHELL-15`, `OPS-08`–`OPS-15`, `DEM-03` |
| P-19 | New-tenant defaults | 18 template files, several for dropped features | **Copied from the template tenant (D-10):** statuses, work types, skills, project types, sizes, regions, brief template, Task Card layout, working day and proofing sequences, by the tenant provisioning job, which can safely be re-run. **System values come from code (D-10). No holidays (D-11).** | `TEN-06`, `CFG-16` |
| P-20 | De-Briefer as a gate | Advisory score only; Maistro on the task card skips De-Briefer entirely | Maistro is blocked while blocking questions are unanswered, unless a Planner overrides and records why. Questions go to the Briefer in the Brief's thread. The standalone wizard is dropped. | `DBR-04`, `DBR-11` |
| P-21 | Project fields | Initiatives had status, type, size, region, budget, objective and LIVE date. Brief data sat on the top-level task. | Name, brand, type, size, region, **languages (one or more, from the Brief; see P-23)**, status (active / on hold / completed), owner, requester, description, start, deadline, plus Field Library Project fields, documents and a thread | `INI-02`, `INI-03`, `CFG-10`, `CFG-12` |
| P-22 | How archiving is stored | `tasks.archived` flag; many other things are hard-deleted | An `archived_at` column on all archivable models (not SoftDeletes). Archiving a project archives its tasks. Configuration options are retired or merged, never deleted. Only the uploader can remove a mistaken file. | `ARC-01`, `OPT-01`, `SUB-04`, `FLD-14` |
| P-23 | Language of AI output | Hardcoded to English | **A tenant list of languages, with a default. A Brief has one or more languages, which are copied to its Project. AI output uses the item's languages (GhostwrAIter lets the person choose when there are several), or the tenant default when there are none.** | `MAI-*`, `DBR-*`, `GW-*` |
| P-24 | Filter memory | Kept in sessionStorage per browser, lost when the browser closes | Filters in the query string, and the last filters for each list saved per user on the server | `TL-09`, `CAL-04` |
| P-25 | Task list | Top-level tasks only; a read-only Kanban view; client-side "load more" | A flat list of all tasks with Project and Milestone columns, server-side paging, a per-user column choice. Kanban dropped. | `TL-*` |
| P-26 | Field system | Three overlapping systems | One Field Library for Brief, Project and Task. Typed tables for options that have meaning (statuses with open/complete/closed/handover flags, work types, sizes, regions, project types). Per-field role permissions, field categories and JSON import/export are dropped. | `FLD-*`, `CFG-*` |
| P-27 | Maistro output | Writes a JSON plan, which is pushed into subtasks; regenerating overwrites the plan; push hard-deletes stale subtasks | Maistro produces a draft plan (milestones, tasks, estimates, skills, suggested assignees, dependencies, revision rounds). A Planner reviews it, then creates real records. Re-running on an existing project only proposes additions and changes. Nothing with time logged is ever removed. | `MAI-01`, `MAI-03`, `MAI-06`, `MAI-08` |
| P-29 | Gates, tracks, phase durations | Gates are advisory checklists. Plan tracks group the subtasks. Phase durations per size feed only the initiative phases. | All dropped | `INI-07`, `INI-08`, `INI-15`, `CFG-11`, `MAI-12` |
| P-30 | Revision phases | Tenant-wide 70% / 20%, measured in working time | Tenant defaults, overridable per task, with the wait in working days **or working hours**. Waits that overrun are flagged. **The UI shows and takes the split as round durations rather than exact percentages (to be designed).** | `SCHED-10` |
| P-31 | Dependencies | One predecessor per task; a cycle anywhere blanks every schedule | Several predecessors, **all in the same project**. Cycles are refused when set. The engine isolates failures to the tasks involved. | `SCHED-05`, `SCHED-06` |
| P-32 | Fixed start (pin) | A pin, drag-to-pin and drag-to-reassign on Planner Home | Kept (not in the draft spec) | `SCHED-07`, `SCHED-08`, `CAL-06`, `CAL-07` |
| P-33 | Remaining time and overruns | Remaining = share − registered hours, and an overrun task silently disappears from the schedule | "Time remaining" is entered on the registration screen, per assignee. An overrun is flagged "estimate exceeded" and stays on the schedule (1 h) until someone updates it. | `SCHED-12`, `TIME-02` |
| P-34 | Working days and holidays | Mon–Fri hard-coded, no holidays, one capacity figure | Working days per tenant, capacity per person in hours per day. **No holiday list: days off are bookings (D-11).** | `SCHED-15`, `CAP-*` |
| P-35 | Registration prompt | pg_cron every 15 minutes, and a realtime popup only if a browser tab is open | An in-app prompt pushed over websocket at the tenant's prompt time, plus an email reminder once days become overdue. **The email shows the proposed registration, with Confirm and Edit buttons. Both open the app (no login token in the link); Confirm registers and shows a summary with a chance to change or undo. Tasks close to overdue (at least 80% of time remaining used, or deadline within 2 working days) prompt for a new time remaining. A changed time remaining notifies the Task's owner.** The stopwatch and the manual workload email are dropped. | `TIME-05`, `TIME-10`, `WL-02` |
| P-36 | Bookings | Daily or weekly recurrence; editing rewrites the past; one-off deletes erase history; multi-attendee bookings can't be created from the UI | Daily or weekly; single-occurrence cancel; editing a series changes the future only; past bookings are never deleted; multiple attendees; a week-grid bulk entry. **An all-in-tenant option in place of attendees, which also covers people who join later (D-11).** | `BOOK-*` |
| P-37 | Planner extras | Unassigned-tasks sheet, quick New Task, hide-empty rows, an admin time-tracking report | Keep the unassigned panel and hide-empty. New Task requires a project. The time report moves to Reports. | `CAL-12`, `CAL-13`, `TIME-13` |
| P-40 | Proof model | Standalone proofs (task link optional), several files per version, brand not enforced | A proof always belongs to a Task and has its brand; one file per version | `PRF-01`, `PRF-26` |
| P-41 | Proofing sequences | ProofAI "approval flows" can be configured but are never enforced | Tenant proofing sequences, chosen per task and enforced. The number of steps gives the scheduler's revision rounds. | `PRF-21`, `PRF-22` |
| P-42 | Approval | Any reviewer's click sets the proof status; the last click wins; not tied to a version | Per version and per step, with N approvals needed; the approved version is locked | `PRF-11` |
| P-43 | External review | A token link; the reviewer sees every comment and can approve | Token link limited to one proof, 30-day expiry, revocable, shows external-visible comments only; approval only where the step allows it | `PRF-12`, `PRF-18` |
| P-44 | Notifications | Proofing is email-only; nothing is ever pruned; "Clear all" hard-deletes; no preferences | Proof events also go to the bell. Notifications are pruned after 90 days. "Mark all read" deletes nothing. Optional email for direct messages and mentions unread after 15 minutes**. It is on by default, and the person can turn it off in Profile → Preferences. The setting belongs to the account and applies in every tenant.** | `MSG-*`, `PRF-17` |
| P-45 | Messaging | Flat task comments with mentions; admin → user messages with no reply | Threads on Brief, Project, Task and proof, with replies, edit/delete of your own messages, and attachments. Two-way direct messages between any members. | `COM-*`, `MSG-05` |
| P-46 | Email types | About 11 application emails plus auth emails, only 3 using tenant branding | Login code, password reset **code**, invitation (new account), invitation (existing account), proof review request, proof reminder and overdue, message digest, time-registration overdue, platform alert (to Superusers). Tenant emails carry the app name and tenant logo; the platform alert carries the app name only. | `EML-*` |
| P-50 | Credits | Abstract credits, charged only on image and video; a tenant admin can top up their own tenant | Abstract credits per tenant, priced from real cost: the token usage reported with each call × the model's USD prices (with effective dates) × a markup that tenants don't see. Only the Superuser grants credits and sets prices and the markup. Each call is charged when it ends, so the balance may go slightly negative; at or below zero, new calls are refused. There is a ledger and per-module usage. A daily 04:00 job reconciles computed cost against provider-reported cost, and the Superuser sees it as a graph of the past N days. A settled day that deviates beyond the threshold raises a platform alert. Per-user caps are dropped. | `CR-*`, `LLM-09`, `LLM-11` |
| P-52 | Brand knowledge model | Three overlapping stores (voice columns, knowledge sections, `brand_fields`) | One brand profile: tone, rules, protected words, examples, knowledge sections and entries, files and imagery. The builder drafts it and a Tenant Admin reviews before saving; it never creates brands. | `BK-*`, `BRD-02` |
| P-53 | AI access by role | Every member can use every tool | As in the capability table: Briefers get De-Briefer on their own Briefs; GhostwrAIter is for Creators and up; Maistro is for Planners and up; the Brand builder is for Tenant Admins | `AI-11`, `MAI-14` |
| P-54 | Invited, not yet signed up | A new account is active straight away. An existing account's invitation is pending until accepted. | Shown as "Invited". Can be assigned and scheduled from their start day. | `ONB-02`, `ONB-03`, `PPL-13` |
| P-55 | Sessions | No idle timeout. Sign-out affects only the current browser. | **48-hour** idle timeout with a "log in again" prompt**, so people who use the app every other day don't have to log in each time**. SSO tenants can turn off passwords. | `AUTH-07`, `AUTH-08` |
| P-56 | Staffing several people on one plan item | All resources become assignees with an equal split | One Task. % shares come from each person's planned hours. The Planner can split it during review. **People without access to the brand are not considered at all.** Among the rest, assignees are chosen by skill, then least forward load. | `MAI-07`, `TA-01` |
| P-57 | Final files | A `final_files` attachment field on the top-level task | Deliverables are the approved final proof versions; the Project page lists them | `CARD-17` |
| P-58 | Audit log | Only impersonation and login-link attempts are logged (`impersonation_audit_log`), with no UI to read it. Superuser tenant switching isn't logged, despite the docs. | One append-only audit log covering impersonation, tenant entry, tenant lifecycle (including demo seed and reset), platform settings, role and brand-access changes, removals, GDPR erasure and file removal. Platform events in the landlord database, tenant events in the tenant database. Pruned after 2 years. Superusers see all of it; Tenant Admins see their own tenant's entries. *(confirmed 2026-12-19)* | `ACCT-06`, `TEN-03` |

### Still to confirm

"Today" describes InHouse behaviour, verified in the code. The proposal is what BRIEFISH_DESIGN.md currently says, marked there as **(proposed, P-nn)**.

| ID | Topic | Today (InHouse) | Proposed for Briefish | Rows |
|---|---|---|---|---|
| P-04 | Internal / external | Internal = everyone except viewer and briefer. External proof reviewers see internal comments. | Internal = Creators (including freelancers, per D-09), Planners and Tenant Admins. External = Briefers and link reviewers. Messages and comments can be marked internal-only. | `ROL-09`, `COM-04`, `COM-06`, `PRF-18` |
| P-05 | Teams | Admin-curated teams that only group Planner Home and reports; `is_lead` is dead | Dropped. Replaced by user tags shared across the tenant, managed by Planners and admins, used for calendar filters and report grouping. | `TEM-*`, `CAL-05` |
| P-28 | AI help on the brief | Paste & auto-fill, meeting transcription, per-field assist, readiness panel, RESEARCH'r panel | Keep paste & auto-fill (from text or a document). The readiness panel is merged into De-Briefer. Everything else is dropped. | `BRF-10`–`BRF-15` |
| P-51 | GhostwrAIter scope | Short- and long-form, edit, repurpose, brand check, proofread, drafts, banner preview, send to briefer, 4 languages | Keep short- and long-form, edit, brand check, proofread, drafts, and sending to proofing as a task asset. Drop repurpose and banner preview. Languages: Danish and English. | `GW-*` |

## InHouse defects not to carry over

Found while building the inventory. Each one is either designed out of the new spec or listed so that Phase 3 tests for it.

**Security and access**

- `seed_tenant_defaults()` can be called anonymously. `survey-tick` and `proof-feedback-tick` can be triggered with the public anon key (`OPS-07`).
- Brand is a server-side boundary for tasks only. Proofs, briefs, De-Briefer analyses, transcripts and notifications are filtered by tenant only (`BRD-06`, `PRF-26`). Deleting a brand makes its DAM assets visible to the whole tenant (`BRD-01`).
- Creators can read every colleague's time registrations and notes (`TIME-14`). `getTimeEntries` reads tenant-wide with the service role (M11, `TIME-15`).
- Nine "write" permissions exist only in the UI. Task archive has no permission check at all.
- M2, M5 and the H2 auth hook are still open in the old code (`STO-07`, `OPS-16`, `EML-15`).

**Data integrity**

- The Manage User save is six separate writes. For a user_manager, the rename silently does nothing and brand edits fail after the other writes have landed (`PPL-05`).
- Rate history: every hour is priced at today's rate, and mixed currencies are summed (`FIN-08`, `FIN-11`). This is moot after D-02.
- An overrun task disappears from the schedule (`SCHED-12`). Day auto-complete compares registered with scheduled hours, which matches only by coincidence (`TIME-04`).
- Editing a recurring booking rewrites past occurrences. Deleting a one-off erases history (`BOOK-04`, `BOOK-05`).
- Sorting the task list orders only the first 50 loaded rows. Link-preset saves are broken. Duration presets are read by nothing.

**Broken references**

- `phase_brief_field_config` and `phase_responsibility_guidelines` don't exist.
- `task_bookings` was dropped but is still written.
- `regenerate-summary` is invoked but doesn't exist.
- `survey-tick` filters on a value that its CHECK constraint forbids.

**Behaviour**

- The task-completed survey emails every briefer in the tenant.
- The top half of the metrics dashboard is hardcoded data.
- The AssetBuild'r public approval link is broken end to end.

## Next steps

1. **Review.** The product owner reviewed the proposed defaults on 2026-12-18, and confirmed P-11 and P-58 on 2026-12-19. P-04, P-05, P-28 and P-51 are [still to confirm](#still-to-confirm). Changes to a P-nn ripple to the rows that cite it.
2. **Phase 2 foundations,** following the port plan, on Laravel Cloud (D-08).
3. **Phase 3,** domain by domain. Each behaviour spec starts from that domain's inventory rows marked `keep`, `rework` or `new`. The old e2e specs listed in those rows are the acceptance tests to adapt.
