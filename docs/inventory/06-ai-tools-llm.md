# 06 — AI tools (other than De-Briefer / mAIstro), LLM platform, brand knowledge

*Rows marked against BRIEFISH_DESIGN.md v1.0 and the decision register in FEATURE_INVENTORY.md (2026-12-17).*

Domain inventory for Phase 1. Old app: `~/www/in-house` (paths below are relative to it). Verified against code, not just docs; doc/code discrepancies are flagged in Notes. De-Briefer, mAIstro, `brief-assistant`, `brief-field-assist`, `parse-brief-text` and `generate-timeline` are in [05](05-briefs-initiatives-maistro.md) and only referenced here.

## 1. The old setup in brief

- **Where the tools live.** There are three ways in:
  - The **LaunchPad hub** at `/tools`. It is behind the platform feature flag `launchpad`, which **ships disabled**.
  - The task dialog's **"AI Modules" tab**. It is always visible and not gated by anything.
  - Direct URLs `/tools/<tool>`, which work even with the flag off.
- **There is no per-role access control on any AI tool.** Every authenticated tenant member can use every tool.
- **Lovable prototypes.** Most tools were built by the Lovable bot (`gpt-engineer-app[bot]`, commits titled "Changes") between May and July 2026. After that, the only human commits are app-wide sweeps: the move off the Lovable AI gateway, security fixes H1/H3a, query caching, date formats.
  - Only **Team Advisor**, the **LLM layer/LLM Admin** and **credits RPCs** got real feature work from a human.
- **LLM calls.** All LLM calls go through `supabase/functions/_shared/llm` (Vercel AI SDK) to **Google Gemini**, using one platform API key.
- **Image and video generation.** These go through **OpenArt via MCP**, using an OAuth connection per tenant.
- **Credits.** Credits exist, but are only enforced on image and video generation. LLM spend is unmetered and has no rate limit (open security items H3b and H3c).
- **E2E coverage of the tools is close to nil.** LLM fixtures exist only for mAIstro, De-Briefer and parse-brief. The specs in this domain test the security plumbing (fetchers, the LLM-mocking integrity check, brand-knowledge tenant isolation) and the LaunchPad flag. None of them test what a tool actually does.

### Tool summary

Sizes are approximate lines of TS/TSX, covering pages, components, hooks, edge functions and the tool's own admin panels.

| Tool | Purpose | Size | Gating | E2E | Last meaningful change | Maturity | Briefish v1 |
|---|---|---|---|---|---|---|---|
| LaunchPad hub | Tile grid of modules, DAM, AssetBuild'r and 4 external links | 250 | flag `launchpad` (off by default) | admin/betaFeatureControl | 2026-09-10 (flagged off) | working, hidden | Dropped |
| GhostwrAIter | On-brand copy: generate (writer and evaluator loop), long-form, edit, repurpose, brand check, proofread, drafts, send to briefer as a proof | ~5,500 | none (URL and task tab) | none | 2026-09-28 (proof integration); Lovable until 2026-06-25 | working (Lovable-built, largest AI tool) | In |
| RecAIll | Brand bootstrap from website (crawl → tone, rules, protected words, knowledge), brand notes, bulk brand import | ~2,000 | none (URL) | misc/pageTitle only | Lovable 2026-06-09; sweeps only after | prototype | In |
| Brand knowledge (sections/entries) | Tenant-defined knowledge sections, per-brand entries and files, injected into GhostwrAIter prompts | ~1,300 | Admin → AI Modules → RecAIll | admin/brandKnowledgeVisibility | 2026-08-12 (C4 fix and tests) | working | In |
| BrandVoice admin | Per-brand tone, rules, protected words, examples, knowledge, with 4 AI helpers | ~620 | Admin → AI Modules → GhostwrAIter | none | Lovable 2026-05-19 | prototype | In |
| ProofAI (AI part only) | The human proofing workflow (see Proofing inventory). Its AI part is only the text proofread dialog, which calls `ghostwriter-proofread` | 300 | `app_settings.proofai_enabled` (hub tile only) | tasks/proofFormats (human workflow, not AI) | 2026-09-30 (human workflow) | the human workflow is maintained; the AI part is borrowed from GhostwrAIter | In |
| PredictAI | Upload a creative and get an LLM-guessed attention heatmap plus metrics (attention, clarity, engagement, cognitive load, brand recall) | ~2,500 | none | none | Lovable 2026-06-23 | prototype | Dropped |
| Task forecast | Task AI tile: hours, complexity, risks and roles from the task text. Auto-runs and is not saved | ~300 | none | none | 2026-08-12 | prototype | Folded into Maistro |
| Team-AdvAisor | Staffing options (lean / balanced / specialist) from skills, rates and capacity | ~720 | none (URL only when the hub is off) | none | 2026-09-29 | maintained | Folded into Maistro |
| RESEARCH'r | 13 consulting research templates, source from URL or document, save to RecAIll | ~1,100 | none (hub modal and task tile) | fetchers/researchrUrlFetch (URL fetch only) | 2026-08-09; Lovable 2026-06-24 | prototype | Dropped |
| Image Generator (Imaiger) | OpenArt image generation with style templates and an LLM prompt wizard | ~3,100 | needs an OpenArt OAuth connection (tenant admin) | none (paid) | 2026-09-06 (H1); Lovable 2026-07-09 | working prototype | Dropped |
| Video Generator (Vidaigen) | OpenArt image→video (Kling, Seedance, Veo) with motion templates | ~2,200 | needs an OpenArt connection | none (paid) | 2026-09-06 (H1); Lovable 2026-07-10 | working prototype | Dropped |
| AssetBuild'r | Multi-format banner and social canvas editor, templates, translate, export, external share | ~13,600 (~880 dead) | none | none | Lovable 2026-07-10; sweeps only after | prototype (large; public share is broken) | Dropped |
| Brand DAM | Per-brand asset library with AI auto-tagging | ~1,000 | none (URL) | fetchers/providerUrlGuard (tag fn URL guard only) | Lovable 2026-07-10 | prototype | Dropped |
| SearchDog | Task tile: `ilike` search over other tasks (**not AI**) | 125 | none | none | — | prototype | Dropped |
| Prepare for end-point | Task tile: bundle generations, attachments and drafts into DAM / AssetBuild'r | 690 | none | none | 2026-09-27 (sweep) | prototype | Dropped |
| External tools | TRAINSLATOR, PerAIscope, SeAIrchDog, AdsChecker: links to in-house.ai marketing URLs | 40 | flag `launchpad` | none | — | links only | Dropped |
| LLM gateway and LLM Admin | Provider layer, model catalogue, health matrix | ~2,500 | LLM Admin tab (`manage_tenant_settings`; editing the catalogue is super-admin only, via RLS) | admin menu and `llm_models` policy only (integrity/tenantScoping) | 2026-09-06 | maintained | In |
| Credits | Wallets, cost catalogue, ledger, admin, `/credits` page | ~1,300 including RPCs | Admin → Credits (`manage_tenant_settings`) | menu label only | 2026-09-09 | working (only image and video enforce it) | In |

## 2. Inventory

Decision key: keep / rework / drop / new / n/a (see FEATURE_INVENTORY.md). "(judgement)" marks a row the register and spec do not settle. "none" in the e2e column means no end-to-end coverage. In design spec refs, "AI modules" means the *Unique aspects → AI modules* section and "Tenant configuration" means *Tenant Management → Tenant configuration*.

### AI module framework and entry points

| # | Feature | Old e2e specs | Old code (pages, hooks, RPCs, functions) | Decision | Design spec ref | Notes |
|---|---|---|---|---|---|---|
| AI-01 | LaunchPad hub `/tools` | admin/betaFeatureControl ("LaunchPad is off until a super admin unticks it") | `pages/Tools.tsx`, `FeatureRoute`, `lib/features/registry.ts` (`launchpad`), `platform_feature_flags`, home card perm `launchpad` | drop (D-01) | — | Off by default: returns a 404, with no nav item or home card. Lists the modules where `ai_module_settings.enabled && show_in_launchpad`, plus hard-coded DAM and AssetBuild'r tiles. ProofAI is hidden if `proofai_enabled` is false. RESEARCH'r, Imaiger and Vidaigen open as modals. Copy hard-codes "in-house.ai app suite". |
| AI-02 | External tool tiles | none | `Tools.tsx externalTools` | drop (D-01) | — | 4 links out to in-house.ai marketing pages. |
| AI-03 | Task dialog "AI Modules" tab | none | `components/ai-modules/TaskAIModulesSection.tsx`, `TaskDetailsDialog.tsx` | rework (P-53) | Task Edit / View | 9 tiles: Task forecast, GhostwrAIter, PredictAI, SearchDog, RESEARCH'r, Image, Video, AssetBuild'r, Prepare for end-point. **Not gated** by the flag, by `ai_module_settings`, or by role. The GhostwrAIter modal confirms before closing with unsaved changes, and can be opened from the proofs list with the `ghostwraiter:open` window event. In Briefish the tab offers only GhostwrAIter and Maistro's estimate, by role. |
| AI-04 | Module registry and manifests | none | `src/modules/registry.ts`, `manifests/*.ts` (9), `types.ts` | rework (judgement) | AI modules | Each manifest has: id, name, icon, surfaces, allowedContext, inputs, outputs, defaultModel and fallbackModel, settingsSchema, legacyRoute. Most of these fields are read by nothing (see AI-05 and AI-06). |
| AI-05 | Admin → AI Modules → Access & visibility | none | `pages/admin/AIModules.tsx`, `useModuleConfig.ts`, table `ai_module_settings` (per tenant and module) | rework (P-53) | Tenant configuration | Edits enabled, show_in_launchpad, surfaces, context, outputs, allowed_roles and model/fallback. **Only `enabled` and `show_in_launchpad` are read, and only by the hidden hub.** Model, roles, context, outputs and `config` are stored but unused. LLM_GATEWAY.md says RESEARCH'r reads `ai_module_settings.model`; it does not. Only per-module model, prompts and settings survive; enabled, show_in_launchpad and allowed_roles are dropped. |
| AI-06 | Generic module host | none | `ModuleHost.tsx`, `ModuleSlot.tsx`, `components/GenericModule.tsx`, `ModuleSettingsForm.tsx`, `useModuleAccess.ts`, `runModule.ts`, `context.tsx`, `components/*Module.tsx` | drop (D-01) | — | **Dead code.** Nothing outside `src/modules` mounts `ModuleSlot`/`ModuleHost`, and `ModuleSettingsForm`/`useModuleAccess` have no callers. That makes the manifests' `settingsSchema` dead as well, e.g. GhostwrAIter's default tone, max length, custom system prompt, and De-Briefer's depth. |
| AI-07 | `ai-module-run` generic LLM function | none | `supabase/functions/ai-module-run` | drop (D-01) | — | Its only live caller is RESEARCH'r. It accepts a **client-supplied `systemPrompt` and `model`**, so any authenticated user has a general-purpose LLM proxy on the platform key, with no credits and no rate limit. |
| AI-08 | Admin "AI Modules" shell | admin menu (user/adminMenuContents) | `pages/admin/ToolsSettings.tsx` (`/admin/ai-modules/<tool>`), Admin tab perm `manage_tenant_settings` | rework | Tenant Settings | Sidebar entries: Access, GhostwrAIter (BrandVoice + Prompts), De-Briefer, mAIstro, RecAIll, ProofAI, PredictAI, Image, Video, AssetBuild'r, Surveys, and "Shared AI" (a "coming soon" placeholder). An unknown slug falls back to Access. |
| AI-09 | Per-tenant assistant prompt and model config | (via 05) | `ai_assistant_config` (assistant_type, prompt_template, model, version_name), `hooks/useAIAssistant.ts`, `pages/admin/assistantConfigGate.tsx`, `lib/assistantConfigGate.ts` | rework | Tenant configuration | Used by `debrief`, `debrief_assistant`, `maistro` and `balance_workload`; see 05. The gate renders "pick a tenant" for a super admin who is not inside a tenant. This is a second, separate per-tenant AI-config table alongside `ai_module_settings`. |
| AI-10 | Tool-to-tool handoff and "Back to task" | none | `lib/proofai/handoff.ts` (sessionStorage `inhouse.tool-handoff.v1`), `lib/taskReturn.ts`, `components/task-return/TaskReturnPill.tsx` | drop (judgement) | — | A single payload passes between tools (text, brand, task, language, protected words). The pill shows on `/tools/*` while a return is set. Without a hub, tools open from the Brief, Task or Brand they act on. |
| AI-11 | AI access control | none | none: no AI permissions in `permissionCatalog.ts`; `allowed_roles` unused | new (P-53) | What each role can do | Any member, including briefers (customer staff), can run every tool and spend credits. |

### GhostwrAIter

| # | Feature | Old e2e specs | Old code | Decision | Design spec ref | Notes |
|---|---|---|---|---|---|---|
| GW-01 | Short-form generate | none | `pages/ToolsGhostwriter.tsx`, `components/ghostwriter/GhostwriterStudio.tsx` (Generate step), fn `ghostwriter-generate` | rework (P-51) | AI modules | **Inputs:** brand, format, language (**en/de/es/da**), objective, audience, key points, and an optional task. **Loop:** the writer drafts, then an evaluator scores it 0–100 with feedback and issues. It retries up to **2 iterations**, stopping early at **score ≥ 85**. The score and the list of iterations are shown. Writer and evaluator models are hard-coded (`gemini-flash-latest`). The draft is saved server-side. Languages narrow to Danish and English, and input can come from a Brief. |
| GW-02 | Brand context in prompts | none | `ghostwriter-*` fns, `_shared/brand-knowledge.ts` | rework (P-52) | AI platform | The prompt includes: `brands.*` (tone_description, system_prompt, writing_rules, knowledge), up to 8 `brand_examples`, up to 80 `brand_protected_words`, and the knowledge-entries block (BK-13). If a task is given, its name, description and initiative are added. **The Brief itself is not used; only the task text is.**. The brand block comes from the unified brand profile and now also includes the Brief. |
| GW-03 | Format prompts | none | `format_prompts` (16 global seeds, plus tenant/brand rows), `FALLBACK_FORMATS` | keep | Tenant configuration | Example formats: LinkedIn post, Instagram caption, Google ad, Email body, Tagline. The prompt with no brand and no tenant is the fallback guidance. "Multi-page website" is listed as a future format. |
| GW-04 | Long-form documents | none | `ghostwriter/LongformPanel.tsx`, fn `ghostwriter-longform-generate`, `longform_doc_templates` (5 seeds), `longform_section_templates` | keep (P-51) | AI modules | Applies to the White paper and Brochure formats. Generation is section-by-section, with an outline sidebar and per-section regenerate. No evaluator loop (score is null). |
| GW-05 | Edit step: rich text and editor actions | none | `studio/RichTextEditor.tsx`, `studio/EditorToolsPanel.tsx`, fn `ghostwriter-edit`, `editor_prompts` (8 global seeds) | keep (P-51) | AI modules | Seeded actions include "Push brand voice harder", "Localize to Danish" and "Localize to English". Prompts can be global, per tenant or per brand. |
| GW-06 | Repurpose step | none | `studio/RepurposePanel.tsx` → `ghostwriter-generate` | drop (P-51) | — | Turns the current draft into other formats. Each result is saved as a child draft (`source_draft_id`). |
| GW-07 | Inline brand check | none | `ghostwriter/InlineBrandCheckPanel.tsx`, fn `ghostwriter-brand-check` | keep (P-51) | AI modules | Returns a score 0–100, feedback and issues. |
| GW-08 | AI proofread | none | fn `ghostwriter-proofread`, `proofai/TextProofDialog.tsx`, `EditorToolsPanel` | keep (P-51) | AI modules | Returns a summary and suggestions (category, severity, original → suggested, reason), each applied or dismissed individually. Also reachable from ProofAI ("Open in GhostwrAIter"). This is the **only AI piece in ProofAI**. |
| GW-09 | Drafts, history and versions | none | `ghostwriter_drafts` (user_id, tenant, brand nullable, task_id **text**, input, output, score, iterations, source_draft_id), `DraftHistoryDialog`, `GhostwriterDraftsTree`, `VersionsPanel` | keep (P-51) | AI modules | Autosaves, with a save-status indicator. The drafts tree shows the proof status of each draft. Drafts belong to their user. |
| GW-10 | Send to briefer (copy approval via proofs) | none | `GhostwriterStudio.handleSendToBriefer`, `useProofs` (create proof / add version), `proofai/SendForFeedbackDialog`, `ghostwriter/BrieferReviewPanel.tsx` | rework (P-51) | Proofing | Needs a linked task. Creates or extends one "[GhostwrAIter]" text proof per task. Can "save version without sending". Briefer comments show in the studio, and "Apply briefer feedback" regenerates a new version. The draft goes to proofing as a new asset on its Task, through the Briefish proofing sequence. |
| GW-11 | Task binding and embedding | none | `?taskId=`/`?brandId=`, `components/ai-modules/GhostwriterTaskPanel.tsx`, `embedded` prop | keep (P-51) | AI modules | Runs as a page or inside the task's AI Modules modal. |
| GW-12 | Display banner preview | none | `ghostwriter/DisplayBannerPreview.tsx` | drop (P-51) | — | Shows the copy mocked up in a banner. |
| GW-13 | Brand sidebar in studio | none | `ghostwriter/BrandKnowledgePanel.tsx` | keep | Brands | Shows brand voice data, with a link to `/tools/recaill?brandId=`. |
| GW-14 | Prompts admin | none | `pages/admin/PromptsManager.tsx` | rework | Tenant configuration | CRUD for format and editor prompts, filtered by global, a brand, or all. Has active flag and order. |
| GW-15 | External GhostwrAIter SSO token | none | fn `issue-ghostwriter-token` | drop (judgement) | — | **Dead.** Signs an HMAC token for `ghostwraiter.lovable.app` and has no caller. |
| GW-16 | `ghostwriter_memory` table | none | schema only | drop (judgement) | — | **Unused.** |

### Brand knowledge, BrandVoice and RecAIll

There are **three overlapping stores**: (a) brand-voice columns on `brands` plus examples and protected words; (b) `brand_knowledge_sections` / `_entries`; (c) the `brand_fields` catalog, which 02 and 05 cover.

| # | Feature | Old e2e specs | Old code | Decision | Design spec ref | Notes |
|---|---|---|---|---|---|---|
| BK-01 | Brand voice profile | none | `brands.tone_description, system_prompt, writing_rules[], knowledge, source_urls`; `pages/admin/BrandVoice.tsx`; `pages/ToolsRecaill.tsx` | rework (P-52) | Brands | Edited in two places: Admin → AI Modules → GhostwrAIter, and `/tools/recaill?brandId=`. |
| BK-02 | Protected words | none | `brand_protected_words` (phrase, kind, note) | keep (P-52) | Brands | GhostwrAIter must keep these verbatim. |
| BK-03 | Brand examples and notes | none | `brand_examples` (label, content, display_order); BrandVoice; `pages/ToolsRecaillNotes.tsx` | keep (P-52) | Brands | Few-shot examples for GhostwrAIter. Can be reordered. |
| BK-04 | AI: tone from examples | none | fn `tov-generate` | rework (P-52) | AI modules | Reads up to 20 examples and 50 protected words. Writes `tone_description` and `system_prompt`. Becomes part of the Brand knowledge builder; a Tenant Admin reviews the draft before saving. |
| BK-05 | AI: writing rules from examples | none | fn `tov-rules` | rework (P-52) | AI modules | Becomes part of the Brand knowledge builder. |
| BK-06 | AI: quick tone research from a URL | none | fn `tov-research` (safeFetch) | rework (P-52) | AI modules | Becomes part of the Brand knowledge builder, fetched through the guarded fetcher. |
| BK-07 | AI: knowledge from source URLs | none | fn `brand-knowledge-generate` (safeFetch of `brands.source_urls`) | rework (P-52) | AI modules | Becomes part of the Brand knowledge builder, fetched through the guarded fetcher. |
| BK-08 | RecAIll brand bootstrap | misc/pageTitle | `pages/ToolsRecaill.tsx` (~1,000 lines), fn `recaill-bootstrap` | rework (P-52) | AI modules | Takes a brand name and URLs; can deep-crawl via **Firecrawl** if `FIRECRAWL_API_KEY` is set, at 3–20 pages. Returns tone, system prompt, rules, protected words and knowledge. **Save inserts a new brand, or updates one matched by name**, and writes `brand_change_log`. A local draft autosaves and can be exported/imported as JSON. **The default brand name is hard-coded to "Radisson Hotels".**. It no longer creates brands: the builder drafts a profile for an existing brand and a Tenant Admin reviews it. |
| BK-09 | Suggest rules and URLs from brand name | none | fn `recaill-suggest-rules-urls` | drop (judgement) | — | The builder takes the brand's own website and example texts, not guesses from a name. |
| BK-10 | Bulk brand import | none | `pages/ToolsRecaillImport.tsx` | drop (P-52) | — | Runs the bootstrap once per brand and creates brands outside the brand admin. |
| BK-11 | RecAIll defaults | none | `components/settings/RecaillSettingsPanel.tsx`, `app_settings.recaill_defaults` | rework | Tenant configuration | Settings: deepCrawl, model, writingRuleTarget (12), maxPages (10), temperature (0.3). |
| BK-12 | Structured brand knowledge | admin/brandKnowledgeVisibility (3 tests) | `components/brand-knowledge/*`, `hooks/useBrandKnowledge.ts`, `brand_knowledge_sections` (tenant: key, kind text/list, entry_schema, prompt_hint, recaill_enabled, is_system), `brand_knowledge_entries` (brand, section, title, content, url, metadata), bucket `brand-knowledge` (`<tenant>/<brand>/…`) | rework (P-52) | Brands | Lives at Admin → AI Modules → RecAIll. New tenants start with **no sections**; test seeds come from `scripts/seed-brands.ts`. Written to by RESEARCH'r (RS-03) and read by AssetBuild'r. |
| BK-13 | Knowledge injected into prompts | (unit: `src/test/rls-tenant-isolation.test.ts`) | `_shared/brand-knowledge.ts loadBrandKnowledgeBlock` | keep | AI platform | Runs **as the caller**, so RLS bounds the brand (the C4 fix). Caps: 1,200 chars per entry and 8,000 for the whole block. Files are included as signed URLs. Callers: 5 GhostwrAIter fns plus `brief-field-assist`. |
| BK-14 | Knowledge tenant and brand isolation | admin/brandKnowledgeVisibility | RLS on `brand_knowledge_*`; client also filters by tenant | keep (D-06) | Brands | The e2e alone does not prove RLS, because the client filter would hide a failure; the RLS unit test does. |
| BK-15 | Inbound MCP server | none | `src/lib/mcp/*` (tools incl. `get_brand_knowledge`, `list_brands`, `list_tasks`), `supabase/functions-disabled/mcp`, route `/.lovable/oauth/consent` (`OAuthConsent.tsx`) | drop (D-01) | — | **Not deployed**: its 26 MB bundle exceeds the 20 MB limit, and it has a placeholder issuer. |

### PredictAI, Task forecast, Team-AdvAisor

| # | Feature | Old e2e specs | Old code | Decision | Design spec ref | Notes |
|---|---|---|---|---|---|---|
| PD-01 | Create a prediction test | none | `pages/ToolsPredictAI.tsx`, `predictai/CreatePredictDialog.tsx`, `FrameEditor.tsx`, `IndustrySelect.tsx`, `hooks/usePredictAI.ts`, `predict_tests`, bucket `predict-assets` | drop (D-01) | — | Takes an image or video frames, name, industry, brand, optional task and a sensitivity. |
| PD-02 | Attention analysis | fetchers/providerUrlGuard (URL guard only) | fn `predict-analyze`, `lib/predictHeatmap.ts` | drop (D-01) | — | Uses Gemini **Pro** by default, configurable. Returns regions and metrics (attention, clarity, engagement, cognitive_load, brand_recall) plus a report; the heatmap is rendered on the client. **An LLM guessing saliency, not a trained attention model**, which is a product-claim risk. `assertSafeUrl` runs before the provider fetches the image. |
| PD-03 | Results view and tests list | none | `predictai/PredictResultView.tsx`, `?test=`, `?task=` | drop (D-01) | — | |
| PD-04 | Task integration | none | `predictai/TaskPredictSection.tsx`, `TaskPredictBadge.tsx`, `useTaskPredictSummary` | drop (D-01) | — | Shows on the task dialog. |
| PD-05 | PredictAI settings | none | `settings/PredictAISettingsPanel.tsx`, `app_settings.predictai_config` | drop (D-01) | — | Settings: model, fallback, system prompt, user template. **The "Module enabled" toggle is read by nothing.** |
| PD-06 | `predict_analysis_cache` table | none | schema only | drop (D-01) | — | **Unused.** |
| TF-01 | Task forecast | none | `ai-modules/PredictTaskInsights.tsx`, fn `predict-task-insights` | rework (D-01) | AI modules | **Auto-runs on every open** of the tile and is never saved. Returns estimated hours, complexity, risks and suggested roles. Overlaps mAIstro's estimates. Folded into Maistro's estimates; it no longer auto-runs on open. |
| TA-01 | Staffing advisor | none | `pages/ToolsTeamAdvisor.tsx`, `people-hub/StaffingAdvisorPanel.tsx`, fn `recommend-team`, `staffing_recommendations` | rework (D-01) | AI modules | Reads `tenant_members()`, `skills`, `person_skills`, `person_commercials` (rates) and membership hours/day. Returns 3 options (lean / balanced / specialist), each with people, contribution, reason, cost, hours, risks and missing skills. Saved runs are listed. Kept in step with the Sept 2026 skills and titles rework. Reachable only by URL while the hub is off. Overlaps mAIstro's skill-based assignment. Folded into Maistro's suggested assignees, using skills and capacity only because rates are dropped (D-02). |

### RESEARCH'r

| # | Feature | Old e2e specs | Old code | Decision | Design spec ref | Notes |
|---|---|---|---|---|---|---|
| RS-01 | Research templates | none | `components/researchr/ResearchrPanel.tsx`, `modules/research/insightCards.json` (13 cards) | drop (D-01) | — | Examples: personas, journeys, competitive landscape, GTM, pricing. Fields are prefilled from task and brand context. Runs through `ai-module-run` (AI-07) with the model fixed to `DEFAULT_MODEL`. |
| RS-02 | Source material | fetchers/researchrUrlFetch (3 tests) | fn `fetch-url-text` (auth + safeFetch), fn `parse-document` (docx text via `_shared/docx.ts`, PDF to Gemini) | rework (P-28) | Brief lifecycle | `parse-document` is shared with the brief flow (05). RESEARCH'r use is dropped; document parsing stays for Brief paste & auto-fill and URL fetch for the Brand knowledge builder. |
| RS-03 | Save to RecAIll | none | `ResearchrPanel` SaveToRecaill dialog → `brand_knowledge_entries` (`metadata.source='researchr'`) | drop (D-01) | — | Only sections with `recaill_enabled` are offered. |

### Image and video generation (OpenArt)

| # | Feature | Old e2e specs | Old code | Decision | Design spec ref | Notes |
|---|---|---|---|---|---|---|
| IM-01 | Image studio | none | `components/imaiger/ImaigerStudio.tsx`, fn `imaiger-generate`, `_shared/openart-mcp.ts` | drop (D-01) | — | Options: prompt, style template, aspect, 1–4 images. OpenArt models `nano-banana-2`, falling back to `flux-1.1-pro`. Flow is submit then `openart_creation_wait`. Checks and consumes credits. |
| IM-02 | Prompt wizard | none | `imaiger/ImaigerPromptWizard.tsx`, fn `imaiger-prompt-wizard`, `imaiger_prompt_presets` | drop (D-01) | — | The LLM only drafts the prompt; it never sees OpenArt. |
| IM-03 | Persistence and gallery | none | `imaiger_generations` (`task_id NOT NULL`), `generations/BrandFolderGallery.tsx` | drop (D-01) | — | **Generations from LaunchPad (no task) are not saved.** Task generations appear in the task's Assets. |
| IM-04 | Next-step handoffs | fetchers/assetProxy (proxy only) | `ImaigerShareToProofDialog`, "Image ready — what's next?" → Vidaigen / AssetBuild'r | drop (D-01) | — | |
| IM-05 | OpenArt connection per tenant | none | `admin/OpenArtConnectionCard.tsx`, fns `imaiger-oauth-start` (tenant admin) and `imaiger-oauth-callback` (anon), `mcp_connections`, `mcp_oauth_states` | drop (D-01) | — | OAuth PKCE with dynamic client registration; tokens refresh automatically. Shared by IM and VG. |
| IM-06 | Style templates admin | none | `admin/ImaigerTemplatesManager.tsx`, `modules/imaiger/templates.ts`, `imaiger_style_templates` | drop (D-01) | — | Categories: style, camera, lighting. Starter templates are included. |
| VG-01 | Video studio | none | `components/vidaigen/VidaigenStudio.tsx`, `pages/ToolsVidaigen.tsx`, fn `vidaigen-generate` | drop (D-01) | — | Input is one image or A→B frames, with a motion template. Models: Kling 2.1 std/pro/master, Kling 1.6 pro, Seedance pro/lite, Veo 3 fast. Duration 3, 5 or 10 s; aspect ratio selectable. Credits per model are 5–15 creative. `probeImage` uses safeFetch. |
| VG-02 | Frame sources and persistence | none | reads task attachments, `dam_assets`, `imaiger_generations`; writes `vidaigen_generations` (task only) and DAM | drop (D-01) | — | |
| VG-03 | Share video to ProofAI | none | `VidaigenShareToProofDialog.tsx` | drop (D-01) | — | |
| VG-04 | Motion templates admin | none | `admin/VidaigenTemplatesManager.tsx`, `vidaigen_motion_templates` | drop (D-01) | — | `vidaigen_prompt_presets` is **unused**. |

### AssetBuild'r, DAM, other task tiles

| # | Feature | Old e2e specs | Old code | Decision | Design spec ref | Notes |
|---|---|---|---|---|---|---|
| AB-01 | Campaigns list | none | `assetbuildr/launchpad/Launchpad.tsx`, `NewCampaignDialog`, `editor/SetupWizard.tsx`, `assetbuildr_campaigns`, `assetbuildr_folders` | drop (D-01) | — | |
| AB-02 | Canvas editor | none | `pages/ToolsAssetBuildr.tsx` (1,800 lines), `assetbuildr/editor/*` | drop (D-01) | — | Layers, 31 banner and social formats, adaptive rescaling between formats, a format simulator and an inspector. |
| AB-03 | Templates | none | `editor/builtinTemplates.ts`, `assetbuildr_templates`, `pages/admin/AssetBuildrSettings.tsx` | drop (D-01) | — | Built-in templates, plus tenant templates per format. |
| AB-04 | Brand inputs | none | `useBrandContext.ts`, `LogoPickerDialog`, `BrandDAMPicker` | drop (D-01) | — | Logos come from RecAIll or the DAM, images from the DAM, and brand knowledge entries are read. |
| AB-05 | Copy | none | `GhostwriterCopyPicker`, `SocialCaptionsPanel` | drop (D-01) | — | Copy is picked from `ghostwriter_drafts`. |
| AB-06 | Translate campaign | none | `launchpad/TranslateDialog.tsx`, `InlineTranslationEditor.tsx`, fn `translate-campaign` | drop (D-01) | — | `translate-campaign` is **called only by AssetBuild'r**, not by the brief flow. |
| AB-07 | Export | none | `editor/ExportDialog.tsx` | drop (D-01) | — | Multiple sizes, PNG or JPG; transparent background is PNG only. |
| AB-08 | Share to ProofAI | none | `editor/AssetBuildrShareToProofDialog.tsx` | drop (D-01) | — | |
| AB-09 | External approval link | none | `pages/AssetBuildrShareViewer.tsx` (`/share/assetbuildr/:token`), fns `assetbuildr-share-get` / `assetbuildr-share-decide` (anon), `assetbuildr_shares` | drop (D-01) | — | **Broken end to end:** <ul><li>`share-get` reads `?token=` from the query string, but the viewer sends it in the body, so every load returns 400.</li><li>`share-decide` expects `status`, but the viewer sends `decision`.</li><li>The viewer reads `resp.snapshot`, but the function returns `share.snapshot`.</li></ul>Links never expire, and a decision can be overwritten. |
| AB-10 | Old 5-step wizard | none | `assetbuildr/Step1Brand…Step5Export.tsx`, `WizardSteps.tsx` | drop (D-01) | — | **Dead.** About 880 lines with no importer. |
| DM-01 | Brand DAM | none | `pages/Dam.tsx` (`/tools/dam`), `dam_assets` (brand_id nullable), bucket `dam-assets` | drop (D-01) | — | Filters by brand, source and tag. Supports upload with a size check, delete, change brand, and notes. The same bucket holds task attachments (taskAttachments and finalFiles specs assert the bucket). Brand imagery moves into brand configuration (NEW-05). |
| DM-02 | AI auto-tag | fetchers/providerUrlGuard | fn `dam-analyze-image` | drop (D-01) | — | Merges suggested tags into the existing ones. Checks `assertSafeUrl` before authenticating, which is what makes the guard spec free to run. |
| DM-03 | Prepare for end-point | none | `ai-modules/PrepareForEndpointPanel.tsx` | drop (D-01) | — | Bundles task image and video generations, attachments and GhostwrAIter drafts into the DAM, then opens AssetBuild'r. |
| DM-04 | SearchDog | none | `ai-modules/SearchDogPanel.tsx` | drop (D-01) | — | Not AI: an `ilike` search on task name and description across the tenant. |

### LLM platform

| # | Feature | Old e2e specs | Old code | Decision | Design spec ref | Notes |
|---|---|---|---|---|---|---|
| LLM-01 | Provider-agnostic LLM layer | none (unit: `bun run llm:test`) | `_shared/llm/{client,registry,deps,types}.ts` | rework | AI platform | Four functions: `runText`, `runStructured` (JSON Schema, enforced by the provider), `runStream` and `runTranscription`. Model slugs are `provider/model`. **Only the Google provider is registered.** A fallback model is tried once on a retryable error. In Laravel, the likely equivalent is Prism or similar. |
| LLM-02 | Caller auth on every LLM call | (fetchers specs check the 401 path) | `_shared/llm/auth.ts` | keep | AI platform | Fixes H3a. `auth` is a required field. Verifies the token against Auth, caches 60 s, and fails closed. Does identity only, not role or tenant ownership of `brandId`. The publishable key is refused. |
| LLM-03 | Model catalogue | integrity/tenantScoping (policy list) | `llm_models` (global: slug, label, hint, sort_order, enabled, replacement_slug), `_shared/llm/catalogue.ts`, migration `20260809100000` | rework | AI platform | Rows are never deleted. Disabling a model requires an **enabled** replacement (enforced by a trigger). The resolver follows replacement chains up to 5 hops, caches 60 s, and **fails open**. Uses `-latest` aliases, because pinned Gemini versions were retired without warning. Each tenant chooses only from models the Superuser has enabled for it. |
| LLM-04 | LLM Admin page | user/adminMenuContents (label) | `pages/admin/LLMAdmin.tsx`, fn `llm-health`, `hooks/useLlmModels.ts` | rework (judgement) | System Settings | Catalogue edits are super-admin only, via RLS. Any admin can run the health matrix: each enabled model × text, structured, stream, image and PDF. It makes one call per cell, sequential within a row and parallel across rows. Failed cells show the provider error and a fix hint. Moves to System Settings, Superuser only. |
| LLM-05 | Model selection per feature | none | `settings/ModelSelect.tsx`, `lib/ai/models.ts` (bootstrap defaults); stored in `ai_module_settings`, `ai_assistant_config`, `app_settings.predictai_config` and `.recaill_defaults` | rework | Tenant configuration | Selection is scattered. **28 edge functions hard-code a `gemini-flash(-lite)-latest` slug** (some only as a default), including all of GhostwrAIter, the tov-* functions, recommend-team and translate. A stored slug that is no longer in the catalogue stays selectable, labelled as such. |
| LLM-06 | Error normalisation | none | `_shared/llm/errors.ts` | keep | AI platform | Maps to 429 (rate limit), 402 (quota), 502 (upstream or retired model), 500 (config). Google reason codes are turned into hints; the hint is shown only in `llm-health`. |
| LLM-07 | Streaming to browser | (05: debrief) | `_shared/llm/sse.ts` | rework | AI platform | OpenAI-shaped SSE frames. Only `debrief-analyse` and `llm-health` still use it. |
| LLM-08 | Multimodal and documents | none | `runText`/`runStructured` content parts, `_shared/docx.ts`, `runTranscription` | rework (P-28) | AI platform | Images, PDF, audio and video go to Gemini. Office files are not accepted by Gemini, so `.docx` text is extracted locally. Transcription is used by `transcribe-meeting` (05). Transcription is dropped with meeting transcription; document parsing stays for Brief paste & auto-fill. |
| LLM-09 | Token usage logging | none | `usage` returned by `client.ts`, never persisted (`api_call_logs` is unrelated) | new (P-50) | AI platform | The data exists, but nothing stores it. Briefish stores the usage, price row, cost and credits for every call. |
| LLM-10 | Provider secrets | none | one `GOOGLE_GENERATIVE_AI_API_KEY` | keep | AI platform | No per-tenant keys. The key must have no IP restriction, because Supabase has no static egress IP. |
| LLM-11 | Rate limiting | none | none (H3c outstanding) | new | AI platform | The plan calls for a fixed-window count per user in the DB, checked by the LLM layer. |
| LLM-12 | SSRF guard for caller-supplied URLs | fetchers/* | `_shared/safe-fetch.ts` (628 lines: `safeFetch`, `safeFetchText`, `assertSafeUrl`, capped readers), `scripts/check-unsafe-fetch.ts` (`bun run check:fetch`), `safe-fetch:test` | keep | AI platform | Fixes H1. Caller-supplied URLs are fetched only through safeFetch, and the build fails on a bare `fetch(` of a non-literal URL. `assertSafeUrl` is for URLs a provider will fetch. |
| LLM-13 | Media proxy by identity | fetchers/assetProxy (2 tests) | fn `fetch-remote-image`, `_shared/asset-ticket.ts`, `lib/fetchRemoteImage.ts` | drop (D-01) | — | Accepts no URLs, only `{kind,id}` (read under the caller's RLS) or an HMAC `{ticket}` minted by the generate fns. It exists because provider CDNs send no CORS headers. |
| LLM-14 | E2E LLM fixture record/replay | integrity/llmMocking (2 tests) | `tests/lib/llm/{functions,mode,route,store}.ts`, `tests/llm-fixtures/` | rework | AI platform | Every browser call to a function in `LLM_FUNCTIONS` is served from committed fixtures; re-record with `--create-llm-fixture=force`. The integrity spec fails if a function that uses the LLM layer is missing from the list, or if a spec bypasses the fixture `test`. **OpenArt functions are not intercepted**, which is why no spec drives them. In Laravel, the likely equivalent is `Http::fake` or a fake provider. |
| LLM-15 | Smoke and unit scripts | none | `llm:test`, `llm:smoke`, `llm:smoke:remote`, `scripts/llm-smoke*.ts` | rework (judgement) | AI platform | |
| LLM-16 | OpenArt MCP client | none | `_shared/openart-mcp.ts` | drop (D-01) | — | Raw JSON-RPC calls over MCP Streamable HTTP. Needed only if IM/VG are kept. |

### Credits

| # | Feature | Old e2e specs | Old code | Decision | Design spec ref | Notes |
|---|---|---|---|---|---|---|
| CR-01 | Wallet model | none | `credit_wallets` (scope tenant/user, credit_type standard/creative, balance, limit_amount, period monthly/total, period_used, period_anchor), RPCs `ensure_credit_wallet`, `check_credit_available` | rework (P-50) | AI platform | No wallet, or a null limit, means **unlimited**. Monthly wallets give limit − used; total wallets give balance. The available amount is the minimum of the user and tenant wallets. Credits are **abstract units, not tokens**. Briefish keeps abstract credits, priced from real token cost, per tenant only; per-user caps and the standard/creative split are dropped. |
| CR-02 | Cost catalogue | none | `credit_costs` (tool, action, model, credit_type, cost; global rows plus tenant overrides), RPC `get_credit_cost`, 14 global seeds | rework (P-50) | AI platform | Seeded costs: brief_assistant 1, ghostwriter 1, proofai 1, researchr 1 (standard); imaiger 1; predictai 3; vidaigen 5–15 per model (creative). Becomes a price catalogue per model (USD per token type, with effective dates, plus per-request fees) rather than a cost per action. Credits = cost × markup. |
| CR-03 | Enforcement | none | `_shared/credits.ts` (`getCreditCost`, `checkCreditAvailable`, `consumeCredits`), RPC `consume_credits` | rework (P-50) | AI platform | **Only `imaiger-generate` and `vidaigen-generate` enforce credits.** Seeded LLM costs are never charged (H3b). The check **fails open** on an RPC error. `tenant_id` is required, so the right client is charged for multi-tenant users. Every LLM call is charged when it ends. The balance may go slightly below zero, and at or below zero new calls are refused. |
| CR-04 | Credits admin | user/adminMenuContents (label) | `pages/admin/CreditsAdmin.tsx`, RPCs `grant_credits`, `set_wallet_limit` (gate `is_tenant_admin`) | rework (P-50) | System Settings | Tabs: cost catalogue, tenant wallets, user wallets, activity (last 200). **A tenant admin can grant their own tenant credits**, so credits cannot cap what the agency is billed. Only the Superuser grants credits and sets prices and the markup; Tenant Admins see balance and usage in credits, never cost. |
| CR-05 | My credits page | none | `pages/Credits.tsx` (`/credits`), `hooks/useCredits.ts` | drop (P-50) | — | Shows wallets and history, filterable by granted/spent, type and tool (only Video and Image are offered). |
| CR-06 | Balance display | none | `credits/CostBadge.tsx` (`CreditBalanceMini` in the floating user badge; `CostBadge` on generate buttons) | drop (P-50) | — | Shown top-right to every user; displays ∞ when unlimited. A "Get more credits" link goes to `/credits`. |
| CR-07 | Ledger | none | `credit_ledger` (amount, tool, action, model, reference, balance_after_user/tenant, metadata) | keep (P-50) | AI platform | |
| CR-08 | Daily cost reconciliation and Superuser graph | none | none | new (P-50) | AI platform | At 04:00, computed cost per provider and day is compared with provider-reported cost; recent days are refreshed until they settle. Superuser graph of the past N days, with days beyond the deviation threshold highlighted. A settled day beyond the threshold raises a platform alert (07 `NEW-13`). Runs in the platform time zone (07 `NEW-12`). Needs provider accounts used only by production. |

### Referenced elsewhere (for completeness)

| # | Feature | Old code | Owner | Notes |
|---|---|---|---|---|
| REF-01 | Meeting transcription | fn `transcribe-meeting`, `brief/RecordMeetingDialog.tsx`, `meeting_transcripts` | 05 | Uses `runTranscription`. |
| REF-02 | Metric task analysis | fn `analyze-metric-tasks`, `lib/metricCalculations.ts` | metrics/reporting | LLM. |
| REF-03 | `balance-workload` | fn only | scheduling (04) | **No caller in `src/`**, so it is dead, though `ai_assistant_config` still has a `balance_workload` type. |
| REF-04 | `regenerate-summary` | `field-renderers/DefaultField.tsx` | tasks | **Bug:** invokes a function that does not exist. |
| REF-05 | ProofAI human workflow, proof formats | `ToolsProofAI.tsx`, `components/proofai/*`, `ProofAISettingsPanel` (routing rules) | proofing | Not AI despite the name; only GW-08 is AI. |
| REF-06 | Storage buckets and upload limits | docs/STORAGE.md | platform | `dam-assets`, `predict-assets` and `brand-knowledge` are AI-tool buckets. |

## 3. Things in the design spec not in the old app (`new`)

| # | Feature | Decision | Design spec ref | Notes |
|---|---|---|---|---|
| NEW-01 | GhostwrAIter writes from the **Brief** | new | AI modules | The old tool uses task name, description and initiative, not the brief record or its fields. |
| NEW-02 | **Tenant-level** LLM management and model selection | new | Tenant configuration | Old: a global catalogue (super admin) and scattered per-feature choices; most functions hard-code the model. |
| NEW-03 | **Token-based** credits for LLM tools, per tenant | new | AI platform | Old: abstract credits, enforced only on image and video; LLM unmetered. Needs usage capture (LLM-09). |
| NEW-04 | AI module configuration that actually drives behaviour (brand assets, tone of voice, LLM per module) | new | Tenant configuration | Old: `ai_module_settings` is largely ignored (AI-05). |
| NEW-05 | Brand configuration includes imagery | new | Brands | Old: imagery sits in a separate DAM tool and the RecAIll logo picker. |
| NEW-06 | Every AI artefact belongs to exactly one Brand | new | Brands | Old: `ghostwriter_drafts.brand_id` and `dam_assets.brand_id` are nullable; the image and video tools allow no brand. |
| NEW-07 | Configurable product name | new | Briefish design | Old: prompts and copy hard-code "house.io" / "in-house.ai", e.g. ``You are the "<id>" AI module inside house.io``. |
| NEW-08 | LLM rate limiting and usage logging | new | AI platform | Proposed addition (carried over from H3b/H3c); now specified under AI platform. |

## 4. Resolved questions

1. Which tools are in v1 → D-01
2. Fold Task forecast and Team-AdvAisor into Maistro → D-01
3. One brand-knowledge model, and which AI helpers stay → P-52
4. LLM provider and keys → `AI platform` (Prism, platform-level keys, Superuser catalogue, tenants choose per module); no EU data residency and no customer keys → D-08
5. Credits (metering, who grants, enforcement, per-user caps, balance badge) → P-50
6. GhostwrAIter scope for v1 → P-51 (with P-23 for languages)
7. AI access by role → P-53
