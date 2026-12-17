# **Briefish design**

Briefish is a management tool designed specifically for managing creative teams in the advertising industry.

It’s a multi-tenant SaaS product, where a tenant represents a customer of an advertising agency, where the agency has placed some employees with the customer to help their in-house team.

NOTE: "Briefish" is the development name, not the final marketing name. A configuration variable will specify the deployed app name.

# **Unique aspects**

There are some aspects of the usage context that are specific to this tool.

## Customer and agency roles

Users of the tool are both agency staff and customer staff. Main roles are:

* Briefer \- customer role that submits a “brief” i.e. a project description  
* Creator \- customer role that executes actual creative work. These can also be tagged as “freelancer” (i.e. not customer direct employee).  
* Planner \- agency staff that manage Creators work and communicate with Briefers regarding status etc.

On top of these are Tenant Admin (agency), Superuser (agency).

## AI modules

The following AI tools are included:

De-Briefer \- analyzes a Brief and ensures that it is complete. This saves time in ping-pong.

Maistro \- takes a Brief and generates a Project with Tasks.

GhostWrAIter \- creates textual content using Brief and configured Brand awareness (tone of voice, etc)

## Skills

Each Creator user is tagged with a set of skills, which indicate to the system what kind of work they can be allocated to. E.g. “Video editing”.

## Brands

The same customer can have different “Brands” or other business areas that have to be 100% isolated from each other. Each Creator or Briefer are tagged with the brands they are permitted to see. Each project, task and other data items are associated with exactly one Brand.

Brands can be configured with relevant input to the creative process, for example imagery and tone of voice, etc. The display term for “Brand” is configurable.

## Brief \- how to create a project

A Brief is the input to a project (a project would typically be an advertising campaign) creation flow. It is written in using a free-text and a series of fields that specify the Brand, which channels the campaign addresses, what the goal is, etc. 

The tool ensures that the brief is complete and consistent, via an AI tool “De-Briefer” which checks that all the required information is included.

Submitting a Brief to the AI tool “Maistro” results in the generation of a Project, and a set of Tasks belonging to that Project, which are AI generated based on the (detailed) brief. They include work estimates and task assignments to Creators based on Skills.

## Task scheduling aka booking

Task scheduling is designed to be applicable to a fluid environment where short tasks (often sub-day) are managed on a daily or sub-daily basis and Creators work across multiple projects.

Features:

* Tasks are scheduled fluidly \- only one task is scheduled at any one point in time. Scheduling conflict is not possible.   
* Dynamic. Each change immediately updates the task scheduling. So changing the estimate for an early task will immediately show the consequences further down the road.  
* Tasks with Revision phases. Often task work is broken into a “first draft” revision phase, followed by a wait for feedback or approval, and then a final revision phase. If this option is chosen, the scheduler schedules the task with “holes” where other work can be scheduled. This also makes it clear that there is a dependency on an outside agent that will also need to be followed up.  
* Milestone-based priority. Projects run in parallel, so the single priority given to a task is that of the milestone it is associated with. Priorities are all unique within a tenant. It becomes immediately apparent why a task is delayed by another, and who needs to take any priority decisions.  
* Dependency optional, but a Task can be marked as dependent on another and will then be scheduled afterwards.  
* Vacation, meetings and other “unassignable” time can be added to the schedule, so the scheduler places work around these. A manager can quickly update the fixed items for the week into a Creator’s schedule.  
* Task estimation correction is always based on “how much time remaining” rather than “percent complete”.  
* Close linkage to Time Registration, enabling a time registration UI that actually gets used \- it suggests as a first option the tasks that were scheduled for the day just done. A one-click operation if the person actually worked on the task or tasks they should have during the day. Easy flagging of “estimate exceeded” or “unscheduled work appeared” situations for the Planner.  
* Limit daily efforts. For background tasks, e.g. 1 hour per day can be set.  
* Percentage allocation. For tasks with multiple assignees, their division of labor can be set as a percentage. A “start together” flag states that they MUST start together, at the earliest point in time this is possible.

Detection of impossible configuration (e.g. dependency loops) is done both at the point of configuration and as an app-wide alert for Planner and Admin roles.

## Proofing

A Task can have assets attached to it, which would typically be drafts of content, for example text, images, PDF, audio or video. An asset can be submitted for review, and the reviewer can then view it in a Proofing window. The Proofing window can display the content, and receive annotations (for example rectangles drawn on a JPG image) and associated text which appears in a review dialog pane. New versions can be created and uploaded, until one becomes approved.

## Messaging and notifications

The app contains its own communications module, supporting Slack-style messaging associated with items like Tasks. A notification “bell” with a websocket push notification system alerts users to new messages.

Internal / external messaging \- TBD. Who is internal and external?

## Teams

TBD

# **Tenant Management**

A user with Superuser role can manage Tenants \- Add, Delete, etc and configure parameters for each tenant, including low-level ones like the SSO setup.

A Tenant Admin is associated with a single Tenant, and can manage that tenant and its users.

## Tenant configuration

For each tenant there are some configurations, only reachable from Tenant Admin. These include:

* Email domains that can sign up with a self-invite  
* LLM management, model selection  
* LLM tool token credits  
* AI module configuration, including content assets like branding, tone of voice, and LLM selection.  
* Field option lists, with display names, colors and other detail.  
* Brands  
* Task Statuses  
* Task duration presets (TBD, make these standard)  
* Project types  
* Standard working day including time zone, std start time, std bookable working hours, when to prompt for time registration.  
* Reviewable task standard proofing sequences  
* Date format  
* Work type tags, including whether they are billable  
* Project size tags (Small, Medium, Large..)  
* Default phase durations per project size. (TBD are these used now?)  
* Project region options

There is also the Field Library, where typed fields can be defined for association with Tasks and Projects. A few fields are system-defined e.g. Name, Description.

The Task Card designer allows you to choose what fields are displayed on the Task Card.

## Onboarding and tenant membership

A given user can be a member of multiple tenants. For example, a freelancer might be working for more than one client. Such multi-tenant users have a tenant-switcher in their User menu (top right). When they log in, they must choose the tenant they are logging in to.

Onboarding can take place by self-signup, if an email domain has been configured. A verification code is sent by email, and allows them to join the tenant. (The same domain cannot belong to multiple tenants).

Or an admin can click Add User (see elsewhere).

A Superuser has effectively membership of all tenants, but all tenant-specific UI requires that they have chosen their current tenant. Only the UI that is beyond tenant scope is available without selecting a tenant.

## SSO

It is likely that some form of corporate SSO, for example Entra ID, will need to be supported. The app should be prepared for this.

## User Management

The People menu item allows an admin to view a searchable list of all the users in the tenant.

There is an Add button, allowing the admin to configure a user (role, Brand visibility, etc) and send an email invitation to them, allowing them to sign up.

The User list shows each user with Role, Skills, Freelancer flag, hours per day capacity, brand access.

There are actions: Send a message (internal) or email, log in as user (admin can log into private browser using link), delete (with confirm).

Users also have a “start day” set, so new users are not required to fill time records for earlier than that.

# **Navbar**

The Navbar has a User Menu at the top right, an alert icon, a notification bell, and a top-left logo.

## User menu

Shows persons name, link to Profile, and name of current Tenant, plus a Sign Out option.

Current Tenant indicator has a Settings icon if user is admin.

Superuser has a System Settings icon.

Profile shows basic information, allows editing Name, change password, list of Skills, Role, key dates etc.

## Alert icon

Can show a misconfiguration has been detected. Only shown to admins, planners.

## Notification bell

Shows e.g. incoming messages, with a link to open the Communication panel.

# **Projects, Tasks and Milestones**

These are the key data objects in the app.

Projects have 0..N Tasks. A Task belongs to one Project.

Projects have 1..N Milestones. A Milestone belongs to one Project. Each Project must have at least one milestone.

A Task can optionally be associated with one Milestone. A Milestone can have many Tasks associated with it.

(NOTE: in earlier code base, there was a Task/subtask hierarchy. This could approximate to the toplevel task being the equivalent of a Project, but not very closely).

Each milestone has a tenant-unique priority level, which defaults on creation to being the priority slot given by the date order of the milestones within the Project. So a new project, which has its first milestone set to a higher priority than pre-existing projects, will give all its milestones higher priorities.

# **UI Pages**

## Tenant Settings

A left-hand menu shows a list of all the per-tenant settings.

## System Settings

Superuser only. Settings (like Tenants list, add, delete etc) that are not per-tenant.

## Home Page

Each user has a Home page. This is deliberately sparse, offering only the relevant shortcuts for that role.

## Calendar (aka Planner or Creator home)

The Calendar view shows where Tasks have been scheduled, and allows related functions like Time Registration.

Calendars have a “box per day” view, so N days are displayed horizontally, with hours of the day vertically, just like Outlook.

Navigation in time is:

* Dropdown of preset views (“this week”, “last week”, etc).  
* Resulting To and From dates that can be clicked to edit each. Indicator of how many days are shown in the frame.  
* Back one frame or one day / Forward one frame or one day  
* Option to show weekends or not

If more than N (TBD) tasks are shown per given screen width, the view can be scrolled horizontally.

A Creator will just have their own calendar shown.

A Planner will see everyone’s calendars, vertically stacked. Filterable by:

* Brand  
* Project  
* Tag (they can freely tag users, to create subsets for checking)

## Projects

There is a list view for Projects, filterable by Brand.

Individual projects can be displayed as Gantt charts, with Milestones on the X axis.

In the Gantt, the time span is controllable in the same way as Calendar, with the addition of a “Zoom to fit” a project option.

Multiple projects can be displayed in a vertical array, using a Multi-Select or by tagging and filtering by Tag.

Tasks can be shown:

* Expanded (all tasks, one user per row)  
* Collapsed (only project top bar and Milestone markers)

## Task List

The Task List is a filterable, sortable list of Tasks. 

## Task Edit / View

Clicking on a Task in the list opens the Task Card, which displays all the Task fields and UI for many task-related operations, including communication, proofing.

# **List or other View display UI principles**

## Static display

Views do not update themselves unless they are re-navigated to or refreshed. Navigation does not include tab switching in the browser. All views should have a Refresh button at the top right. (Optional \- this button can highlight if there is an update waiting)

## No caching in front-end

Lists should always fetch all their content from the backend when updating. If this is too slow, the backend performance should be improved rather than showing stale data. User numbers will never be excessive in this app.

## Update list when a dialog has changed something

If a Task has been updated when opened from the Task list, then the list should update when the Task is saved, so the list reflects the updated Task. 

## Spinner and dimmer

Always show a spinner with a dimmer that prevents UI clicks while loading. Doubleclicks should have no second-click effect as a result.

## Archived option

Items (Projects, Tasks, etc) cannot be deleted. They can have an “archived” flag set, which removes them from any views and removes any non-completed action (like budget, task assignment) from calculations. Already-completed state like booked time is kept in consideration. So a semi-completed Task can be archived to take it out of the view.

Whether archiving is effectively soft-deletion and should be supported by a framework’s soft-delete concept is TBD.

# **Other frontend design principles**

## URLs

The URL bar should reflect where the user is in the app, including if they have opened an editor modal for an item. So for example the URL path ‘tasks’ is shown when looking at the task list, while ‘tasks/\<uuid\>’ is shown with the Task edit modal open. It should also be possible to open a Task edit modal using the direct link.

The same goes for navigation through settings pages, etc. Query strings should not be used for page location.

## Navigation

Navigation/menu buttons should be rendered as \<a\> elements, so that right-click “open in new tab” works.

## Query strings

Query strings should be used only for a) ephemeral state e.g. opening a page and taking an action (if that even happens) or b) recording filter settings when looking at a filtered list view. This allows the user to bookmark a given list view. This includes sort column and ordering.

This means that standard one-of-a-set options like the date range “this week” should be stored as the option, rather than the resulting range.

## Filter setting storage

If a user filters a list by a given project or other parameter then navigates away and back, the filter setting should be remembered so they don’t have to re-filter.

# **Deployment context**

For where it affects design decisions. This covers the immediate future, which is what the app architecture targets. We don’t want to add complexity for situations that are 2 years out, that can be addressed later.

The number of tenants is expected to be in the tens, rather than hundreds.

The number of simultaneously active (actively using) users is expected to be under 100 and likely under 20\.

Customers will be geographically located in Europe, and principally Denmark.

There will be no “self-signup” for the general public \- only once a customer/tenant has been created can specific people or those in a particular email domain be invited. 

It does not need to support mobile screen sizes. A professional laptop should be usable for most features, users with large desktop screens should be able to take advantage of the area they have.

# **Significant differences from previous InHouse app**

This app, Briefish, is a 100% rewrite of an earlier app, called InHouse.

The following feature areas were in the old app but are not included:

* Initiatives  
* Hierarchy in Tasks (replaced by Project / Task paradigm)  
* anything else TBD \- review pending

