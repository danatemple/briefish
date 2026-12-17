# 00 — Backend completeness index (InHouse)

Everything in the old app that sits below the UI, with each item assigned to a domain so nothing gets dropped without someone deciding to drop it. It's a checklist for the domain inventories (01–07), not a spec.

**Source of truth.** The running local Supabase (`supabase_db_pupuvkhaosgxnzjyusgu`), with all 151 migrations applied up to `20260930110000`, queried read-only through the system catalogs. `src/integrations/supabase/types.ts` matches it exactly: same 112 tables, and the same 80 non-trigger functions. References were found by grepping `~/www/in-house/src` (excluding `src/test/` and `types.ts`) and `supabase/functions`.

**Domains.** AUTH = auth, onboarding, tenancy, shell, platform · PPL = people, roles, permissions, titles, skills, teams, brands · TASK = tasks, fields, config · SCHED = scheduling, time, capacity, finance · BRF = briefs, De-Briefer, mAIstro, initiatives · AI = other AI tools, LLM platform, brand knowledge · PRF = proofing, messaging, notifications, email, surveys, metrics, theming, storage, ops · DEAD = appears unused.

**Counts.** 112 tables · 2 views · 104 functions (102 names; 24 are trigger functions) · 157 triggers on public tables · 266 RLS policies on public tables and 33 on storage · 4 cron jobs, none of them defined in the repo · 57 edge functions plus 1 disabled · 8 buckets · 2 platform flags plus 7 tenant-level toggles · 18 tenant-template files · 3 enums.

---

## 1. Tables

**Column key.** *tenant_id null?* is `YES` (nullable), `NO` (NOT NULL), or `—` when the table has no `tenant_id` column. *Ref?* is `y` plus where the table is referenced: `src` = number of non-test src files, `fn` = edge functions. Row counts are local dev data, and are given only where they matter.

| Table | Domain | Purpose (≤12 words) | tenant_id null? | Ref? |
|---|---|---|---|---|
| ai_assistant_config | BRF | Prompt/model per tenant for Debrief Assistant and mAIstro | YES | y src1; fn balance-workload, debrief-analyse, debrief-assistant, generate-timeline |
| ai_module_settings | AI | Per-tenant AI module enablement, surfaces, models, roles, outputs, config | NO | y src3 |
| api_call_logs | PRF | Outbound third-party call log, for system health/activity | — | y fn only (balance-workload, notify-workload-alert, system-health, user-activity) |
| app_settings | TASK | Tenant key/value settings (module toggles, labels, presets) | YES | y src6; fn predict-analyze, _shared |
| assetbuildr_campaigns | AI | AssetBuild'r creative documents (Konva JSON), translations | NO | y src5 |
| assetbuildr_folders | AI | AssetBuild'r filing folders | NO | y src1 |
| assetbuildr_shares | AI | External approval links with doc snapshot | NO | y src1; fn assetbuildr-share-get/decide |
| assetbuildr_templates | AI | Reusable AssetBuild'r layer templates (system + tenant) | YES | y src4 |
| authorized_emails | AUTH | Login allow-list: domain rules and invitation addresses | YES (1 global row) | y src1; fn create-user |
| booking_duration_presets | SCHED | Global quick-pick durations for bookings | YES (all global, 8) | y src1 |
| brand_change_log | AI | Audit of RecAIll brand knowledge edits | YES | y src3 |
| brand_examples | AI | Brand voice example copy, per brand | YES | y src4; fn ghostwriter-*, tov-* |
| brand_field_categories | TASK | Groups for the field catalog (brand_fields) | YES | y src3 |
| brand_fields | TASK | The tenant field catalog: brief/task/initiative fields and options | YES | y src12; fn task-proxy |
| brand_knowledge_entries | AI | Brand knowledge CMS entries per section/brand | NO | y src5; fn _shared/brand-knowledge |
| brand_knowledge_sections | AI | Brand knowledge section definitions (schema, prompt hint) | NO | y src1; fn _shared |
| brand_protected_words | AI | Brand-protected/forbidden phrases for copy checks | YES | y src4; fn ghostwriter-*, tov-generate |
| brands | PPL | Tenant brands plus voice/system prompt fields | YES | y src29; fn 10 |
| brief_drafts | BRF | Autosaved brief form, one per user | YES | y src1 |
| brief_submissions | BRF | Snapshot of a submitted brief's fields | YES | y src2; fn survey-send-now, survey-tick |
| contact_requests | AUTH | Public login-page contact/demo form submissions | — | y src1 |
| credit_costs | AI | Global credit price per tool/action/model | YES (all global, 14) | y src1 |
| credit_ledger | AI | Credit spend/grant ledger | NO | y src3 |
| credit_wallets | AI | Credit balances/limits per user or tenant scope | NO | y src2 |
| dam_assets | PRF | DAM asset index (tags, source task); fed by triggers | NO | y src7 |
| debrief_analyses | BRF | De-Briefer reports, edits, timeline plan | NO | y src8; fn sync-plan-to-* |
| editor_prompts | AI | GhostwrAIter editor tool prompts (global + brand) | YES (7 global) | y src2; fn ghostwriter-edit |
| format_prompts | AI | GhostwrAIter format/repurpose prompts (global + brand) | YES (15 global) | y src3; fn ghostwriter-generate |
| gate_requirement_templates | BRF | Initiative gate checklist templates | YES | y src1 |
| ghostwriter_drafts | AI | GhostwrAIter copy drafts | YES | y src9; fn ghostwriter-generate/longform |
| imaiger_generations | AI | Imaiger generated images | NO | y src8; fn imaiger-generate, fetch-remote-image |
| imaiger_prompt_presets | AI | Saved Imaiger prompt-wizard presets | NO | y src1 |
| imaiger_style_templates | AI | Imaiger style templates | NO | y src2 |
| impersonation_audit_log | AUTH | Super-admin impersonation/login-link audit | — | y src1; fn impersonate-user, generate-login-link |
| initiative_gates | BRF | Gate checklist state per initiative | YES | y src1 |
| initiative_phase_documents | BRF | Files attached to an initiative phase | YES | y src1 |
| initiative_phase_notes | BRF | Notes/Action Points per initiative phase | YES | y src2 |
| initiative_phase_plans | BRF | Phase date windows (8 per initiative) | YES | y src3 |
| initiative_phase_steps | BRF | Phase brief/de-brief field values | YES | y src1 |
| initiative_statuses | BRF | Tenant initiative status catalog | NO | y src4 |
| initiative_types | BRF | Tenant initiative type (prioritisation) catalog | NO | y src5 |
| initiatives | BRF | Initiatives (campaign projects) | YES | y src38; fn 5 |
| llm_models | AI | Platform LLM model catalog with replacements | — | y src4; fn _shared/llm |
| login_events | AUTH | Sign-in event log | — | y src2; fn user-activity |
| longform_doc_templates | AI | Long-form doc structures (global + brand) | YES (4 global) | y src1 |
| longform_section_templates | AI | Long-form section prompts (global + brand) | YES (13 global) | y src1; fn ghostwriter-longform-generate |
| mcp_connections | AI | OpenArt MCP OAuth tokens per tenant | NO | y src1 (via view); fn imaiger-oauth-*, _shared |
| mcp_oauth_states | AI | OAuth PKCE state for the OpenArt handshake | NO | **fn only** (RLS on with no policies, so service role only) |
| meeting_transcripts | BRF | Recorded meeting transcripts and extraction for briefs | YES | y src2 |
| metric_cards | PRF | Metrics dashboard card definitions | YES | **y src2, both unmounted** (`useMetricCards`, `TimeTrackingOverview`), yet cloned to every tenant |
| notifications | PRF | In-app bell notifications (realtime) | NO | y src4 |
| permission_groups | PPL | Groups for the permission matrix | — | y src1 |
| permissions | PPL | Permission catalog (labels, tenant-configurable) | — | y src2 |
| person_commercials | SCHED | Per-person billable rate/cost override | NO | y src5; fn recommend-team |
| person_skills | PPL | Skills a person holds in a tenant | NO | y src4; fn 4 |
| phase_action_field_config | BRF | Action Points fields per initiative phase | YES | y src1 |
| phase_duration_settings | BRF | Default phase duration per project size | YES | y src2 |
| platform_feature_flags | AUTH | Platform Beta kill-switches | — | y src2 |
| platform_settings | AUTH | Platform scalars (max_upload_bytes) | — | y src3 |
| predict_tests | AI | PredictAI attention-heatmap tests | NO | y src2 |
| profiles | AUTH | Person identity across tenants | — | y src23; fn 13 |
| project_size_options | BRF | Initiative project size catalog | NO | y src5 |
| proof_activity | PRF | Proof event log (append-only) | NO | y src1; fn proof-* |
| proof_assets | PRF | Files per proof version (PDF pages split) | NO | y src3; fn proof-public-access |
| proof_comments | PRF | Pinned/timecoded proof comments, threaded | NO | y src1; fn proof-public-access |
| proof_feedback_requests | PRF | Feedback requests with due dates and reminders | NO | y src1; fn proof-feedback-*, proof-public-access |
| proof_reviewers | PRF | Proof reviewers, share tokens, decisions | NO | y src1; fn proof-feedback-send, proof-public-access |
| proof_versions | PRF | Proof versions | NO | y src4 |
| proofs | PRF | Proof records (task/brand/draft linked) | NO | y src9; fn proof-* |
| realtime_subscription_audit | DEAD | Realtime subscription audit; no writer calls its RPC | YES | **n** |
| region_settings | BRF | Region catalog for initiatives | YES | y src5 |
| registration_prompts | SCHED | Daily time-registration prompt row, delivered over realtime | YES | y src1 (realtime channel) |
| role_permissions | PPL | Global default role → permission grants | YES (all global, 107) | y src4; fn _shared, sync-plan-to-* |
| scheduled_booking_attendees | SCHED | Who a calendar booking is for | YES | y src3; fn reset-demo-data |
| scheduled_booking_exceptions | SCHED | Cancelled occurrences of recurring bookings | YES | y src1 |
| scheduled_bookings | SCHED | Meetings/vacation/illness (non-task calendar items) | YES | y src3; fn reset-demo-data |
| skills | PPL | Tenant skill library | NO | y src4; fn 5 |
| sso_domains | AUTH | SSO domain config; **nothing reads it at login** | — | y src1 (ITAdmin, write-only) |
| staffing_recommendations | AI | Saved Team Advisor output | NO | y src1; fn recommend-team |
| storage_usage_snapshots | PRF | Daily storage totals per tenant/bucket | YES | y src1 |
| super_admin_sessions | AUTH | Super admin's stepped-into tenant | — | y src1; fn set-active-tenant |
| survey_answers | PRF | One answer per question per submission | NO | **fn only** (survey-public-access) |
| survey_campaigns | PRF | Survey automation rules (audience + trigger) | NO | y src1; fn survey-send-now, survey-tick |
| survey_invitations | PRF | Emailed survey links | NO | y src1; fn survey-* |
| survey_questions | PRF | Questions in a survey template | NO | y src1; fn survey-public-access |
| survey_submissions | PRF | Survey response sessions | NO | y src2; fn survey-public-access |
| survey_templates | PRF | Survey forms, landing/email blocks | NO | y src1; fn survey-* |
| task_attachments | TASK | Files attached to tasks/fields | YES | y src13; fn task-proxy, reset-demo-data |
| task_card_layout_templates | TASK | Saved task-card layout templates | NO | y src1 |
| task_card_layouts | TASK | Active task-card layout per card type | NO | y src2 |
| task_comments | TASK | Task comments (@mentions) | YES | y src2; fn task-proxy |
| task_links | TASK | Labelled links on a task | NO | y src1 |
| task_priorities | TASK | Tenant task priority catalog | NO | y src6 |
| task_statuses | TASK | Tenant task workflow states (is_complete/is_closed) | NO | y src6; fn task-proxy, _shared |
| tasks | TASK | Tasks and subtasks (ClickUp-shaped) | NO | y src43; fn 11 |
| team_users | PPL | Team membership (user × team, is_lead) | — | y src11 |
| teams | PPL | Report-grouping teams (grant nothing) | NO | y src10 |
| tenant_memberships | AUTH | Person-in-tenant: role, title, freelancer, capacity, status | YES (1 row) | y src13; fn 8 |
| tenant_permissions | PPL | Per-tenant home-element visibility (`home_visibility` jsonb) | NO | y src1 (0 rows) |
| tenants | AUTH | Tenants, branding tokens, clock/workday settings | — | y src13; fn 3 |
| time_registration_days | SCHED | Days a person has finished registering (auto/manual) | YES | y src3; fn close-account, delete-user |
| time_registrations | SCHED | Actual hours per subject per day | YES | y src9; fn task-proxy, close-account |
| title_rates | SCHED | Fallback billable/cost rate per title | NO | y src5; fn debrief-analyse, generate-timeline |
| titles | PPL | Tenant job-title catalog | NO | y src4; fn 6 |
| user_active_tenant | AUTH | Member's chosen active tenant | NO | y src1; fn _shared |
| user_brand_access | PPL | Per-user brand grants | YES | y src6; fn 4 |
| user_guide_sections | AUTH | In-app user guide content (global, 102 rows) | — | y src4 |
| vidaigen_generations | AI | Vidaigen generated videos | NO | y src7; fn vidaigen-generate, fetch-remote-image |
| vidaigen_motion_templates | AI | Vidaigen motion templates | NO | y src2 |
| work_type_tenant_settings | SCHED | Tenant overrides of work type catalog | NO | y src2 |
| work_types | SCHED | Billable work-type catalog (global + tenant) | YES (8 global) | y src4 |
| workload_alert_notifications | SCHED | Dedupe log for over-capacity alert emails | — | y src1; fn notify-workload-alert |

**Flags.**
- **Unused:** `realtime_subscription_audit`. Nothing calls `log_realtime_subscription`, and the `realtime_active_subscriptions` view built on it is unread too.
- **Write-only:** `sso_domains`. ITAdmin writes it, and nothing reads it at login.
- **UI unmounted:** `metric_cards`. Its editor and reader components aren't imported anywhere, but the tenant template still seeds 10 rows into every tenant.
- **Misnamed column:** `workload_alert_notifications.team_member_id` holds a `profiles.id`. The `team_members` table it was named for was dropped in `20260910150000`.
- **Ghost tables, referenced but never created:** see §10.

---

## 2. RPCs / SQL functions

Callers are listed as: `src:<file>` (non-test), `fn:<edge fn>`, `sql:<function>`, `pol:N` (number of RLS policies), `trg`, `cron`. `T` means a test calls it. All functions are SECURITY DEFINER except those marked *(inv)*, which are SECURITY INVOKER.

### Authorization and tenancy (used by RLS)
| Function | Domain | Purpose | Called from |
|---|---|---|---|
| authorize | PPL | Caller holds permission X in current tenant | pol:22; sql: 14 fns; fn:notify-user-message |
| authorize_as | PPL | Same as authorize, for a named user (service role) | sql:brand_scope_for, can_see_brand; fn:_shared, sync-plan-to-* |
| effective_role_permissions | PPL | Role → permission matrix after tenant overrides | src:useTenantPermissions |
| my_permissions | PPL | Caller's permissions in current tenant | src:useTenantPermissions, lib/mcp; T |
| my_role | PPL | Caller's role in current tenant | src:Home, Profile, useAuth; sql:my_membership |
| my_membership | PPL | Caller's role + freelancer + title in one row | src:useMyMembership |
| has_role | PPL | Caller has role (legacy check) | src:useSuperAdminCheck |
| is_super_admin (×2 overloads) | AUTH | Platform membership check (self, or named user) | pol:36; sql:12; src:TenantContext, UserBadge, TenantScopeDiagnostics |
| is_platform_scope | AUTH | Super admin not stepped into a tenant | pol:213; sql:10 |
| is_tenant_admin | PPL | Caller is tenant_admin of tenant | pol:87; sql:9; fn:imaiger-oauth-start |
| is_tenant_member | AUTH | Caller is active member of tenant | pol:5; sql:4 |
| in_tenant_scope | AUTH | Tenant id is caller's current working tenant | sql:seed_*, task_owners, tenant_team_members |
| current_tenant_id (×2 overloads) | AUTH | Resolve acting tenant (self, or named user) | pol:183; sql:33; src:useImpersonation, TenantsAdmin, ToolsRecaillImport; fn:generate-timeline, imaiger-* |
| caller_standing | AUTH | One-shot caller resolution for edge functions | fn:_shared/membership |
| brand_scope_for | PPL | User's brand visibility (all, or list) | sql:caller_standing (task-proxy) |
| can_see_brand | PPL | Brand visibility rule for a row | pol:2; sql:can_see_task_brand |
| can_see_task_brand | PPL | Brand visibility via parent task | pol:4 (task_comments, task_attachments) |
| can_read_tenant_people | PPL | May read tenant people directory | pol:3; sql:tenant_members; src:commentNotifications |
| can_see_rates | SCHED | Holds see_rates | src:useFinanceData |
| may_read_tenant_schedule *(inv)* | SCHED | May read others' calendars | pol:5 |
| may_write_tenant_schedule *(inv)* | SCHED | May write others' calendars | pol:4 |
| policy_audit | AUTH | Lists all RLS policies, for the test guard | T only |
| security_definer_audit | AUTH | Lists SECURITY DEFINER bodies, for the test guard | T only |

### Membership, onboarding, people
| Function | Domain | Purpose | Called from |
|---|---|---|---|
| accept_tenant_invitation | AUTH | Accept pending membership | src:PendingInvitationsDialog |
| decline_tenant_invitation | AUTH | Decline (delete) pending membership | src:PendingInvitationsDialog |
| claim_domain_access | AUTH | First sign-in via domain rule creates viewer membership | src:Auth.tsx |
| login_gate_for | AUTH | Why an address may log in (invited/domain) | src:Auth.tsx |
| is_email_authorized | AUTH | Address is on allow-list | sql:seed_dummy_users; T |
| set_active_tenant | AUTH | Switch caller's active tenant | src:TenantContext |
| my_memberships | AUTH | Caller's tenants with roles/status | src:TenantContext |
| revoke_tenant_membership | AUTH | End membership, drop grants and allow-list | fn:delete-user, _shared |
| close_user_account | AUTH | Close account: revoke all, pseudonymise email | fn:close-account |
| set_user_role | PPL | Change a member's role (escalation-guarded) | src:UserManager, ManageUserDialog |
| set_membership_title | PPL | Set a member's title | src:useTitles, ManageUserDialog |
| set_membership_freelancer | PPL | Set freelancer flag | src:PeopleHub |
| set_membership_capacity | SCHED | Set hours/day and avatar colour | src:ManageUserDialog |
| set_registrations_start_on | SCHED | First day time registration is required | src:useRegistrationStatus |
| tenant_members | PPL | Administrable people list | src:PeopleHub, PersonRatesPanel, StaffingAdvisorPanel; fn:recommend-team |
| tenant_people | PPL | Active members for pickers | src:useTenantPeople, useTeamWorkloadMetrics |
| tenant_people_titles | PPL | Title per member | src:useTitles, useFinanceData |
| tenant_people_for_rates | SCHED | People incl. revoked, for finance | src:useFinanceData, PersonRatesPanel |
| tenant_schedule_contacts | SCHED | Planners/admins to contact about schedule | src:TimeRegistrationModal |
| tenant_team_members | PPL | (team,user) pairs | src:useTeams |
| task_owners | TASK | Task creator name/email | src:useTaskOwners |
| person_color *(inv)* | PPL | Stable avatar colour from id | sql:tenant_people |
| person_initials *(inv)* | PPL | Avatar initials | sql:tenant_people |

### Tasks, config, briefs
| Function | Domain | Purpose | Called from |
|---|---|---|---|
| submit_brief *(inv)* | BRF | Atomic brief submit (task + snapshot + attachments) | src:SubmitBriefDialog |
| option_usage | TASK | Count rows using a config option | src:useOptionDeletion; sql |
| delete_option_with_reassign | TASK | Delete option, reassign holders atomically | src:useOptionDeletion |
| template_card_layout | TASK | Default task-card layout from template | src:TaskCardEditor |
| brand_field_default_options *(inv)* | TASK | Canonical default dropdown option lists | sql:apply_brand_field_default_options |
| apply_brand_field_default_options | TASK | Fill empty brand_fields.options for tenant | sql:seed_tenant_defaults |
| seed_tenant_defaults | AUTH | Clone `_template` tenant config into new tenant | src:TenantsAdmin; sql:seed_dummy_users |
| storage_object_ref *(inv)* | PRF | Parse storage://bucket/path or storage URL | sql:dam_index_* triggers |

### Scheduling and time
| Function | Domain | Purpose | Called from |
|---|---|---|---|
| add_time_registration *(inv)* | SCHED | Add hours for subject/day (upsert-add) | src:LogTimeButton, TimeTrackerWidget |
| confirm_time_registrations *(inv)* | SCHED | Save registration grid and mark days complete | src:TimeRegistrationModal |
| emit_registration_prompts | SCHED | Write today's prompt rows per tenant clock | **cron** registration-prompt-tick |
| week_start_of *(inv)* | SCHED | Monday of week | **none** (orphan from retired timesheet lock) |

### Credits
| Function | Domain | Purpose | Called from |
|---|---|---|---|
| check_credit_available | AI | Wallet has balance for cost | sql:consume_credits; fn:_shared/credits |
| consume_credits | AI | Debit wallet, write ledger | fn:_shared/credits (imaiger-generate, vidaigen-generate only) |
| get_credit_cost | AI | Price lookup | src:useCredits; fn:_shared |
| grant_credits | AI | Admin grant | src:CreditsAdmin |
| set_wallet_limit | AI | Admin limit | src:CreditsAdmin |
| ensure_credit_wallet | AI | Create wallet if missing | sql:consume/grant/set_wallet_limit |
| roll_wallet_period | AI | Reset period usage | sql:consume_credits |
| user_billing_tenant_id | AI | Tenant to charge for a user | sql:check_credit_available, consume_credits |

### Storage / ops
| Function | Domain | Purpose | Called from |
|---|---|---|---|
| storage_usage_rows | PRF | Bytes/objects per tenant/bucket (internal) | sql:snapshot_storage_usage, storage_usage_by_tenant |
| storage_usage_by_tenant | PRF | Same, gated to platform scope | src:useStorageUsage |
| snapshot_storage_usage | PRF | Write daily snapshot | **cron** storage-usage-snapshot |
| resolve_tenant_branding | PRF | Tenant theme tokens for shell | src:TenantContext |
| log_realtime_subscription | DEAD | Audit a realtime subscription | **none** |

### Demo data
| Function | Domain | Purpose | Called from |
|---|---|---|---|
| seed_demo_data | AUTH | Deterministic demo tenant (brands, 26 people, 100 tasks) | src:TenantsAdmin |
| seed_dummy_users | AUTH | 26-person demo roster | sql:seed_demo_data |
| seed_dummy_tasks | AUTH | 100 demo tasks | sql:seed_demo_data |
| seed_dummy_initiatives | AUTH | Demo initiatives | src:ITAdmin |
| seed_dummy_bookings | DEAD | Demo bookings; **inserts into dropped `task_bookings`, so it's broken** | **none** |
| demo_brands *(inv)* | AUTH | The 3 demo brands | sql:seed_* |
| demo_seed_hash *(inv)* | AUTH | Deterministic pseudo-random | sql:seed_dummy_tasks |

### Trigger functions
Each of these is called only from the triggers listed in §3: authorized_emails_guard_domain_owner, brand_fields_attachments_are_derived, dam_index_imaiger_generation, dam_index_task_attachment, dam_index_vidaigen_generation, enforce_all_day_booking_midnight, freeze_task_created_by, llm_models_check_replacement, mark_feedback_responded_from_comment, mark_feedback_responded_from_reviewer, membership_capacity_default, notifications_assign_tenant, reject_fixed_start_collision, reject_task_dependency_cycle, set_booking_child_tenant, set_initiative_lookup_defaults, set_task_lookup_defaults, set_tenant_id_on_insert, tasks_cascade_brand_to_subtasks, tasks_inherit_parent_brand, tg_assetbuildr_touch_updated_at, touch_tenant_permissions, touch_user_guide_sections, update_updated_at_column.

**Never called:** `week_start_of`, `log_realtime_subscription`, and `seed_dummy_bookings` (which is also broken). `policy_audit` and `security_definer_audit` are called only by tests, which is their purpose.

---

## 3. Triggers

There are 157 triggers on public tables. The 4 triggers on `storage.buckets` and `storage.objects` are Supabase internals and aren't counted.

### Business-rule triggers
| Trigger | Table | Function | Business rule enforced |
|---|---|---|---|
| trg_authorized_emails_domain_owner | authorized_emails (BI/BU email, tenant_id) | authorized_emails_guard_domain_owner | A domain rule can't be claimed by two tenants |
| brand_fields_attachments_are_derived | brand_fields (BI/BU) | brand_fields_attachments_are_derived | Attachment fields are always `source='derived'` |
| trg_dam_index_task_attachment | task_attachments (AI) | dam_index_task_attachment | A task file in dam-assets gets a DAM index row |
| trg_dam_index_imaiger | imaiger_generations (AI) | dam_index_imaiger_generation | A generated image is auto-added to the DAM |
| trg_dam_index_vidaigen_insert / _update | vidaigen_generations (AI; AU of video_url) | dam_index_vidaigen_generation | A finished video is auto-added to the DAM |
| trg_scheduled_bookings_all_day | scheduled_bookings (BI/BU) | enforce_all_day_booking_midnight | All-day bookings start and end at midnight, tenant tz |
| set_tenant_scheduled_booking_attendees / _exceptions | booking child tables (BI/BU) | set_booking_child_tenant | Child rows inherit the parent booking's tenant |
| tasks_freeze_created_by | tasks (BU) | freeze_task_created_by | Task creator is immutable (NULL may be filled once) |
| tasks_inherit_parent_brand | tasks (BI) | tasks_inherit_parent_brand | Subtask takes parent's brand |
| tasks_cascade_brand_to_subtasks | tasks (AU of brand_id) | tasks_cascade_brand_to_subtasks | Brand change cascades to subtasks |
| trg_tasks_dependency_cycle | tasks (BI/BU depends_on_task_id) | reject_task_dependency_cycle | No dependency loops |
| trg_tasks_fixed_start_collision | tasks (BI/BU scheduled_start_at, assignees) | reject_fixed_start_collision | A pinned start can't collide with another pinned task or a busy booking for the same assignee |
| zz_set_task_lookup_defaults | tasks (BI) | set_task_lookup_defaults | Missing status → first active tenant status |
| zz_set_initiative_lookup_defaults | initiatives (BI) | set_initiative_lookup_defaults | Missing status/prioritisation → first active catalog value |
| tenant_memberships_capacity_default | tenant_memberships (BI) | membership_capacity_default | Capacity defaults to the tenant's default_hours_per_day |
| notifications_set_tenant | notifications (BI) | notifications_assign_tenant | Tenant from caller, else the recipient's active tenant |
| trg_pfr_from_comment | proof_comments (AI) | mark_feedback_responded_from_comment | A reviewer's comment marks their feedback request responded |
| trg_pfr_from_reviewer | proof_reviewers (AI/AU decision) | mark_feedback_responded_from_reviewer | A reviewer's decision marks their request responded |
| llm_models_check_replacement | llm_models (BI/BU) | llm_models_check_replacement | Replacement model must exist and be enabled |
| tenant_permissions_touch | tenant_permissions (BU) | touch_tenant_permissions | updated_at |
| trg_touch_user_guide_sections | user_guide_sections (BU) | touch_user_guide_sections | updated_at/updated_by |
| trg_assetbuildr_*_touch (×3) | assetbuildr_campaigns/folders/templates (BU) | tg_assetbuildr_touch_updated_at | updated_at |

### Boilerplate triggers
**`set_tenant_id_on_insert` (BEFORE INSERT, 70 triggers).** It fills `tenant_id` from `current_tenant_id()` when the client leaves it NULL, but it trusts a tenant_id the client supplies; only RLS checks that value. It's attached to: ai_assistant_config, app_settings, brand_examples, brand_field_categories, brand_fields, brand_knowledge_entries, brand_knowledge_sections, brand_protected_words, brands ×2, brief_drafts ×2, brief_submissions ×2, debrief_analyses, editor_prompts, format_prompts, gate_requirement_templates, ghostwriter_drafts, imaiger_generations, imaiger_prompt_presets, imaiger_style_templates, initiative_gates ×2, initiative_phase_documents, initiative_phase_notes, initiative_phase_plans ×2, initiative_phase_steps ×2, initiatives ×2, initiative_statuses, initiative_types, longform_doc_templates, longform_section_templates, meeting_transcripts, metric_cards, person_commercials, person_skills, phase_action_field_config, phase_duration_settings, project_size_options, region_settings, scheduled_bookings, skills, staffing_recommendations, survey_answers, survey_campaigns, survey_invitations, survey_questions, survey_submissions, survey_templates, task_attachments, task_card_layouts, task_card_layout_templates, task_comments, task_priorities, tasks ×2, task_statuses, teams, time_registration_days, time_registrations, title_rates, titles, user_brand_access, vidaigen_generations, vidaigen_motion_templates, work_type_tenant_settings.

**Duplicate triggers.** Several tables carry two identical tenant triggers, which is Lovable-era residue:
- brands: `set_tenant_brands` and `set_tenant_id_brands`
- tasks: `set_tenant_clickup_tasks` and `set_tenant_id_tasks`
- brief_drafts, brief_submissions, initiatives, initiative_gates, initiative_phase_plans, initiative_phase_steps: one `set_tenant_*` and one `set_tenant_id_*` each

`assetbuildr_campaigns` also has two `updated_at` triggers.

**`update_updated_at_column` (BEFORE UPDATE, 61 triggers).** It sets `updated_at` and appears on almost every table that has an `updated_at` column. Laravel timestamps cover this.

---

## 4. Cron jobs and pg_net calls

**No migration creates a cron job.** They're set up separately in each environment, and the local `cron.job` table is empty. The list below comes from `docs/OLD/PORTING_CLONE_SUPABASE.md` and the migration comments. There are four live jobs. The port plan says three because it predates `storage-usage-snapshot`.

| Job | Schedule | Target | Purpose |
|---|---|---|---|
| registration-prompt-tick | `*/15 * * * *` | `select public.emit_registration_prompts()` | Weekdays: for each tenant whose local clock has just passed `registration_prompt_at`, insert one `registration_prompts` row per person per day. Realtime then opens the time-registration modal. |
| storage-usage-snapshot | `17 3 * * *` | `select public.snapshot_storage_usage()` | Daily storage totals per tenant/bucket, for Admin → System → Storage |
| proof-feedback-tick | not recorded in the repo | pg_net `net.http_post` → edge fn `proof-feedback-tick` (secret key in header) | Mark overdue feedback requests and email the sender; email the recipient a reminder within 24 h of due. The 24 h is hardcoded, and the configured ProofAI alarms aren't read. |
| survey-tick-every-15min | every 15 min | pg_net → edge fn `survey-tick` | Run survey campaigns by trigger type (monthly, task_completed, brief_submitted); send a reminder 3 days after an unanswered invitation |

- **Retired:** `timesheet-friday-reminder`, which called `emit_timesheet_reminders()`. Both were dropped in `20260924110000`. Older clones still need `cron.unschedule`.
- **pg_net:** apart from the two HTTP cron jobs, nothing in the repo calls `net.http_*`: no migration, no SQL function, no trigger. The extension is enabled only so those jobs can run.
- **Briefish equivalent:** the Laravel scheduler, with four scheduled commands or jobs.

---

## 5. Edge functions

There are 57 functions in `supabase/functions` (excluding `_shared`), and 1 in `supabase/functions-disabled/mcp`.

**Auth styles:**
- **LLM-JWT:** `_shared/llm/auth.ts` verifies the caller's JWT on every model call (`auth: req`).
- **JWT:** the function itself calls `auth.getUser()` or `getClaims()`.
- **Token:** a public share or OAuth token with `verify_jwt=false`.
- **Gateway:** the default `verify_jwt=true` and no check of its own, so the public anon key gets through.

**SR** marks functions that create a service-role client.

| Function | Domain | Purpose | Called from | Auth style | SR |
|---|---|---|---|---|---|
| ai-module-run | AI | Generic LLM run for LaunchPad modules (RESEARCH'r etc.) | ResearchrPanel, GenericModule, runModule | LLM-JWT | n |
| analyze-metric-tasks | PRF | LLM analysis for custom metric cards | metricCalculations (**orphaned file**) | LLM-JWT | n |
| assetbuildr-share-decide | AI | External approver decision on a share | AssetBuildrShareViewer (public) | Token | y |
| assetbuildr-share-get | AI | Load share snapshot | AssetBuildrShareViewer (public) | Token | y |
| balance-workload | SCHED | LLM workload rebalancing suggestions | **no UI caller** (LLM test harness only) | LLM-JWT | y |
| brand-knowledge-generate | AI | Generate brand knowledge entries | BrandVoice | JWT + LLM | n |
| brief-assistant | BRF | Chat assistant in brief form | BriefAssistantPanel | LLM-JWT | n |
| brief-field-assist | BRF | AI help per brief field | FieldAIAssist | LLM-JWT | n |
| close-account | AUTH | Close own/other account (`close_user_account`) | RemovePersonDialog | JWT | y |
| create-user | AUTH | Invite/create user + membership + allow-list, email | Auth, UserManager, roleUtils | JWT (role bands) | y |
| dam-analyze-image | AI | Auto-tag DAM image | Dam | LLM-JWT | n |
| debrief-analyse | BRF | De-Briefer analysis (SSE streaming) | ToolsDebrief, DebrieferTab, DebriefInContextPanel (direct fetch) | JWT + LLM | n |
| debrief-assistant | BRF | Debrief Assistant on initiative phase | DebriefAssistantModal | LLM-JWT | y |
| delete-user | AUTH | Revoke membership (`revoke_tenant_membership`) | RemovePersonDialog | JWT | y |
| fetch-remote-image | AI | CORS proxy for generated assets (asset ticket) | fetchRemoteImage, Vidaigen/Imaiger share dialogs | JWT/ticket | n |
| fetch-url-text | AI | SSRF-safe URL → text | ResearchrPanel | JWT | n |
| generate-login-link | AUTH | Super admin magic link as user | LoginAsUserDialog | JWT (super admin) | y |
| generate-timeline | BRF | mAIstro timeline from debrief | useDebriefPlan, MaistroSettings | LLM-JWT | n |
| ghostwriter-brand-check | AI | Brand compliance check | InlineBrandCheckPanel | JWT + LLM | n |
| ghostwriter-edit | AI | Editor tools (rewrite etc.) | EditorToolsPanel | JWT + LLM | n |
| ghostwriter-generate | AI | Copy generation (+ evaluator loop) | GhostwriterStudio, RepurposePanel | JWT + LLM | n |
| ghostwriter-longform-generate | AI | Long-form doc generation | GhostwriterStudio | JWT + LLM | n |
| ghostwriter-proofread | AI | Proofreading | EditorToolsPanel, InlineProofPanel, TextProofDialog | JWT + LLM | n |
| imaiger-generate | AI | Image generation via OpenArt MCP; charges credits | ImaigerStudio | JWT | n |
| imaiger-oauth-callback | AI | OpenArt OAuth redirect target | browser redirect | Token (state) | n |
| imaiger-oauth-start | AI | Begin OpenArt OAuth (tenant admin) | OpenArtConnectionCard | JWT | n |
| imaiger-prompt-wizard | AI | Prompt wizard for Imaiger | ImaigerPromptWizard | LLM-JWT | n |
| impersonate-user | AUTH | Super admin impersonation | useImpersonation, UserSwitcherDialog | JWT (super admin) | y |
| issue-ghostwriter-token | DEAD | HMAC SSO token for external `ghostwraiter.lovable.app` | **none** | JWT | n |
| llm-health | AI | Per-capability provider smoke test | LLMAdmin | JWT (super admin / tenant admin) | y |
| notify-contact-request | PRF | Email the contact form to ops | Auth.tsx | **public** (verify_jwt=false) | n |
| notify-user-message | PRF | Admin → person email message | SendMessageDialog | JWT + authorize() | y |
| notify-workload-alert | SCHED | Email over-capacity alerts (deduped) | TeamWorkloadSection | JWT | y |
| parse-brief-text | BRF | Pasted text/transcript → brief fields | PasteBriefDialog, parseBriefFields, RecordMeetingDialog | LLM-JWT | n |
| parse-document | BRF | PDF/DOCX/TXT → text | ResearchrPanel, BriefInput | LLM-JWT | n |
| predict-analyze | AI | PredictAI attention analysis | usePredictAI | LLM-JWT | n |
| predict-task-insights | AI | Task-level predictive insights | PredictTaskInsights | JWT + LLM | n |
| proof-feedback-send | PRF | Send proof review request emails | useProofFeedback | JWT | y |
| proof-feedback-tick | PRF | Overdue/reminder emails | **cron only** | **Gateway** | y |
| proof-public-access | PRF | External reviewer view/comment/decide | PublicProofPage | Token | y |
| recaill-bootstrap | AI | Crawl a site → brand knowledge draft | ToolsRecaill, ToolsRecaillImport | JWT + LLM | n |
| recaill-suggest-rules-urls | AI | Suggest writing rules/URLs | ToolsRecaill | LLM-JWT | n |
| recommend-team | AI | Team Advisor staffing options | StaffingAdvisorPanel | LLM-JWT | n |
| reset-demo-data | AUTH | Reset the demo user's data | DemoModeBanner | JWT in-function (verify_jwt=false; demo user or admin) | y |
| send-custom-email | DEAD | Supabase Auth "send email" hook (branded auth mail) | **hook disabled** (EMAIL.md: stays off) | Hook | y |
| set-active-tenant | AUTH | Super admin steps into tenant | TenantContext | JWT (claims) | y |
| survey-public-access | PRF | Public survey load/submit | PublicSurveyPage | Token | y |
| survey-send-now | PRF | Manually send a campaign | useSurveys | JWT | y |
| survey-tick | PRF | Campaign automation and reminders | **cron only** | **Gateway** | y |
| sync-plan-to-initiative | BRF | Push De-Briefer plan → initiative tasks/subtasks | PushPlanDialog, useTaskDeepLink | JWT + authorize_as | y |
| sync-plan-to-task | BRF | Push mAIstro plan → subtasks on a task | PushPlanDialog, MaistroTab | JWT + authorize_as | y |
| system-health | PRF | API call stats for admin | SystemHealthMonitor | JWT (super admin) | y |
| task-proxy | TASK | All task reads/writes, comments, attachments (31 call sites) | taskScope, PlannerHome, brandScope, … | JWT (claims) + caller_standing | y |
| tov-generate | AI | Tone-of-voice generation | BrandVoice | JWT + LLM | n |
| tov-research | AI | Tone-of-voice web research | BrandVoice | JWT + LLM | n |
| tov-rules | AI | Writing-rule extraction | BrandVoice | JWT + LLM | n |
| transcribe-meeting | BRF | Audio → transcript | RecordMeetingDialog | LLM-JWT | n |
| translate-campaign | AI | Translate AssetBuild'r campaign | TranslateDialog | LLM-JWT | n |
| user-activity | PRF | Login and API activity for admin | UserActivityMonitor | JWT (super admin) | y |
| vidaigen-generate | AI | Video generation via OpenArt; charges credits | VidaigenStudio | JWT | n |
| *functions-disabled/mcp* | DEAD | MCP server exposing `src/lib/mcp/tools` | not deployed | — | — |

**Unused or flagged:**
- **No caller:** `issue-ghostwriter-token` (points at a lovable.app host), `send-custom-email` (hook off), `balance-workload` (no UI caller), and `analyze-metric-tasks` (its only caller, `metricCalculations.ts`, is imported by nothing).
- **Callable with the anon key:** `proof-feedback-tick` and `survey-tick` have no check of their own, so anyone holding the public anon key can trigger them.
- **Shared modules** that need porting with their functions: `_shared/llm/*` (gateway, catalogue, SSE, auth), `mail.ts`, `membership.ts`, `credits.ts`, `safe-fetch.ts`, `asset-ticket.ts`, `openart-mcp.ts`, `brand-knowledge.ts`, `planStaffing.ts`, `brandAudience.ts`, `rates.ts`, `docx.ts`, `survey-send.ts`, `taskStatuses.ts`, `tenant-branding.ts`, `dates.ts`.
- **Credits:** only `imaiger-generate` and `vidaigen-generate` charge credits. The other AI functions are metered on the shared Google key but don't spend credits.

---

## 6. Storage buckets

| Bucket | Public | Purpose | Policies summary |
|---|---|---|---|
| avatars | yes | Profile and user-guide images | Public read; authenticated users write, update and delete under their own `{uid}/` folder |
| tenant-logos | yes | Tenant logo | Public read; super admin all; tenant admin all under `{tenant_id}/` |
| brief-attachments | no | Brief and task attachments | Tenant-scoped `{tenant}/{uid}/…`; owner or tenant admin may update or delete; super admin bypass. **Two loose legacy policies remain:** any authenticated user may INSERT anywhere in the bucket, and a uid-first-folder delete rule |
| dam-assets | no | DAM, generated images and videos, task files | Tenant-folder CRUD; super admin bypass |
| brand-knowledge | no | RecAIll uploads | Tenant-folder CRUD (no super admin bypass) |
| proof-assets | no | Proof files and PDF pages | Tenant-folder CRUD; super admin bypass |
| predict-assets | no | PredictAI originals and heatmaps | Tenant-folder CRUD; super admin bypass |
| initiative-documents | no | Initiative phase documents | Tenant-folder CRUD; super admin bypass |

There are 33 storage policies in all. No bucket sets a size or MIME limit. `platform_settings.max_upload_bytes` (1 GB) is enforced in the app, and the project-wide 50 GB ceiling is Supabase project config, not schema. Values are stored as `storage://bucket/path` refs, which `storage_object_ref()` parses.

---

## 7. Feature flags

**Platform flags.** These live in `platform_feature_flags`, are edited in Admin → System → Beta feature control, and are listed in `src/lib/features/registry.ts`. A key with no row counts as disabled.

| Key | Gates | Default (test seed `tests/seeds/public.platform_feature_flags.json`) |
|---|---|---|
| initiatives | Initiative planning, Planner Home initiative triage, every task/booking/brief/debrief → initiative link. It also hides 4 permissions in the role matrix: convert_task_to_initiative, create_edit_initiatives, delete_initiatives, edit_initiative_planning_fields | enabled (`disabled=false`) |
| launchpad | LaunchPad nav tab, Home card, and the /tools hub. With it off, the modules stay reachable by URL | **disabled** |

**Tenant-level toggles and settings.** These are `app_settings` rows, plus `ai_module_settings` and columns on `tenants`.

| Key | Gates | Default (template) |
|---|---|---|
| proofai_enabled | ProofAI on Tools, plus approval flow and alarm config. **The config is stored but never enforced** | `{enabled:true}` |
| predictai_enabled | PredictAI | `{enabled:true}` |
| predictai_config | PredictAI model, fallback, sensitivity, system prompt | gemini-pro / flash |
| surveys_enabled | Surveys | `{enabled:true}` |
| recaill_defaults | RecAIll crawl model, pages, rule target | flash, 16 pages |
| brand_filter_label | Wording of brand dropdowns | Brand/Brands; also force-inserted by `seed_tenant_defaults` |
| update_brief_enabled | "Update brief" action (FieldManager) | **not in template**, so absent means off |
| task_link_presets | Task link label presets | **not in template**; code falls back to defaults. DATABASE_MODEL notes the writer is broken (upserts on a dropped constraint) |
| ai_module_settings (table) | Per-module enabled, show_in_launchpad, surfaces, models, roles, outputs | rows created on demand, not in template |
| brand_knowledge_sections.recaill_enabled | Whether a knowledge section feeds prompts | per section |
| tenants.* | Branding tokens, `timezone`, `workday_start/hours`, `default_hours_per_day`, `registration_prompt_at`, `registration_overdue_days`, `proof_wait_pct`, `first_phase_pct`, `date_format`, `plan_subtask_label` | column defaults |

---

## 8. Tenant template

`seed_tenant_defaults(new_tenant_id)` clones each of the 18 tables below from the reserved `_template` tenant (id `…0001`). That tenant is loaded from `supabase/tenant-template/*.json` by `bun run seed:tenant-template`, and both use the same table list as `scripts/lib/tenantTemplate.ts`. The function then:
- runs `apply_brand_field_default_options()`;
- force-inserts the `brand_filter_label` setting;
- raises an error if no `task_statuses` rows exist.

The clone deliberately leaves out brands, brand_knowledge_sections, memberships and demo data.

| File | Rows | Contents |
|---|---|---|
| brand_field_categories.json | 7 | brand_identity, messaging, project_details, target_audience, task_fields, timeline_budget, visual_assets |
| brand_fields.json | 62 | The field catalog: system task fields (assignees, due_date, brand_id, created_by…), brief fields (budget, deliverables, call_to_action, competitors, personas…), brand fields (fonts, guidelines URL…), each with flags (show_in_briefing, show_in_task_card, edit_roles, scope). Category is remapped by name |
| task_card_layouts.json | 1 | Default task-card element layout |
| ai_assistant_config.json | 2 | Prompt and model for "Debrief Assistant" and "mAIstro" |
| metric_cards.json | 10 | Avg turnaround, overdue, role utilization, completed, in progress, by brand/priority/status, team efficiency, weekly completion (**UI unmounted**) |
| initiative_statuses.json | 8 | Approved, Briefed, Completed, In Preparation, In Progress, In Review, On Hold, Planning |
| initiative_types.json | 8 | Campaign, Event, Must Win Battle, Opportunity, Product Launch, Rebrand, Seasonal, Strategic Important |
| project_size_options.json | 4 | Small, Medium, Large, Enterprise |
| region_settings.json | 23 | Global, EMEA, Nordics, DACH, APAC, LATAM… (several overlap, e.g. "Asia Pacific" and "APAC") |
| phase_duration_settings.json | 32 | 8 phases × 4 sizes → duration_days. Phases: briefing, ideation, planning, master_content, creative_production, activation_preparation, activation, reporting |
| phase_action_field_config.json | 36 | Action Points sections and fields per phase |
| gate_requirement_templates.json | 42 | Checklist requirements per gate_number |
| app_settings.json | 6 | brand_filter_label, predictai_config, predictai_enabled, proofai_enabled, recaill_defaults, surveys_enabled |
| titles.json | 72 | Agency job titles (Art Director, Copywriter, Account Manager, Developer…) |
| title_rates.json | 72 | Billable and internal cost rate + currency per title (remapped by title name) |
| skills.json | 47 | Skill library with categories (Copywriting, Art direction, 3D & CGI, CRM…) |
| task_statuses.json | 11 | New Task, In Preparation, Ready for Production, In Production, Review, Ready for Review, Feedback Ready, Approved, Completed, On Hold, To Archive (with is_complete / is_closed) |
| task_priorities.json | 4 | Urgent, High, Normal, Low |

**Global reference rows.** These are rows with `tenant_id IS NULL`, or tables with no tenant column. They're seeded by migrations rather than the template, but every tenant still depends on them:

| Table | Rows |
|---|---|
| role_permissions | 107 |
| permissions | 29 |
| permission_groups | 3 |
| user_guide_sections | 102 |
| llm_models | 3 |
| work_types | 8 |
| booking_duration_presets | 8 |
| credit_costs | 14 |
| format_prompts | 15 |
| editor_prompts | 7 |
| longform_doc_templates | 4 |
| longform_section_templates | 13 |
| assetbuildr_templates | 0 locally (supports `is_system` rows) |
| platform_feature_flags | 2 |
| platform_settings | 1 |

---

## 9. Views, enums, types

**Views:**
- `mcp_connections_status`: `mcp_connections` without the token columns. Read by OpenArtConnectionCard.
- `realtime_active_subscriptions`: realtime subscriptions joined to profiles. **Unused.**

**Enums:**
- `app_role`: viewer, briefer, planner, creator, user_manager, finance_manager, tenant_admin, super_admin.
- `membership_status`: pending, active, revoked.
- `app_permission`: 33 values. **Four of them are dead:** `view_qa_backlog`, `add_qa_questions`, `access_auto_tagging` and `view_task_card_b_variant` aren't in the `permissions` catalog, and nothing in src, policies or functions references them.

There are no composite types or domains.

**Realtime publication** (`supabase_realtime`):
- `notifications`: subscribed by useNotifications.
- `registration_prompts`: subscribed by TimeRegistrationProvider.
- `tasks`: **published but nothing subscribes to it.**

**Other notable schema shapes:**
- `tasks` keeps ClickUp-era types: a text `id`, jsonb `assignees`, and dates as epoch-ms text.
- `tasks.status` and `tasks.priority` are composite FKs `(tenant_id, id)` into the catalogs.
- `initiatives.project_url` and `clickup_project_url` are a dangling string link plus a generated mirror column.
- `survey_campaigns.trigger_type` CHECK allows only monthly, task_completed, brief_submitted and manual.

---

## 10. Dead or broken references

| Reference | Where | Status |
|---|---|---|
| `.from('phase_brief_field_config')` (read + upsert) | `src/hooks/usePhaseManagement.ts` → **PhaseDialog** (live via InitiativeCardModal → PhaseGanttChart) and PhaseFieldSettings / PhaseStepDialog (orphaned) | **Table doesn't exist.** Brief/De-Brief tabs silently show "No fields configured". DATABASE_MODEL says to repoint at `brand_fields.show_in_briefing` |
| `.from('phase_responsibility_guidelines')` | usePhaseManagement → PhaseDialog (live), PhaseStepDialog | **Table doesn't exist**; fails silently |
| `.from('asset_time_estimates')` | usePhaseManagement → PhaseStepDialog (orphaned) | Table doesn't exist |
| `.from('task_bookings').update(...)` | `src/components/task-overview/TaskDetailsDialog.tsx:219` (subtask sync) | **Table dropped**; the error is only console-logged |
| `INSERT INTO task_bookings` | SQL `seed_dummy_bookings()` | Broken, and nothing calls it |
| `functions.invoke('regenerate-summary')` | `task-details/field-renderers/DefaultField.tsx:40` | **No such edge function** |
| `[functions.notify-conflict]` | `supabase/config.toml` | No such function directory |
| `survey-tick` queries `trigger_type='schedule'` | `supabase/functions/survey-tick/index.ts:38` | Impossible under the CHECK constraint; the admin UI's TS type offers it anyway |
| `workload_alert_notifications.team_member_id` | notify-workload-alert | Holds `profiles.id`; name refers to the dropped `team_members` |
| `week_start_of()` | SQL | Orphan from the retired timesheet lock |
| `log_realtime_subscription()`, `realtime_subscription_audit`, `realtime_active_subscriptions` | SQL | Built, never wired |
| 4 dead `app_permission` enum values | enum | See §9 |
| `tasks` in the realtime publication | publication | No subscriber |
| `useMetricCards`, `TimeTrackingOverview`, `metricCalculations.ts`, `useUserPerformance`, `useMilestoneSync`, `Step2Copy`, `src/lib/mcp/*` | src | Imported by nothing, though `src/lib/mcp/*` is used by the disabled `mcp` function. They keep `metric_cards` and `analyze-metric-tasks` looking used |
| `update_brief_enabled`, `task_link_presets` app_settings keys | src | Not in the tenant template, so new tenants start on code defaults. The `task_link_presets` writer is broken (see DATABASE_MODEL observation 2) |
| ProofAI approval flows and alarms (`app_settings.proofai_enabled` config) | proof-feedback-send/tick | Configured in the UI but never enforced |
| `sso_domains` | ITAdmin | Write-only; login ignores it |
| Loose `brief-attachments` storage policies | storage | "Authenticated users can upload brief attachments" (any path) and "Users can delete own brief attachments" overlap the tenant-scoped policies |
| `issue-ghostwriter-token` | edge fn | Uncalled; targets `ghostwraiter.lovable.app` |
| `send-custom-email` | edge fn | Auth hook intentionally off |
| `.from('creator_home_settings' \| 'resource_teams' \| 'team_resources' \| 'team_members' \| 'user_roles')`, `.rpc('my_team_member' \| 'revoke_user_role')` | `src/test/*.test.ts` | Not bugs: these tests assert the retired objects stay gone |

**Checks that found nothing:**
- `types.ts` is not stale: every table and RPC matches the DB.
- No edge function `.from()`s or `.rpc()`s a missing object.
- No RLS-enabled table lacks policies, except `mcp_oauth_states`, which is deliberately service-role-only.
- Column-level phantoms were **not** exhaustively checked. DATABASE_MODEL records one fixed instance, `profiles.name` vs `full_name`.
