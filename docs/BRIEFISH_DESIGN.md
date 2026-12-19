# **Briefish design**

*Version 1.1, 2026-12-18. Version 1.0 (2026-12-17) replaced the first draft (in git history). It combined that draft, the Phase 1 feature inventory of InHouse ([FEATURE_INVENTORY.md](FEATURE_INVENTORY.md)) and the scope decisions made while building it. Version 1.1 adds the product owner's review of the proposed defaults.*

**How to read this.** Statements without a marker come from the original draft or from a decision the product owner has made. Statements marked **(proposed, P-nn)** are recommended defaults that still need confirming. Statements marked **(to be designed)** are decided in principle, but their detailed design hasn't been done yet. The decision register in [FEATURE_INVENTORY.md](FEATURE_INVENTORY.md#decision-register) lists each one with what InHouse does today and why the default was picked. Inventory row IDs (e.g. `SCHED-07`) point at the detailed rows in `docs/inventory/`.

Briefish is a management tool built for managing creative teams in the advertising industry.

It's a multi-tenant SaaS product. A tenant is a customer of an advertising agency that has placed some of its own staff with the customer to support the customer's in-house team.

NOTE: "Briefish" is the development name, not the final marketing name. A configuration variable sets the deployed app name. That name is used everywhere the UI, emails and AI prompts would otherwise mention the product.

# **Scope of v1**

| Area | In v1 | Not in v1 |
|---|---|---|
| Work model | Briefs, Projects, Milestones, Tasks | Initiatives, phases, gates, the task/subtask hierarchy |
| AI | De-Briefer, Maistro (which absorbs the old Team Advisor and Task forecast), GhostwrAIter, Brand knowledge builder | Image and video generation, AssetBuild'r, DAM, RESEARCH'r, PredictAI, SearchDog, the LaunchPad hub, the generic "run any prompt" module |
| Scheduling | Fluid scheduler, calendars, bookings (unassignable time), project Gantt | Outlook calendar sync (planned after v1, see [OUTLOOK_CALENDAR.md](OUTLOOK_CALENDAR.md)) |
| Time | Time registration, hours reporting (billable/non-billable) | Rates, cost, margin, budgets, job titles, the Finance area |
| Review | Proofing with versions, annotations, sequences and external review links | AI proof-checking as a separate tool (GhostwrAIter's proofread stays) |
| Communication | Messaging threads on items, direct messages, notification bell, email notifications | Surveys |
| Reporting | One Reports area: time report and metrics, all from real data | The old metrics dashboard and its card builder |
| Branding | Tenant logo, configurable app name | Per-tenant colour, font and token theming |
| Platform | Tenants, System Settings, impersonation, SSO-ready auth | Login-page contact form, in-app marketing page, editable in-app user guide, beta-flag framework |

# **Unique aspects**

Some aspects of how the tool is used are specific to it.

## Customer and agency roles

Both agency staff and customer staff use the tool. Every person has exactly one role in each tenant they belong to. There are five roles:

* **Briefer**: a customer role. Submits a "brief", i.e. a project description.
* **Creator**: a customer role that does the actual creative work. A Creator can also be tagged as a "freelancer", meaning not a direct employee of the customer.
* **Planner**: agency staff. Plans and manages Creators' work and talks to Briefers about status and so on.
* **Tenant Admin**: agency staff. Manages one tenant, its users and its settings.
* **Superuser**: agency staff. Manages the platform and all tenants.

The old app had three more roles: Viewer, User Manager and Finance Manager. They are not carried over. Viewer's read-only access is covered by Briefer. User Manager's job belongs to Tenant Admin. Finance Manager has no purpose now that finance is out of scope.

### What each role can do

"Granted brands" means the brands the person has been given access to (see [Brands](#brands)).

| Capability | Briefer | Creator | Planner | Tenant Admin | Superuser* |
|---|---|---|---|---|---|
| Create, edit and submit own Briefs | ✓ | – | ✓ | ✓ | ✓ |
| Answer De-Briefer questions on own Briefs | ✓ | – | ✓ | ✓ | ✓ |
| Run De-Briefer on any Brief, accept a Brief, run Maistro, create Projects | – | – | ✓ | ✓ | ✓ |
| See Projects in granted brands (project page, milestones, Gantt) | read-only | ✓ | ✓ | ✓ | ✓ |
| See Tasks in granted brands | own Projects' task summary only | ✓ (freelancer: assigned only) | ✓ | ✓ | ✓ |
| Edit any field on a Task or Project | – | – | ✓ | ✓ | ✓ |
| On own assigned Tasks: change status, enter remaining time, add assets, comment | – | ✓ | ✓ | ✓ | ✓ |
| Archive Projects and Tasks | – | – | ✓ | ✓ | ✓ |
| Reorder milestone priority | – | – | ✓ | ✓ | ✓ |
| See other people's calendars | – | – | ✓ | ✓ | ✓ |
| Book unassignable time | own | own | anyone | anyone | anyone |
| Pin (fixed start) and drag tasks on the calendar | – | – | ✓ | ✓ | ✓ |
| Register time | – | ✓ | ✓ | ✓ | – |
| See other people's time registrations | – | – | ✓ | ✓ | ✓ |
| Reports (time, metrics) | – | own hours | ✓ | ✓ | ✓ |
| GhostwrAIter | – | ✓ | ✓ | ✓ | ✓ |
| Review and approve proofs when named as reviewer | ✓ | ✓ | ✓ | ✓ | ✓ |
| Send proofs for review | – | ✓ | ✓ | ✓ | ✓ |
| See the alert icon | – | – | ✓ | ✓ | ✓ |
| People management (invite, edit, remove, brand access) | – | – | – | ✓ | ✓ |
| Tenant settings, including running the Brand knowledge builder | – | – | – | ✓ | ✓ |
| Log in as another user | – | – | – | ✓ (non-admins in own tenant) | ✓ |
| See all brands without grants | – | – | – | ✓ | ✓ |
| Audit log | – | – | – | own tenant | ✓ |
| System settings | – | – | – | – | ✓ |

\* A Superuser has these rights only inside a tenant they have chosen (see [Onboarding and tenant membership](#onboarding-and-tenant-membership)).

Rules:

* Every permission is enforced on the server. The frontend only hides what the server would refuse anyway.
* Nobody can change their own role. Every tenant must keep at least one active Tenant Admin, and the platform at least one Superuser. Superusers are created by an artisan command, not through the UI. InHouse's hardcoded "protected owner" account is not carried over.
* Changing a role, removing a person and editing brand access are each a single all-or-nothing operation.

### How roles and permissions are implemented

Roles and permissions use `spatie/laravel-permission`, installed in each tenant's database (see [Tenancy](LARAVEL_PORT_PLAN.md#tenancy)). That way a person's role is per tenant, as the model requires, without the package's *teams* feature.

* **Permissions.** Each capability in the table above is one or more named permissions, e.g. `briefs.accept` or `schedule.edit-others`. Permissions and the default role → permission mapping are seeded from code. In v1, tenants have no screen for editing them.
* **Overrides later.** The package lets a person be given extra permissions directly, on top of their role. Nothing in v1 uses this, but it is how per-user overrides would be added if needed.
* **Policies.** Policies check the named permission first. They then apply the rules a permission alone can't express: brand access, freelancer scope, "own task", "own brief".
* **Superuser** is not a spatie role. It is a flag on the user account, because a Superuser belongs to no tenant. A `Gate::before` grants a Superuser every permission. Tenant and brand scopes still apply, so a Superuser acts only inside the tenant they have chosen. System Settings checks the flag.
* **Frontend.** The permissions for the current tenant are passed to the frontend as a list, for a `useCan()` helper that only shows or hides UI.
* **Tests.** A permission-parity snapshot test records the exact permission set for each role, so that widening a grant always shows up as a reviewable change.

### Freelancers

A freelancer Creator sees only the Tasks assigned to them, plus the summary and brief of those Tasks' Projects. This is enforced on the server.

For messaging, a freelancer is treated like any other Creator: they can read and write messages on the items they can see, including messages marked internal only.

### Internal and external

Some messages and comments are meant only for the delivery team. **(proposed, P-04)**:

* **Internal** means the in-house delivery team: Creators (including freelancers, see [Freelancers](#freelancers)), Planners and Tenant Admins.
* **External** means Briefers and people without an account who review through a link.

Messages and proof comments are visible to everyone on the item by default. An internal author can mark one as *internal only*, and external people never see it.

## AI modules

v1 has these AI tools:

* **De-Briefer** analyses a Brief and makes sure it is complete, which saves rounds of back-and-forth.
* **Maistro** takes a Brief and generates a Project with Milestones and Tasks. The Tasks have estimates, required skills, suggested assignees, dependencies and revision rounds. Maistro also does the staffing advice and task forecasting that were separate tools in the old app.
* **GhostwrAIter** writes text content from a Brief or Task and the brand's configuration (tone of voice and so on). It covers short- and long-form writing, editing, brand check, proofreading and saved drafts, and can send a draft to proofing. Repurposing and banner preview are dropped. **(proposed, P-51)**
* **Brand knowledge builder** drafts a brand's tone of voice, writing rules, protected words and knowledge from its website and example texts. A Tenant Admin reviews the draft before it is saved. It works on an existing brand and never creates brands.

Maistro's output is a **draft plan**: milestones, tasks, estimates, required skills, suggested assignees, dependencies and revision rounds. A Planner reviews and edits the draft, then creates the real Milestones and Tasks from it. Running Maistro again on an existing Project only proposes additions and changes, which the Planner again reviews. Nothing that has time registered against it is ever removed.

See [AI platform](#ai-platform) for models, credits and limits.

## Skills

Each Creator has a set of skills, which tell the system what kind of work they can be given, e.g. "Video editing". Skills come from a tenant skill library that the Tenant Admin maintains. It is seeded with a standard set and organised in sections. Planners can hold skills too. A skill can't be deleted while anyone holds it; it is archived instead.

## Brands

One customer can have several "Brands", or other business areas, that must be kept 100% apart. Each person is given access to the brands they may see. Only Tenant Admins and Superusers see every brand without a grant. Planners need grants like everyone else.

* Every Brief, Project, Task, proof, message thread, GhostwrAIter draft and brand-knowledge item belongs to exactly one brand. Brand is required.
* A Task always has its Project's brand. If a Project moves to another brand, its Tasks move with it.
* Isolation is enforced on the server for every brand-owned record, including direct links, search, pickers and notifications.
* People who can't see a brand can't see its name either. That covers filter lists and "access denied" messages.
* Only people with access to a Task's brand can be assigned to it, whether by hand or by Maistro.
* Scheduling works across all brands. Someone who can't see a brand sees that brand's work on the calendar as anonymous "busy" blocks. Without this, people would look free when they aren't.
* Brands are never deleted, only archived.

A brand's configuration feeds the creative process and the AI tools: tone of voice, writing rules, protected words, example texts, knowledge sections and imagery (logos, reference images). The display term for "Brand" is configurable per tenant, in singular and plural forms.

## Brief: how a project gets created

A Brief is the input to creating a project; a project would typically be an advertising campaign. A Brief is its own record. It is written as free text plus a set of fields from the tenant's brief template: brand, project type, languages, channels, goal, key dates and so on.

A Brief has one or more **languages**, from the tenant's language list. They default to the tenant's default language. They are copied to the Project when the Brief is accepted, and they set the language of AI output (see [AI platform](#ai-platform)).

### Brief lifecycle

1. **Draft.** A person can keep several drafts per tenant. "Paste and auto-fill" can fill the fields from pasted text or an uploaded document. InHouse's readiness panel becomes part of De-Briefer, and its other AI helpers on the brief are dropped. **(proposed, P-28)**
2. **Submitted.** Required fields are checked. Attachments stay with the Brief.
3. **De-briefed.** De-Briefer scores the Brief for completeness and lists questions, marked blocking or non-blocking. The questions go to the Briefer in the Brief's message thread. The Briefer can update the Brief, and De-Briefer can be run again.
4. **Accepted.** A Planner accepts the Brief. They either run Maistro or create the Project by hand. Accepting creates exactly one Project, which links back to the Brief.
5. **Rejected or withdrawn.** The Brief is archived with a reason.

Gating: Maistro won't run while blocking questions are unanswered, unless the Planner overrides this and records why.

A Planner can also create a Project without a Brief, e.g. for ongoing work.

## Task scheduling aka booking

Scheduling is designed for a fluid environment. Short tasks, often less than a day, are managed daily or several times a day, and Creators work across several projects.

The scheduler runs on the server over all of a tenant's work. It is a port of the InHouse schedule engine (`src/lib/schedule`) and its unit tests, extended as described below. Nothing is stored. Schedules are worked out again whenever they're needed, so every change takes effect immediately.

Features:

* **Fluid scheduling.** Only one task is scheduled for a person at any moment, so scheduling conflicts can't happen.
* **Dynamic.** Every change updates the schedule straight away. Changing the estimate of an early task immediately shows the knock-on effect further down the line.
* **Revision phases.** Work on a task is often split into a "first draft" phase, a wait for feedback or approval, and a final phase. When this is chosen, the scheduler leaves gaps in the task where other work can go. It also makes clear that the task depends on someone outside, who will need following up.
  * A task has a number of revision rounds. The tenant sets the default work split per phase and the default wait length (e.g. 70% first phase, 2 working days' wait), and each task can override them. A wait can be given in working days or working hours.
  * The work split is stored as percentages, but the UI must show and take it as sensible round durations (e.g. "2 h, then 1 h"), not exact percentages of the estimate. **(to be designed)**
  * A wait that nothing fills is shown as "Awaiting feedback: [who]". A wait that runs past its planned length is flagged to the Planner.
* **Milestone-based priority.** Projects run in parallel, so a task's priority comes from the milestone it belongs to. Milestone priorities are unique within a tenant. This makes it obvious why one task is delayed by another, and who needs to make the priority call.
  * Tasks without a milestone are placed after all milestone tasks, oldest first.
  * Placement order is: pinned tasks, then dependencies, then milestone priority, then creation time.
* **Dependencies** are optional. A Task can depend on one or more other Tasks in the same Project, and is then scheduled after them. Dependencies between projects aren't allowed. A dependency that would create a loop is refused when it is set. If a loop somehow exists anyway, only the tasks involved are left unscheduled and flagged. Everyone else's schedule is still worked out.
* **Unassignable time.** Holidays, meetings and other unassignable time can be added to the schedule, and work is placed around it. These "bookings" can be one-off or repeat daily or weekly, and can be all-day or timed. A booking can have several attendees.
  * Instead of attendees, a booking can be marked **all in tenant**, e.g. for a company closure. It then applies to everyone who is scheduled in the tenant, freelancers included, and to people who join after it was created. Like any booking, it is an expectation that each person confirms or corrects when registering time. Only Planners and Tenant Admins can create one.
  * A manager can fill in a Creator's fixed items for the week in one go, using a week grid.
  * Cancelling one occurrence of a repeating booking leaves the others alone. Editing a series changes only the future occurrences.
  * Past bookings are never deleted, because time registrations refer to them.
  * After v1, Outlook free/busy time will be read in and treated like bookings (see [OUTLOOK_CALENDAR.md](OUTLOOK_CALENDAR.md)). So that it slots in later, the v1 engine takes unavailable time as generic intervals per person, not by reading bookings directly.
* **Fixed start ("pin").** A Planner can pin a task to start no earlier than a set time, by dragging it on the calendar or in the task card. Pinned tasks are placed first.
* **Time remaining, not percent complete.** Estimates are corrected by entering how much time is left. The default is the last figure for time left minus the hours registered since. A task that runs over its estimate is never quietly dropped from the schedule. It stays on the schedule, flagged "estimate exceeded", with 1 hour left, until someone enters a new figure for time left or closes it.
* **Close link to time registration,** so that people actually use it. The registration screen first suggests the tasks that were scheduled for the day just finished. If the person did the work they were scheduled for, it's a one-click operation. Flagging "estimate exceeded" or "unscheduled work came up" for the Planner is easy.
* **Daily effort limit.** Background tasks can be capped at, say, 1 hour per day.
* **Percentage allocation.** For a task with several assignees, the split of the work can be set as percentages; the default is an even split. A "start together" flag means they MUST all start together, at the earliest moment when all of them are free.

Impossible configurations, such as dependency loops, are caught when they are set up and are also shown as an app-wide alert to Planners and Tenant Admins (see [Alert icon](#alert-icon)). Other problems that appear there: a deadline or milestone date that will be missed, a pin that can't be honoured, a pin set before its dependency ends, an overdue time registration, and a task with no assignee or no estimate.

Working time:

* The tenant sets its time zone, working days (default Monday to Friday), day start and standard bookable hours per day. There is no list of public holidays: days off are entered as bookings, and company closures as all-in-tenant bookings.
* Each person has a capacity in hours per day, which defaults to the tenant standard.
* A person's start day: no work is scheduled, and no time registration is asked for, before it.

## Time registration

* **The schedule is an expectation; registration is the record.** Everything on the schedule, Tasks and bookings alike, is only what is expected to happen until the person registers their time. So every working day is registered, including days covered by a booking such as a holiday or a company closure. Someone who works 2 hours on a closure day registers those 2 hours on the Task and the other 6 on the closure. Someone who doesn't work confirms the 8 hours off. Because the registration screen is pre-filled from the schedule, a day that went as planned takes one click to confirm.
* Time is registered per person, per day, per subject. The subject is a Task, a booking, or a plain work type (e.g. "admin"). There are no clock times.
* **Registration screen.** It shows the working days still owed, from the person's first unregistered day up to today. It is pre-filled from what the scheduler planned for those days. Confirming writes the hours for each day and marks the day complete, all in one step. Confirming the same day twice doesn't double the hours.
* Each task row also asks for **time remaining**. Rows can be added for unscheduled work. Each row can be flagged "unscheduled work came up", with a note. The flag goes to the person's Planners.
* **Tasks close to overdue.** The screen asks for an updated time remaining on any task that is close to overdue, meaning either:
  * its estimate is nearly used up: at least 80% of the time remaining has been registered since it was last set (80% is a starting value), or
  * its deadline is within 2 working days and it isn't complete.
* **Planner notified of changes.** When a person enters a time remaining that differs from the suggested figure, the Task's owner is notified.
* **Prompt.** Each tenant sets a daily time for the registration prompt. At that time a reminder appears in the app (pushed by websocket) for anyone with days still owed.
* **Email reminder.** If days stay owed for longer than the tenant's limit, the person gets an email reminder. The email shows the proposed registration for the owed days and has two buttons:
  * **Confirm** opens the app, registers the proposed hours and shows a summary of what was registered, with a chance to change or undo it.
  * **Edit** opens the registration screen in the app.

  The links carry no login token. The person must be logged in, or log in first, before anything is registered, so an email scanner that follows a link can't register time.
* The scheduler starts from the first unregistered day. Days already registered count as history.
* Who sees what: people see their own registrations. Planners and Tenant Admins see everyone's.
* The old stopwatch widget is not carried over.

## Proofing

A Task can have assets attached, usually drafts of content: text, images, PDFs, audio or video. An asset can be submitted for review, and the reviewer then opens it in the Proofing window. That window shows the content and takes annotations, for example rectangles drawn on a JPG or a timestamp in a video. Each annotation has text, which appears in a review pane. New versions can be uploaded until one is approved.

Details:

* **What a proof is.** A proof always belongs to one Task and has that Task's brand. Each version is one file. PDFs are shown page by page, and annotations are made per page.
* **Proofing sequences.** In tenant settings, the Tenant Admin defines standard proofing sequences: ordered steps, each with a reviewer type (internal role, Briefer, or a named or external person), the number of approvals needed, and a default due time. Each Task picks a sequence. The number of review steps gives the scheduler's number of revision rounds.
* **Approval.** Decisions are made per version and per step. A step is done when the required number of reviewers have approved. Any "changes requested" sends the work back for a new version. An approved final version is locked.
* **Reviewers.** Internal reviewers review in the app. External reviewers get a link that works without logging in. The link is limited to one proof, expires after 30 days by default, can be revoked, and shows only external-visible comments. Externals can approve only when their step allows it.
* **Notifications.** Review requested, new comment, decision, due soon and overdue all go to the bell and the item's message thread. External reviewers get them by email.
* **Comments.** Comments can have replies, and their authors can edit or delete them. A reviewer can mark a comment resolved once it has been dealt with in a new version.
* **Activity log.** Every proof keeps a log of uploads, versions, comments, decisions and sharing, and shows it on the proof.
* GhostwrAIter can send a draft to proofing as a new asset on its Task.

## Messaging and notifications

The app has its own communications module, with Slack-style messaging attached to items: Briefs, Projects, Tasks and proofs. A notification "bell", fed by websocket push, tells users about new messages.

* **Threads.** Every Brief, Project, Task and proof has a message thread. Messages can have replies and @mentions. Authors can edit and delete their own messages; a deleted message shows a "deleted" placeholder. Files can be attached. A message can be marked internal only (see [Internal and external](#internal-and-external)).
* **Direct messages.** Any two members of a tenant can message each other, and the conversation is two-way. The People page's "Send message" opens a direct message.
* **Who gets notified.** Someone who is @mentioned always gets a notification. Otherwise the item's participants are notified: its assignees, owner, the Briefer and anyone who has posted. The author is never notified of their own message.
* **Bell.** It shows unread notifications and links to the item, opened at its message thread in the Communication panel. "Mark all read" marks everything as read but deletes nothing. Notifications are pruned after 90 days.
* **Email.** A user can choose, in their Profile's Preferences, to get an email for direct messages and mentions they haven't read within 15 minutes.
* **Live updates.** Only the bell, the Communication panel and the time-registration prompt update live. All other views are static (see [Static display](#static-display)).
* **Events and channels.** Every notification starts as an application event. Each delivery channel (the bell, email, and later others such as Slack or SMS) is a listener on that event. Adding a channel, or another kind of notification, then doesn't change the code that raises the event. Notifications to tenant members and [platform alerts](#platform-alerts) to Superusers both work this way. More kinds of notification are expected after v1.

### Emails

v1 sends these emails:

* login code
* password reset code
* invitation (new account)
* invitation to another tenant (existing account)
* proof review request
* proof reminder (due soon) and proof overdue
* message digest (unread direct messages and mentions, see above)
* time registration overdue (see [Time registration](#time-registration))
* platform alert, to Superusers (see [Platform alerts](#platform-alerts))

Emails sent within a tenant carry the app name and the tenant logo. The platform alert carries the app name only.

Links in emails must survive email security scanners, which open every link before the person sees the email. A link must not do anything on its own that a scanner could trigger, such as using up a one-time token or confirming an action.

## Teams and user tags

The old app's admin-managed Teams are replaced by **user tags**. Planners and Tenant Admins can tag people freely, and the tags are shared across the tenant, e.g. "Video", "Copenhagen office", "Brand X squad". Tags are used to filter the Calendar and to group the Reports. **(proposed, P-05)**

# **Tenant Management**

A Superuser manages Tenants: adding, deactivating, deleting and so on. They also set each tenant's parameters, including low-level ones like SSO and AI credits.

A Tenant Admin manages one tenant and its users. One person may be Tenant Admin in one tenant and have another role in another tenant.

* **Creating a tenant** runs as a provisioning job. It creates the tenant's database and copies its defaults from the template tenant: task statuses, work types, a skill library, project types, project sizes, regions, a brief template, a Task Card layout, the working day and proofing sequences. From then on the defaults belong to the new tenant. Nobody can enter the tenant until the job has finished. A failed job can be safely run again.
* **Deactivating a tenant** stops its members from entering it. Its data is kept.
* **Deleting a tenant** is a soft delete. Nobody can enter it, but its data and files are kept, and a Superuser can restore it.
* **Purging a deleted tenant** removes its database and files for good. There is no automatic purge: only a Superuser can start one. When a tenant is purged, accounts left with no other membership are closed.
* **The template tenant** is a reserved tenant that holds the defaults for new tenants. A Superuser edits it through the normal Tenant Settings screens. Changes reach tenants created afterwards, not existing ones. Nobody else can enter it, and it never appears in the tenant switcher.
* **Demo tenants.** A tenant can be marked as a demo tenant when it is created. A Superuser can fill a new demo tenant with a known demo data set (brands, people, briefs, projects, tasks, bookings and time registrations), or reset an existing demo tenant to exactly that state, which wipes everything else in it. Only demo tenants can be seeded or reset, so a customer tenant can never be wiped this way. The same seeder is used for development.

## Tenant configuration

Each tenant has settings that only the Tenant Admin can reach:

* Email domains that can sign up themselves (self-invite). A domain can belong to only one tenant.
* AI settings:
  * The model for each AI module, chosen from the Superuser's model catalogue.
  * AI credit balance and usage. The Superuser grants credits.
  * Prompts and settings per module.
* Brands, the brand display term, and each brand's configuration (tone of voice, writing rules, protected words, examples, knowledge, imagery).
* The brief template: which Field Library fields appear on the Brief, in what order, and which are required.
* Field option lists, with display names, colours and other details.
* Task statuses. Each status is open, complete or closed, and can be marked as a *handover* status, which prompts time registration when a person sets it on their own task.
* Project types.
* Project size tags (Small, Medium, Large…).
* Project region options.
* Standard working day: time zone, working days, start time, standard bookable hours, when to prompt for time registration, and how many days before registration counts as overdue.
* Revision-phase defaults: the work split per phase and the wait length.
* Standard proofing sequences for reviewable tasks.
* Date format: EU, ISO or US.
* Work type tags, including whether each one is billable.
* User tags.
* Tenant logo.
* Languages: the list of languages that Briefs and Projects can use, and the tenant's default language. The default is used for AI output when an item has no language of its own.

Task duration presets are a standard list, the same for every tenant: 15 min, 30 min, 1 h, 2 h, 4 h, 1 day, 2 days, 1 week. They are used in estimate pickers.

Some options are system values, because features depend on them. An example is the Task work type, which can't be billable. Every tenant has them. A Tenant Admin can rename or recolour them, but can't delete them or change the property the system relies on. Each task status belongs to a category (open, complete or closed), and a tenant always keeps at least one status in each category.

Default phase durations per project size are dropped. In the old app they were used only to work out initiative phases.

Options in a configuration list are never hard-deleted. An option that's in use can be retired (hidden from pickers) or merged into another option, which updates everything that used it.

There is also the **Field Library**, where typed fields can be defined and attached to Briefs, Projects and Tasks. Field types are text, long text, dropdown, multi-select labels, date, URL, number, email, checkbox and file. A few fields are defined by the system, e.g. Name, Description and Brand. These can't change type or be removed. Briefish has one field system. It replaces the three overlapping systems in InHouse.

The **Task Card designer** controls which fields are shown on the Task Card, in sections and columns. There is one Task Card layout per tenant. The Project page uses a fixed layout that shows its system fields plus any Project fields from the Field Library.

## Onboarding and tenant membership

One user can belong to several tenants. For example, a freelancer might work for more than one client. Users in more than one tenant have a tenant switcher in their user menu (top right). When they log in, they must choose which tenant to enter. The tenant they used last is preselected.

Onboarding can happen in two ways:

* **Self-signup**, if an email domain has been configured. A verification code is sent by email, and entering it lets the person join the tenant as a **Briefer**. (The same domain can't belong to more than one tenant.) **(proposed, P-11)**
* **An admin clicks Add User** (see [User Management](#user-management)).

If an existing account is invited to another tenant, the person accepts or declines the invitation from their user menu.

A Superuser in effect belongs to every tenant, but all tenant-specific screens require them to choose a current tenant first. Without a chosen tenant, only screens outside any tenant are available. There are no screens that show data from several tenants at once. Every time a Superuser enters a tenant, it is logged.

## Login

* The person enters their email first. The app then offers either an emailed 6-digit code or a password.
* To avoid revealing who has access, the response is the same whether or not the address is allowed: "If this address has access, we've sent a code".
* Password reset works by an emailed code, not a link, because email security scanners open links and would use them up. After setting a new password, the person is not logged in automatically: they log in with the new password. Passwords follow Laravel's password rules, minimum 10 characters.
* After logging in, the person returns to the page they asked for.
* Sessions end after 48 hours of inactivity, so that someone who uses the app every other day doesn't have to log in each time. When a session expires, the person sees a "log in again" prompt that keeps their place in the app.
* Once SSO exists, a tenant that uses it can turn off password login for its members.
* Login attempts are rate-limited.

## SSO

Corporate SSO, starting with Microsoft Entra ID, will be needed. SSO login is not in v1, but the app is prepared for it:

* Accounts are keyed by email, with a separate table of identities that can hold several providers per account. An SSO identity is matched on the provider's fixed ids (for Entra, the tenant id and object id), never on email.
* Each tenant can have an SSO configuration, set by the Superuser.
* Entra ID will be integrated with Laravel Socialite (decided 2026-12-18). The technical design and reasoning are in [LARAVEL_PORT_PLAN.md](LARAVEL_PORT_PLAN.md#sso).

## User Management

The People page lets a Tenant Admin search a list of all users in the tenant.

An Add button lets the admin set up a new user (name, email, role, brand access, skills, tags, capacity, start day) and send them an email invitation to sign up. Saving is all-or-nothing.

The user list shows each person's role, skills, freelancer flag, hours-per-day capacity, brand access, tags and time-registration status (days owed). Invited people who haven't signed up yet are shown as "Invited". From their start day they can be assigned and scheduled, so work can be planned for new starters before their first login.

Actions on a user:

* Send a message (internal) or an email.
* Log in as the user. The admin gets a one-time link to open in a private browser window. This starts a session as that user on the server, recorded in the audit log, with a visible banner. Tenant Admins can do this only for non-admins in their own tenant. Superusers can do it for anyone.
* Remove the user, with a confirmation.
  * Removing ends the person's membership of this tenant. Their name stays on history (tasks, messages, time).
  * If the person has no other tenant, their account is closed as well: the email is scrubbed and login is blocked.
  * Erasing personal data fully (GDPR) is a separate Superuser action.

Users also have a "start day", so new users don't have to fill in time records for days before it. The admin can change it, for example to "mark everything before today as done".

# **System Management**

Everything here is Superuser-only and lives in [System Settings](#system-settings), outside any tenant.

* **Tenants.** Create, rename, deactivate, reactivate, delete, restore and purge tenants (see [Tenant Management](#tenant-management)). After creating a tenant, the Superuser enters it and invites its first Tenant Admin.
* **Template tenant.** Edit the defaults that new tenants start with (see [Tenant Management](#tenant-management)).
* **Demo data.** Seed a demo tenant with the demo data set, or reset it to that state (see [Tenant Management](#tenant-management)).
* **Platform settings.** The platform time zone (default Europe/Copenhagen). Platform-level scheduled jobs run on it, such as the 04:00 [cost reconciliation](#cost-reconciliation), and dates in System Settings are shown in it. Work inside a tenant uses the tenant's own time zone.
* **Per-tenant platform settings.** SSO configuration, which catalogue models the tenant may use, and AI credit grants.
* **AI model catalogue.** Providers, models, API keys, each model's prices, and the credit markup (see [AI credits and cost](#ai-credits-and-cost)).
* **AI cost reconciliation.** The daily comparison of computed and provider-reported cost, as a graph of the past N days (see [Cost reconciliation](#cost-reconciliation)).
* **Entering a tenant.** A Superuser chooses a tenant and then has full tenant rights inside it (see [Onboarding and tenant membership](#onboarding-and-tenant-membership)). Every entry is audited.
* **Impersonation** of any user (see [User Management](#user-management)).
* **Accounts.** Look up any account and its memberships, without tenant data. Erase a person's personal data (GDPR). Superusers themselves are created by an artisan command, never in the UI.
* **Storage.** Set the maximum upload size and see storage use per tenant.
* **Platform alerts.** Superusers are told about problems the platform detects (below).
* **Audit log.** Read and filter the audit log (below).
* **After v1:** Outlook calendar connections (see [OUTLOOK_CALENDAR.md](OUTLOOK_CALENDAR.md#calendar-connections)).

## Audit log

The audit log records security-relevant actions. **(proposed, P-58)**

* **Entry.** Who did it (and, while impersonating, the real person behind it), what, in which tenant, on which record, when, from which IP address, and whether it succeeded. Refused attempts are logged too.
* **What is logged:**
  * impersonation: link issued, session started and ended
  * a Superuser entering a tenant
  * tenant created, changed, deactivated, deleted, restored or purged, and demo data seeded or reset
  * changes to SSO configuration, credit grants, the model catalogue, model prices, the credit markup, provider keys, the upload limit and platform settings
  * role changes, brand-access changes, removing a person, closing an account and GDPR erasure
  * files removed by their uploader
* **Storage.** Platform events are kept in the landlord database. Events inside a tenant are kept in that tenant's database and go when the tenant is purged.
* **Append-only.** Nobody can edit or delete entries through the app. Entries are pruned after 2 years.
* **Who sees it.** Superusers see the whole log in System Settings, filtered by tenant, person, action and date. Tenant Admins see their own tenant's entries, including Superuser entries into it, under Tenant Settings.

## Platform alerts

Platform alerts tell Superusers about problems the platform detects. They are separate from the navbar's [Alert icon](#alert-icon), which shows problems inside a tenant to its Planners and admins.

* **An alert is an event.** Code that detects a problem raises a platform alert event. The event has a cause, a severity, a message, a link to where to look and, where relevant, the tenant. Delivery is done by listeners on the event (see [Messaging and notifications](#messaging-and-notifications)), so a new channel is a new listener.
* **v1 channel:** an email to every Superuser.
* **Sent once per occurrence.** If the same cause is detected again for the same subject (for example, the same provider and day), no new alert is sent.
* **Causes in v1:**
  * The AI cost reconciliation deviates beyond its threshold (see [Cost reconciliation](#cost-reconciliation)).
* More causes are expected, e.g. a scheduled job or a tenant provisioning job that failed.

# **Navbar**

The Navbar has a logo at the top left (the tenant logo if one is set), the main navigation, a Refresh button, an alert icon, a notification bell and a User Menu at the top right.

## User menu

Shows the person's name, a link to their Profile, the name of the current Tenant (with a switcher for people in more than one tenant), pending invitations, and a Sign Out option.

The current tenant has a Settings icon next to it if the user is an admin.

A Superuser also has a System Settings icon.

The Profile shows basic information and lets the person edit their name, change their password, and see their skills, role, tags, brand access and key dates (start day, member since, last login). Other members can see a short profile (name, role, skills). Only the person and admins see the full profile.

The Profile also has a **Preferences** section, which only the person themselves can see and change. Preferences belong to the account, so they apply in every tenant the person belongs to.

* Email notifications: whether to get an email for direct messages and mentions not read within 15 minutes (see [Messaging and notifications](#messaging-and-notifications)). On by default.

While impersonating someone, a banner shows whose account is in use, with an "end" button.

## Alert icon

Shows that a misconfiguration or scheduling problem has been found (see [Task scheduling](#task-scheduling-aka-booking)). Each problem links to where it can be fixed. Only Planners and admins see this icon.

## Notification bell

Shows things like incoming messages, with a link that opens the Communication panel.

# **Projects, Tasks and Milestones**

These are the main data objects in the app.

```
Brief 1 ── 0..1 Project
Project 1 ── 1..N Milestone
Project 1 ── 0..N Task
Milestone 1 ── 0..N Task   (a Task has at most one Milestone)
Task 1 ── 0..N Proof ── 1..N Version
Task N ── N Task           (dependencies)
Task N ── N Person         (assignees, each with a % share)
```

A Project has 0..N Tasks, and every Task belongs to exactly one Project. A Project has 1..N Milestones, and every Milestone belongs to one Project. Each Project must have at least one Milestone. A Project created by hand starts with one milestone, "Delivery", set to its deadline.

A Task can optionally belong to one Milestone. A Milestone can have many Tasks.

The old app had a task/subtask hierarchy. The top-level task held the campaign and the brief, and the subtasks were the work. Briefish replaces this with Project and Task.

## Project

Fields: name, brand, project type, size, region, languages (one or more, from the Brief), status (active / on hold / completed, plus the archived flag), owner (a Planner), requester (the Briefer), description (from the Brief), start date and deadline, plus any Project fields from the Field Library. A Project also has documents (including the Brief's attachments) and a message thread.

## Milestone

A milestone is a named, dated checkpoint, e.g. "First concept", "Final delivery" or "Go-live". Tasks are attached to the milestone they must be finished by. Maistro proposes milestones from the dates in the Brief, and Planners can add, edit and move them.

Each milestone has a priority that is unique in the tenant. When a milestone is created, it gets a default slot based on its date compared with all the tenant's other open milestones: earlier dates get higher priority. A new project whose first milestone falls before existing projects' milestones therefore gets higher priorities for all of its milestones. Planners can reorder priorities on a priority list, which shows which project and brand each milestone belongs to. Completed or archived milestones leave the list.

If a milestone's date can't be met with the current schedule, it shows up on the alert icon.

## Task

Fields: name, description, project, milestone, status, assignees (each with a % share and a "start together" flag), owner, estimate, time remaining, deadline (optional; usually taken from the milestone), fixed start, dependencies, daily effort limit, revision rounds and proofing sequence, work type, attachments and assets, links, and any Task fields from the Field Library.

The task priority list from the old app (urgent/high/normal/low) is dropped. A task's priority comes from its milestone.

Links are a list of labelled URLs. The old link presets are dropped.

**Deliverables.** A Task's deliverables are its approved final proof versions. The Project page lists the deliverables from all its Tasks. This replaces InHouse's "final files" field.

If a Planner edits a Brief after it has been accepted, a system message saying what changed is posted in the Project's thread.

# **UI Pages**

## Tenant Settings

A menu on the left lists every per-tenant setting: People, Brands, Domain access, Configuration (statuses, types, sizes, regions, languages, work types, working day, date format, user tags), Field Library, Brief template, Task Card, Proofing sequences, AI (modules, models, prompts, credits and usage), Logo and Audit log.

## System Settings

Superuser only. A menu on the left lists the areas of [System Management](#system-management): Tenants, Platform settings, AI models, AI cost, Accounts, Storage and Audit log.

## Home Page

Each user has a Home page. It is kept deliberately sparse and offers only the shortcuts relevant to the user's role: for example New Brief and My briefs for Briefers; My calendar and Log time for Creators; Briefs waiting, Unassigned tasks and Alerts for Planners. Home pages are fixed per role in code, not configurable per tenant.

## Briefs

A list of Briefs filtered by status and brand, the Brief editor, and the Brief page. The Brief page has the De-Briefer report, the questions, the message thread and the Accept action.

## Calendar (aka Planner or Creator home)

The Calendar shows where Tasks have been scheduled. It also gives access to related functions such as Time Registration.

Calendars use a "box per day" view: N days run across the page, with the hours of the day running down, just like Outlook.

Navigating in time:

* A dropdown of preset views ("this week", "last week", "next two weeks", etc.).
* The resulting From and To dates, each of which can be clicked and edited, and an indicator of how many days are shown.
* Back or forward by one frame or one day.
* An option to show or hide weekends.

If more than 10 tasks would be shown across the screen width, the view scrolls sideways. The limit of 10 is a starting value and can be tuned.

A Creator sees only their own calendar.

A Planner sees everyone's calendars, stacked one above another. They can filter by:

* Brand
* Project
* Tag (Planners can tag users freely to make subsets to check)

Other things the Calendar does:

* Clicking empty time opens the booking dialog.
* Clicking a task opens its Task Card, at `/calendar/tasks/<uuid>`.
* A Planner can drag a task to pin it, or drop it on another person to hand it over.
* Problem markers appear on the affected tasks and rows.
* An "Unassigned tasks" panel lets a Planner assign open tasks that have no assignee.
* A quick "New task" action creates a Task in a chosen Project.
* "Hide empty rows" hides people with nothing scheduled in the window.

## Projects

A list of Projects that can be filtered by Brand, type, status, owner and tag.

Any Project can be shown as a Gantt chart, with Milestones marked along the X axis.

The Gantt's time span is controlled the same way as the Calendar's, plus a "Zoom to fit" option for a project.

Several projects can be shown one above another, chosen with a multi-select or by tagging and filtering by tag.

Tasks can be shown:

* Expanded: all tasks, one user per row.
* Collapsed: only the project's top bar and its Milestone markers.

The Project page shows the project's fields, milestones, tasks, documents, message thread, the Brief it came from, and its Gantt.

## Task List

The Task List is a list of Tasks that can be filtered and sorted. It covers all tasks, not just top-level ones, and has Project and Milestone columns. Filters: brand, project, milestone, status, assignee ("my tasks"), tag, free text and "include archived". Filtering, sorting and paging all happen on the server. Users can choose which columns to show, and the choice is remembered per user.

## Task Edit / View

Clicking a Task in the list opens the Task Card. The Card shows all the Task's fields and gives access to many task-related operations: scheduling fields, assets and proofing, the message thread, time registered against the task, and the AI tools (GhostwrAIter, and Maistro's estimate).

## Reports

Planners and Tenant Admins see:

* **Time report.** Hours by person, project, brand, task, work type or tag, over a chosen date range, split into billable and non-billable, with CSV export. Hours registered against a billable work type with no task appear under "No brand"; InHouse split them evenly across brands. The task view compares estimated with actual hours.
* **Metrics.**
  * Tasks created and completed per period, per brand and per status.
  * Utilisation: registered hours against capacity, looking back.
  * Scheduled load: planned hours against capacity, looking ahead from the schedule.
  * Late milestones.
  * AI credit and token usage per module.

Everything in Reports is calculated from real data. Creators can see their own hours.

# **List or other View display UI principles**

## Static display

Views don't update themselves unless the user navigates to them again or refreshes. Switching browser tabs doesn't count as navigating. Every view has a Refresh button at the top right. The button can optionally light up when an update is waiting.

## No caching in front-end

Lists always fetch all their content from the backend when they update. If this is too slow, the fix is to make the backend faster, not to show stale data. This app will never have very many users.

## Update list when a dialog has changed something

If a Task is opened from the Task list and updated, the list updates when the Task is saved, so that it shows the updated Task.

## Paging

Paging, sorting, search all take place on the server side. Any change results in a fetch from backend (with spinner+dimmer).

## Spinners and dimmers

While something is loading, always show a spinner with a dimmer that blocks clicks in the UI. A double-click must never cause a second action. The dimmer should not darken the screen, only the spinner should be the visible effect. Dimmers used with modal dialogs should darken the app behind the modal.

## Archived option

Projects, Tasks and other items can't be deleted. Instead they can be marked "archived". This removes them from all views and takes any unfinished work they carry (such as remaining estimates and task assignments) out of calculations. Work already done, like registered time, still counts. So a half-finished Task can be archived to take it off the screen.

* Archiving a Project archives its Tasks.
* Archived items can be found with "include archived" and restored.
* This is an `archived_at` column, not Laravel's soft delete. Archived items stay visible to Policies and reports, and the default query scopes hide them.
* Things that are actually removed: message attachments and wrongly uploaded files, which the uploader can remove (soft-deleted, and kept in the audit log).

# **Other frontend design principles**

## URLs

The URL bar always shows where the user is in the app, including when an item's editor is open in a modal. For example, the path `/tasks` is shown for the task list, and `/tasks/<uuid>` when the Task edit modal is open. A direct link to `/tasks/<uuid>` opens the Task edit modal.

The same applies to settings pages and the rest of the app. Query strings are not used to say which page the user is on.

## Navigation

Navigation and menu buttons are rendered as `<a>` elements, so that right-click "open in new tab" works. List rows are links too.

## Query strings

Query strings are used only for:

* temporary state, e.g. opening a page and immediately taking an action (if that happens at all), or
* filter settings on a filtered list view, including the sort column and order, so that the user can bookmark that view.

Standard choices from a set, like the date range "this week", are stored as the choice itself, not as the dates it produces.

## Filter setting storage

If a user filters a list by a project or another setting, navigates away and comes back, the filter is remembered so they don't have to set it again. The last filters for each list are saved per user on the server.

# **AI platform**

* **One gateway service** handles every LLM call. It records who called and for which tenant, checks and deducts credits, applies rate limits, logs token usage and handles errors. There is no general-purpose "run any prompt" endpoint.
* **Models.** The Superuser maintains a catalogue of providers and models, and the API keys stay at platform level. Each tenant chooses, per module, from the models the Superuser has enabled for it. Providers are reached through Prism (or Laravel's own AI package). The first provider is Gemini, as today. There is no EU data-residency requirement, and tenants don't bring their own API keys.
* **Credits.** Every LLM call is charged to the tenant in credits, priced from what the call really costs. See [AI credits and cost](#ai-credits-and-cost).
* **Rate limits** apply per user and per tenant on AI routes.
* **Streaming.** The app is hosted on Laravel Cloud, which supports streamed responses. De-Briefer, Maistro and GhostwrAIter therefore stream their output straight to the browser. AI work that nobody needs to watch runs as queued jobs, which report back over websockets (Reverb).
* **Brand context.** Prompts get the brand's configuration and knowledge through a loader that applies the caller's brand access.
* **Language.** AI output uses the languages of the Brief or Project it works from, or the tenant's default language when there is none. Where an item has several languages, GhostwrAIter lets the person choose which to write in.
* **Maistro staffing.** A work item that needs several people becomes one Task. Each assignee's % share comes from the hours Maistro planned for them. While reviewing the plan, a Planner can split the item into separate Tasks. People without access to the brand are not considered at all, so Maistro never sees or names them. Among those with access, suggested assignees must have the skill, and the least-loaded person on the forward schedule is preferred.
* **Tests.** LLM fixtures are recorded and replayed in acceptance tests, so CI never calls a real provider.
* **Outbound fetches** (e.g. the Brand knowledge builder's website crawl) go through one guarded fetcher. It refuses private addresses and has size limits.

## AI credits and cost

Tenants pay for AI in **credits**, an abstract unit. What a call costs in credits is worked out from what it really costs the platform, so a credit means the same whichever model a tenant uses. Tenants never see costs or the markup.

* **Price catalogue.** For each model in the catalogue, the Superuser keeps the provider's published prices in USD:
  * input, cached-input and cache-write rates per million tokens
  * the output rate per million tokens (thinking tokens are billed as output)
  * long-context rates, where a provider charges more above a certain prompt size
  * separate rates for image, audio or video input, where a model has them
  * fees per request, e.g. for search grounding

  Each price has an effective date. A price change is a new row, so past calls keep the price they were charged at.
* **Cost of a call.** When a call ends, the gateway prices the token usage the provider reported with the response, using the rates in effect. It records the tenant, user, module, model, usage, price row, cost in USD and credits charged. If the provider bills a call, it is recorded and charged even when it failed or the user closed the page during a stream.
* **Credits charged** = cost in USD × markup × credits per USD, rounded up. The markup applies platform-wide, and each model can override it. Only the Superuser sets the markup and the credits-per-USD rate. Changes apply only to later calls.
* **Balance and overdraft.** A call is allowed while the tenant's balance is above zero. The charge is made when the call ends, so the balance can go slightly below zero. Once it is at or below zero, new calls are refused with a clear message. The next grant pays off the overdraft first. Nothing is reserved or estimated in advance.
* **Ledger.** Every grant and every charge is a ledger entry. Tenant Admins see the balance and usage per module, in credits. Reports show credit and token usage per module.

### Cost reconciliation

Every day, the computed costs are checked against what the providers report, so the Superuser can see whether the two agree or are drifting apart.

* **Daily job.** At 04:00 in the platform time zone (see [System Management](#system-management)), a scheduled job fetches each provider's reported cost per day (for Gemini, from the Google Cloud billing export) and compares it with the total computed cost for the same provider and day. Provider figures arrive late and can still change, so the job also refreshes the previous few days. A day is shown as provisional until its figures settle.
* **Stored per provider and day:** computed cost, reported cost, the difference in USD and as a percentage, and the USD value of the credits charged, which shows the margin.
* **Graph.** In System Settings, the Superuser sees a graph per provider of the past N days (30 by default): computed cost against reported cost, and the deviation. Days where the deviation exceeds a threshold the Superuser sets (5% by default) are highlighted. A table under the graph lists the figures for each day.
* **Alert.** When a day's figures have settled and its deviation exceeds the threshold, a [platform alert](#platform-alerts) is raised. Provisional days don't raise alerts, because provider figures that are late but correct would look like a deviation.
* **Dedicated provider accounts.** The provider accounts and keys are used only by production Briefish. Development, testing and anything else need their own keys and billing. Otherwise the reported cost includes calls that Briefish never saw.
* Reconciliation is per provider, not per tenant, because providers report cost per account. A provider with no cost source shows computed figures only.

# **Security baseline**

These rules come from InHouse's security work and the port plan:

* The tenant is always resolved on the server: it is read from the URL and checked against the user's memberships, never trusted from request data. Each tenant's data lives in its own database (see [Tenancy](LARAVEL_PORT_PLAN.md#tenancy)), so tenant-owned models need no `tenant_id`. Brand-owned models have a brand scope.
* A record owned by a tenant can never point at another tenant's record.
* There is no "service role" equivalent. Background jobs run with an explicit tenant and actor.
* Files live in private S3 storage and are downloaded through short-lived signed URLs, issued only after a Policy check.
* Markdown is sanitised when rendered, and only safe link schemes are allowed.
* Scheduled jobs run in Laravel's scheduler. Nothing can trigger them over HTTP.
* Auth, AI, email and public-link routes (proof review) are rate-limited.

# **Deployment context**

This section matters where it affects design decisions. It covers the near future, which is what the app's architecture is aimed at. We don't want to add complexity now for situations two years away, which can be dealt with later.

The number of tenants is expected to be in the tens, not the hundreds.

The number of users actively using the app at the same time is expected to be under 100, and probably under 20.

Customers will be in Europe, mainly Denmark.

There will be no self-signup for the general public. People can be invited, or join from a particular email domain, only after their customer's tenant has been created.

The app doesn't need to work on mobile screen sizes. Most features should work well on a professional laptop, and users with large desktop screens should be able to make use of the extra space.

# **Significant differences from previous InHouse app**

Briefish is a 100% rewrite of an earlier app called InHouse. The feature-by-feature comparison is in [FEATURE_INVENTORY.md](FEATURE_INVENTORY.md).

These InHouse features are not included:

* Initiatives, phases, phase documents, action points and gates, and the public planning embed.
* The task/subtask hierarchy, which is replaced by Project and Task.
* The task priority list. Priority now comes from milestones.
* The Kanban view of the task list.
* Maistro's plan "tracks", and the default phase durations per project size.
* In the Field Library: per-field role permissions, field categories, and JSON import and export.
* Finance:
  * title and person rates, margins and budgets
  * job titles
  * the Finance pages and the Finance Manager role
* The Viewer and User Manager roles, and the per-tenant permission matrix editor.
* AI tools:
  * Image and video generation, and the OpenArt connection
  * AssetBuild'r
  * DAM
  * RESEARCH'r
  * PredictAI
  * SearchDog
  * "Prepare for end-point"
  * the LaunchPad hub
  * external tool tiles
  * the standalone De-Briefer wizard
  * meeting transcription **(proposed, P-28)**
  * per-field AI help on the brief **(proposed, P-28)**
  * GhostwrAIter's repurpose step and banner preview **(proposed, P-51)**
* Surveys.
* The metrics dashboard and its configurable metric cards. The Reports area replaces them.
* Per-tenant colour, font and token theming. Only the tenant logo stays.
* The login-page contact form, the `/features` marketing page, and the editable in-app user guide.
* The beta feature-flag framework, the system health and user activity monitors (hosting monitoring replaces them), the new-version prompt, the tenant scope diagnostics, and the onboarding tours. Demo data stays, as a Superuser action on demo tenants.
* The time-tracking stopwatch widget, and the manual "send workload alert" email.
* Teams, which are replaced by user tags.
* Named Task Card layout templates and the separate Subtask Card.

# **Open decisions**

These still need deciding. Each one has a proposed default in the [decision register](FEATURE_INVENTORY.md#still-to-confirm), and is marked **(proposed, P-nn)** where it appears above:

* **P-04** Internal and external audiences.
* **P-05** User tags replacing Teams.
* **P-11** Self-signup joins as an active Briefer.
* **P-28** Which AI helpers stay on the Brief.
* **P-51** GhostwrAIter's scope and languages.
* **P-58** The audit log.

To be designed:

* How the revision-phase split is shown and entered as round durations (see [Task scheduling](#task-scheduling-aka-booking)).

Open technical decisions are in [LARAVEL_PORT_PLAN.md](LARAVEL_PORT_PLAN.md#open-decisions).

Deferred:

* **Outlook calendar sync** is planned for after v1. The spec and build plan are in [OUTLOOK_CALENDAR.md](OUTLOOK_CALENDAR.md). Building it starts with a short spike on a Microsoft 365 developer tenant.
