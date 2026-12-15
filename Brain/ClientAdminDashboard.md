# Client Admin dashboard

**Nav / layout (2026-08-19):** Organisation page is **removed**. Client home is **Dashboard**. Drill-downs sit under a **Services** dropdown: Security, Microsoft 365, Support & Devices. Huntress and Dropsuite stay on Dashboard glance (and their own pages). M365 licence utilisation lives on the **Microsoft 365** directory page.

| Role | Nav | Page |
|------|-----|------|
| All client-facing | **Dashboard** | Glance (health + value) |
| Client Admin | **Reports** | Value report |
| Client-facing | **Services → Support & Devices** (`/services/support-devices`) | SuperOps tickets + devices (org-wide for Client Admin; personal tickets for requester/billing) |
| If Huntress entitled | **Services → Security** | Huntress cases |
| If M365 entitled | **Services → Microsoft 365** | Directory + licence utilisation |
| Client Admin + M365 | **Services → MFA methods** (`/microsoft-365/mfa-methods`) | Per-user MFA / passkey / SMS-voice readiness + CSV (same inventory as staff) |
| Client Admin | **Online backups** (`/client-admin/backups`) from Dashboard Backup tile | Dropsuite inventory |

Legacy `/client-admin` redirects to `/services/support-devices`. Named route remains `client-admin.dashboard`.

Support & Devices answers:

1. **Tickets** - open by priority, categories, SLA (30 days), activity 7/14/30/all, open table, recently closed
2. **Devices** (Client Admin) - checking in / not, offline 30+ days, uptime 2+ days (restart, names paginated 5 per page), patch status, Home vs Pro vs Server, purchase-date age. RAM/HDD/SSD is **not shown**.

Controller: `ClientAdminDashboardController` injects SuperOps metrics only (not the full feed registry). Glance still uses `DashboardFeedRegistry`.

## Dashboard feed contract (modular)

All **Dashboard glance** integrations implement `App\Contracts\DashboardFeed` and are registered in `AppServiceProvider` → `DashboardFeedRegistry`.

| Concern | Where |
|---------|--------|
| Contract | `app/Contracts/DashboardFeed.php` |
| Registry | `app/Services/Portal/DashboardFeedRegistry.php` |
| Feed adapters | `app/Services/Portal/Feeds/*DashboardFeed.php` |
| Metrics engines | `app/Services/{SuperOps,Huntress,Dropsuite,M365}/…` |
| System health tiles | `resources/views/client-admin/feeds/_*.blade.php` |
| Controller | Glance/prewarm: registry. Support & Devices: SuperOps service only |
| Prewarm | loops critical vs optional feeds from registry |
| Orphan queue flags | `ClearsOrphanedFeedRefreshFlags` trait |

### Feed checklist (add a new vendor)

1. DB mapping column on `clients` + migration + Admin create/edit field  
2. `config/services.php` block + env (`*_ENABLED` if optional)  
3. `ApiClient` + `*MetricsService` with `summaryForClient` / `queueRefresh` / `needsBackgroundRefresh` / `refreshAndStore`  
4. Summary DTO with `hasData()`, `refreshInProgress`, `lastRefreshedAt`  
5. `Refresh*Job` on `high`, unique, write `*.refresh_started` / `*.last_result`  
6. Adapter implementing `DashboardFeed` + register in `AppServiceProvider` list (**order = tile order**)  
7. Blade partial under `client-admin/feeds/` if it is a System health tile; `overviewPartial(): null` for prewarm-only  
8. Integration Health: add to `FEED_COLUMNS` + `JOB_CLASS_HINT` + `clientRow()` builder (same adaptive `evaluate()` path as SuperOps)  
9. Unit tests + Brain section  

**usecure:** Phase 1 skeleton shipped, optional sold product, `USECURE_ENABLED=false` until vault key + pilot. - [UsecureIntegration.md](UsecureIntegration.md)

**Integration Health is the technician refresh dashboard** (`/admin/integration-health`): Huntress and Dropsuite are full columns next to SuperOps / M365 / Entra - same live poll, orphan clear, stuck/due/aging statuses, and adaptive prewarm.

**SuperOps SCIM column (2026-08-13):** When SuperOps is sold and Entra sync is on, **SuperOps SCIM** sits next to **Devices & tickets**. It reports Entra **Sync 1** (provisioning job + export to requesters) - cached Graph health ~30m - separate from SuperOps GraphQL dashboard refresh. **Export stopped** / **Setup needed** count as **Failed** in portfolio KPIs and surface in **Needs attention** + notices.

**Staff Admin and Integration Health speed:** `/admin` and `/admin/integration-health` (including the 5-second poll) call `overview(..., liveScimHealth: false)`. A cold `scim.health.*` cache used to call Microsoft once per client before HTML was returned, which hung both pages. Apply SCIM / repair now **write** that cache after Graph; Edit Client and a cold IH cell also queue `WarmClientOnboardingChecksJob`. Cache TTL is 30 minutes. While warming, SCIM shows **Checking** (not Failed, not “re-Apply SCIM”). Timing settings is a closed dialog until the button is used. Close, the dimmed area, and Escape dismiss it. Mail-domain IH notices are scoped to the viewer's clients (account managers never see other tenant names there).

**Optional push alerts (2026-11-03):** `portal:notify-integration-health` every 15 minutes. When severity stays `warning`/`critical` for `INTEGRATION_HEALTH_ALERT_SUSTAINED_MINUTES` (default 15), send once to Teams webhook and/or email, then cooldown (`INTEGRATION_HEALTH_ALERT_COOLDOWN_MINUTES`, default 180). Off until `INTEGRATION_HEALTH_ALERTS_ENABLED=true` plus a channel. In-app IH remains the primary surface (ADR-023).

**Repair:**
- Credentials missing → Edit Client → **Apply SCIM**
- Job stopped but templates OK → **Retry SCIM export** or `portal:repair-superops-scim --client={id}`
- **0 SCIM templates** / “could not resolve enterprise app” → **Retry Graph setup** (recreates SCIM-capable app) then **Apply SCIM** - not Azure UI, not delete client - [SuperOpsEntraSync.md](SuperOpsEntraSync.md)

**Priorities:**  
- `critical` - SuperOps (always prewarm even when queue deep)  
- `optional` - Huntress, Dropsuite, usecure, M365  
  - **Cold optional** (no snapshot yet for sold/mapped feed): **still queue** when jobs ≥40  
  - **Warm optional** (already has cache, only requeue for age): **skipped** when jobs ≥40  

Ops KPI: **sold feed cold cells → 0**. Staff **Admin → Dashboard** shows **Sold product coverage** (`IntegrationHealthService::productCoverage()`): live %, setup, cold, failed - not email reports (ADR-023). Super admins can filter that matrix by account manager (or clients with no AM), and anyone on Staff Admin can **Export CSV** of the current filter. Account managers already only see their assigned clients; the AM filter is for super admins.

**Cache keys:** Integration Health and prewarm cold-detection call each metrics service’s public `cacheKey($clientId)` (SuperOps, Huntress, Dropsuite, M365 insights). **Never** hardcode or fallback to older `…:vN` keys - version skew causes false “Never loaded” (2026-08-10 Dropsuite v3 incident).

**Credentials:** one MSP partner API set per vendor in `.env` for all customers; per-client mapping IDs only.

---
## Shared client visibility (people + systems)

Service: `App\Services\Portal\ClientVisibilityService`

One rule for Organisation overview, SuperOps tickets, M365 people/directory, Huntress cases, Dropsuite tiles, and future feeds.

**Do not conflate Client Admin with Technician Admin.**

| Who | Scope | What they see |
|-----|-------|----------------|
| **Technician Admin** (`super_admin`, `account_manager`) | **All customers** they can access (`super_admin` = every client; AM = assigned clients) | Full org data for each of those customers. Cross-customer view via **Staff Admin** (Integration Health, Clients, per-client tools). |
| **Client Admin** (`client_admin`) | **Only their customer** | All people + all systems for **that one** organisation (devices, tickets, licences, backups, security cases). Never other customers. |
| **Requester / Billing Admin** | Their customer, personal only | **Their** tickets, **their** M365 person row, **their** Huntress cases, **their** Dropsuite last backup time - not colleagues’. |
| Other organisations | - | Never (client-facing users cannot cross tenants) |

Identity match: work email (preferred), SuperOps requester id when present, else name/local-part on the record. Personal users cannot run org-wide **Refresh**.

New feeds: use `ClientVisibilityService::canViewOrganisationWide` / `matchesPerson` - do not invent a one-off gate.

Staff roles (`account_manager`, `super_admin`) are unchanged.

## Different clients see different homes (product mix)

**Clients do not all get the same dashboard layout.** Sold products (especially Huntress MDR and Dropsuite) change hero stats and tile labels. This is **by design**, not a bug or missing protection.

| Scenario | What the **client** home shows | Why |
|----------|--------------------------------|-----|
| Support sold; **Huntress not sold** | Hero: tickets resolved · open · SLA. Security = **Add-on** (optional). No empty “Threats stopped -”. | Empty MDR would look like zero security. On IT still handles security via tickets; automated MDR metrics only when Huntress is sold. |
| Huntress **sold** + mapped | Hero includes **Threats stopped** (from Huntress feed) + tickets + SLA | Real MDR numbers only - never invent from SuperOps tickets. |
| Huntress sold but **not mapped / cold** | Threats may show `-` until IH live | Finish org ID + Integration Health; status Setup needed, not Add-on. |

### Where technicians see this

| Surface | What’s there |
|---------|----------------|
| **Admin → Clients → Edit** | Panel **What the client sees at home** - mode badge (Support-led vs MDR + support), hero strip labels, four tiles with staff entitlement vs client card label, bullets. Source: `ClientHomeOverviewService::staffHomeComposition()`. |
| **Admin → Clients** (list) | Legend note: grey **H** → support-led home; open Edit for full panel. |
| **Admin → Dashboard** (Sold product coverage) | Short note + client name links to Edit `#client-home-composition`. Coverage KPI is still “sold feeds live”; not-sold Huntress is **not** a cold-cell fail. |
| **Brain** | [UIOverhaul.md](UIOverhaul.md) - value strip rules + product mix table. |

**No staff impersonation / “view as client” in-app.** Live numbers: Integration Health or sign in as a real client user.

**Anti-patterns**

- Treating support-only homes as broken because Threats stopped is missing  
- Inventing threat counts from tickets  
- Telling the client they are “unprotected” when MDR is simply not on the plan  

Entra sync creates new users as `client_requester` only. Sync updates never change `role`, so manually promoted `client_billing_admin` and `client_admin` users are preserved.

## Technician Integration Health (own tab)

**Who:** On IT `super_admin` / `account_manager` only - **Staff Admin → Integration Health** (`/admin/integration-health`).  
**Not** shown on Client Organisation overview / requester portals.

**Nav:** Own sidebar tab under Staff Admin (not buried on the dashboard). Dashboard shows a compact “Refresh pipeline” card linking to the tab. Portal top nav: **Dashboard**, **Reports** (Client Admin), **Services** dropdown (Security / Microsoft 365 / Support & Devices), **Staff Admin** (MSP).

Service: `App\Services\Admin\IntegrationHealthService`  
Controller: `App\Http\Controllers\Admin\IntegrationHealthController`

**Live UI:** Integration Health tab polls `GET /admin/integration-health/live` every **5 seconds** (pauses when the tab is hidden) and replaces the health table + pipeline cards. Layout is mobile-friendly (stacked client/job cards below `md`; table on desktop). Admin shell uses a **sticky** Staff Admin sidebar (`z-30`) so the main column never paints over the nav.

**Refresh timing:** Super Admin **Timing settings** (header) opens a **right-hand drawer** (`fixed` overlay `z-40`, body scroll-locked while open). Account managers can open the form but only Super Admins save. Quiet page title (no white plate heading). Status summary uses a left accent line, not a boxed plate. Cadence lives in DB `settings.freshness.*` only - **never** `.env`.

**What's going on ↔ timing drawer:** The summary always shows the **same** DB values as the drawer (`PortalFreshnessService::configuredTiming()` / snapshot `configured`). Line 1 = current effective target (which mode is active + minutes). Line 2 = Fast / Idle business / Idle outside / Active session / Hours / timezone. Editing the drawer updates line 2 live (marks unsaved); **Save timing** persists and the next poll / redirect drives both lines from DB. Saving clears the freshness snapshot cache.

### Adaptive cadence (all clients)

Service: `App\Services\Portal\PortalFreshnessService`

| Mode | When | Default interval |
|------|------|------------------|
| Hot (`customer_activity`) | Any **client-portal** session (Client Admin / Billing / Requester) with recent activity | `freshness.hot_minutes` = **2.5** |
| Business hours idle | No customer sessions, inside work window | `freshness.work_idle_minutes` = **60** |
| Off-hours idle | No customer sessions, outside work window | `freshness.off_hours_idle_minutes` = **60** |

Also: presence window (`freshness.presence_minutes`, default 15), work start/end (`07:00`-`19:00` exclusive end), timezone (`Europe/London`).  
Derived: **requeue** ≈ `interval × 0.9` (min 0.5m); **soft window** for client-facing soft note ≈ `max(interval+1, interval×1.15)`.

Schedule (`routes/console.php`): every minute `schedule:run`. `portal:prewarm-client-dashboards` **runs on that minute tick** and only queues a feed once that feed is past requeue age. It is not held back until the last sweep is an hour old. `portal:sync-entra-users` (if enabled) still waits for the adaptive interval against its own heartbeat.

**Requires** `SESSION_DRIVER=database` for hot mode (customer presence counts DB sessions).

| Column | Meaning |
|--------|---------|
| SuperOps | Last dashboard cache; **due** / **aging** by adaptive requeue/soft window |
| M365 people / licences | Directory + insights caches; requeue adaptive |
| Entra sync | `clients.entra_synced_at` + SyncEntra job (same adaptive schedule cadence when enabled) |
| Huntress | Security cache when org linked; adaptive requeue |
| Dropsuite | Backup cache when org linked; adaptive requeue |
| Blockers / active | Queued/running/**stuck** (&gt;5m) |
| **Never loaded** (`cold`) | Sold + mapped product with **no successful snapshot yet** - incomplete, not “fine” |

**Cold is a platform warning:** sold feeds with status `cold` raise pipeline `severity_level` **warning**, change the headline away from “All systems refreshing normally”, list per-client notices, amber cell copy, and row highlight. Do **not** treat “other columns Up to date” as all-clear when any entitled feed has never loaded.

Clients never see this page. Also shows queue depth (`jobs` high/default/failed) and oldest pending age.

### Pipeline visibility (technician)

When data looks “stuck”, the live panel answers **why** without SSH:

| Panel | What it shows |
|-------|----------------|
| Prewarm heartbeat | Last run age + **counts from that run only** (SuperOps / other feeds queued then). **Not** current queue depth - workers can be idle while this card still shows the last wave’s numbers |
| Queue workers | pending / reserved / high / default / failed + worker-lag notice if jobs sit ≥90s with nothing reserved |
| Why isn’t it resetting? | Auto notices (orphaned flags cleared, due SuperOps, aging, stuck, last failure text) |
| Jobs table | Live `jobs` rows: class, client id, age seconds, waiting vs reserved, attempts |
| failed_jobs | Last failures with first error line |
| Status **due** | Feed past **adaptive requeue** age but under soft window, and the minute checker has not queued it yet |
| Status **cold** / **Never loaded** | No successful cache for a sold/mapped feed - warning headline + notice (not OK just because SuperOps is green) |

Prewarm writes cache key `portal.prewarm.last_run` every run for the heartbeat.

**Past freshness with an empty queue is a miss, not the idle hour.** The checker runs every minute. A feed is queued once its last success is past requeue (~54m when idle, ~2m when a customer is online). The 60 minute figure is how old data may be before that pull, not how long the scheduler waits after a sweep that skipped the client. Entra user sync still uses the adaptive interval on its own heartbeat. Staff Entra **Sync now** only updates portal users.

Notices use the live requeue age (not a hardcoded 2.5m). A due feed with the checker on time is queued within a minute. Entra user sync still waits on its own interval.

**Severity order (headline):** scheduler dead → **truly stuck schedule locks** (expired mutexes, or long withoutOverlapping **while tick is late** - *not* healthy Laravel withoutOverlapping TTL while cron is fine) → prewarm late / worker lag → cold sold feeds → jobs pending (info) → OK.

**False alarm fixed (2026-08-10):** Integration Health used lock *remaining TTL* as “held for”. Laravel `withoutOverlapping` often sets expiry ~24h ahead, so any active schedule mutex looked “stuck >5m” and drove a critical headline even while prewarm/tick were OK. Detection now only flags **expired** schedule locks, or long TTL **with a late minute tick**.

**False alarm fixed (2026-08-11):** Prewarm card “jobs queued” + “Waiting for ~2.5m prewarm” while idle 60m + empty workers looked like a full outage. Copy fixed; pipeline can still headline OK during the due window.


**Soft-client banner caveat:** SuperOps Organisation page soft wording still uses `SUPEROPS_DASHBOARD_*` config minutes for client-facing “as of …” thresholds; technicians should trust Integration Health for true adaptive requeue.

**Entra sync visibility:** `SyncEntraClientJob::dispatchMarked()` sets `entra_sync.refresh_queued.{id}` **at dispatch time** (not only when the worker starts), so Active/Stuck shows **queued** immediately after Run Sync / Apply SCIM / artisan queue.

**Orphaned “queued”:** health status is not cache-only. If `refresh_queued` is set but there is **no matching row in `jobs`** and the job has not started, the flag is cleared on the next health read (unique-job discard, killed worker, stale cache). Queue pending = 0 with Active/Stuck “queued” was this bug.

Jobs record `*.refresh_started.{id}`, `*.last_result.{id}` (`duration_ms`, `success`, `error`).

### Parallelism (one client must not block all others)

PHP is not multi-threaded inside one worker. Parallelism = **multiple queue workers**:

- Production: **2** `queue:work --queue=high,default` processes (cron dual lines or Supervisor `numprocs=2`) - [Deployment.md](Deployment.md#10-configure-cron)
- Dashboard / M365 directory / insights jobs use **`high`**; Entra sync stays on **`default`**
- M365 directory no longer auto-queues on every stale page view (that re-set “in progress” forever); use prewarm / Refresh now

---

## SuperOps metrics

Service: `App\Services\SuperOps\SuperOpsClientMetricsService`

Cache key: `client:{client_id}:superops-dashboard:v7`

Dashboard payload includes: asset totals with online/offline split, **device insights** (offline 30d, restart-from-uptime, patch, Windows edition, device age, workstation standard), open ticket count with priority breakdown, open-ticket table (top 20), recently closed (top 10), ticket categories, resolution SLA % (calendar month), and ticket logged/closed ranges including 90 days.

Asset list fields: `assetId name status platform lastCommunicatedTime lastReportedTime sysUptime patchStatus purchasedDate warrantyExpiryDate`. Each refresh also calls `getAssetSummary` for up to 12 workstations that are missing or older than 14 days, and stores CPU name plus RAM on `device_hardware`. Windows install date is read from `getAssetSoftwareList` only when purchase date and warranty expiry are both empty. Ticket list also selects leaf `category` (JSON decoded in PHP, same as `requester`) and `updatedTime` for the glance activity sort.

Device age order: recorded purchase date, then warranty expiry minus 3 years (or 1 year if that backdate is still in the future), then Windows install date, then CPU generation. The UI says which source was used. CPU generation and a reimage are indicators, not a factory date.

Workstation standard: Core i5 / Ryzen 5 class (i3, Pentium, Celeron, Ryzen 3 fail; 15.5 GB and above counts as 16 GB) and servers are excluded. Graphics adapters are not in the SuperOps summary, so they are not a pass/fail. Names below the standard are the replacement list.

Restart heuristic: `sysUptime` contains **2+ days**. Device name lists paginate at 5 per page. Offline 30+ days uses last communicated/reported time.

**Patching is staff-only.** Customers do not see the patch card. SuperOps `patchStatus` is often blank, so a customer-facing "unknown" count was misleading. Staff still see fully patched / need patches / not reported.

| Setting | Source | Default |
|---------|--------|---------|
| Adaptive auto-refresh (hot / idle / hours) | **Integration Health UI** (`settings.freshness.*`) | 2.5m / 60m / 60m, 07:00-19:00 UK |
| Cache retention | `SUPEROPS_DASHBOARD_STALE_MINUTES` (env) | 10080 minutes (7 days) |
| Manual refresh cooldown | `SUPEROPS_DASHBOARD_REFRESH_COOLDOWN_SECONDS` (env) | 60 seconds |
| GraphQL page cap | `SUPEROPS_DASHBOARD_MAX_PAGES` (env) | 10 pages × 100 rows |

**Cadence (adaptive, all clients):** **not** in `.env`. Super Admin → **Integration Health → Auto-refresh timing**. Defaults are written to `settings` once via `portal:ensure-freshness-settings` or on first page load (`ensureDefaults()`); existing values are never overwritten.

**Copy - client vs technician**

| Audience | Surface | Tone |
|----------|---------|------|
| **Client Admin** | `/services/support-devices` · **Services → Support & Devices** | SuperOps tickets + devices. Setup needed → “Please contact your account manager to get this sorted.” Huntress/Dropsuite/M365 are **not** on this page. |
| **Requester / Billing** | Same URL | Personal SuperOps tickets only. Device inventory hidden. |
| Technician (`super_admin` / `account_manager`) | **No** shared Support & Devices “view as” session | Staff use **Admin → Clients / Integration Health** + product tools. Per-client home layout: **Edit Client → What the client sees at home**. |
| Technician only | Admin → Integration refresh health | Ages, `OK` / **AGING**, Not sold / Setup needed; queue depths. |

**System health layout** (`shouldShowOverviewTile` + `overviewTileWidthClass`): max **3 tiles per row**, flex + `gap-4`. Row of 1 = full width; 2 = 50/50; 3 = thirds. Orphans: 4→3+1, 5→3+2, 6→3+3, 7→3+3+1.

## Product entitlements (sold services vs licence vendors)

Policy: `App\Services\Portal\ClientProductService`. Storage: `clients.product_entitlements` JSON.

**Two catalog kinds** (modular):

| Kind | Meaning | Keys today | Client Admin tiles |
|------|---------|------------|--------------------|
| `service` | On IT sells this product to the client | `superops`, `m365`, `huntress`, `dropsuite` | Always on System health (upsell if not sold; AM if setup needed; metrics if live) |
| `licence_vendor` | Where they buy Microsoft / cloud **licences** | `pax8` (more vendors later) | Not system-health tiles - staff assignment + Pax8 launch only |

| Key | Label | Mapping fields |
|-----|--------|----------------|
| `superops` | Devices & tickets | `superops_account_id` (+ SSO flag) |
| `m365` | Microsoft 365 | `entra_tenant_id` |
| `huntress` | Security | `huntress_organization_id` |
| `dropsuite` | Backups | `dropsuite_organization_id` |
| `pax8` | Pax8 (licence vendor) | `pax8_company_id` |

Status codes: `not_sold` · `setup_needed` · `live` · `platform_down` · `error`.  
Labels differ by kind (e.g. vendor: “Not assigned” / “Assigned” instead of “Not sold” / “Live”).

**Admin UX:** Clients list columns are **Products** (what we sell: SuperOps, M365, Huntress, Dropsuite), **Licence** (where they buy Microsoft licences; dashed border; Pax8 now), and **GDAP** (tick = in place, including expiring; cross = not set up; ? = not checked). **Colours:** green = live · yellow = needs setup · red = error · grey = not sold. The on-page key uses those words. Client edit = **Portal products** + **Licence vendor**. Form fields in `resources/views/admin/clients/products/_*.blade.php`.

**Adding a future licence vendor:** (1) key in `KEYS`, (2) catalog entry `kind => licence_vendor` with a `list_label`, (3) `isMapped` / `isPlatformReady`, (4) blade `products/_newvendor.blade.php`. The Licence column lists every catalog vendor. No clients-list change is required.

**Single rule:** tiles, gates, prewarm, Integration Health use `isEntitled` / `isMapped` / `shouldRefresh` for **services**. Vendors never prewarm dashboard feeds.

Migration backfill: existing filled IDs → entitled true.

Background refresh: `RefreshSuperOpsDashboardJob` on the **`high`** queue (before Entra/SCIM on `default`). Worker must run `--queue=high,default` - [Deployment.md](Deployment.md#11-run-the-queue-worker).

**Data should exist before anyone opens the page:**

1. Scheduler runs `portal:prewarm-client-dashboards` **every minute**. The command queues a feed only when that feed is cold or past adaptive requeue age. A sweep that runs while a feed is still fresh must not block the next look for an hour.
2. **SuperOps cold + due-for-refresh always queues** when last success age ≥ adaptive requeue minutes (`PortalFreshnessService::effectiveRequeueMinutes()`), even when the jobs table is deep. Clears orphaned `refresh_queued` when no matching `jobs` row. A failed pull sets a backoff of at least 15 minutes (or the current requeue interval, whichever is longer) so a SuperOps outage is not retried every minute.
3. **Shared MSP token isolation:** `SuperOpsApiClient` paces every GraphQL call under `SUPEROPS_API_MAX_REQUESTS_PER_MINUTE` (default 80, under SuperOps' 100/min ceiling) so one client's refresh cannot burn the minute for every other client. Manual **Refresh now** on Support & Devices is **SuperAdmin only** (customers and Account Managers cannot queue it), uses a 5-minute cooldown (`SUPEROPS_DASHBOARD_MANUAL_REFRESH_COOLDOWN_SECONDS`), and is refused when fewer than 15 request slots remain. Customer copy shows **Last updated … · refreshes automatically in the background** (or waiting for first automatic update) - no fake urgency. `RefreshSuperOpsDashboardJob` uses spaced retries (`backoff` 60s / 2m / 5m, up to 4 tries) and **releases** on `rate_limit_exceeded`. Admin → Clients product chips show amber **Refresh delayed** for transient SuperOps failures (`rate_limit`, gateway/timeout/ISE) when a fresh last-good snapshot still exists (not red Error, not green Live).
4. M365 / Huntress / Dropsuite only when cold or past adaptive requeue age, and only when spare queue capacity (&lt; 40 pending).
5. **Save client** queues the first pull for every sold, mapped feed that has no snapshot yet (SuperOps, M365 directory, M365 licences, Huntress, Dropsuite). Microsoft Accept does the same once Graph setup finishes. Later refreshes stay on the adaptive prewarm. **Sync now** still only syncs portal users.
6. Page views **serve cache only** - they do not re-queue every time metrics are past the fresh window.
7. Queue workers: two minute-cron processes with `--max-time=55` (not 300) so workers do not stack; process `high` before `default` - [Deployment.md](Deployment.md#10-configure-cron).

The dashboard uses a wide (`96rem`) layout and compact responsive grids so desktop
and tablet widths show multiple cards per row. The **Microsoft 365 Directory** page
(`microsoft-365/directory.blade.php`, non-admin view) uses the same `96rem` width so
its people/groups tables are not squished. The rest of the portal retains the
standard `64rem` content width via the `content-class` prop default (`max-w-portal`)
on `x-app-layout`.

`portal:prewarm-client-dashboards` prioritises missing SuperOps snapshots for every
active client with a SuperOps Account ID. **Extra Sync (Entra)** is queued by
`portal:sync-entra-users` on the **same adaptive cadence** (when `ENTRA_SYNC_ENABLED`) via
`schedule:run` - separate from SuperOps/M365 prewarm. Production must keep minute
schedule + workers alive (systemd timers + root crontab on app.onit.ltd -
[Deployment.md](Deployment.md#10-configure-cron--systemd-timers)). Multi-day Entra ages
on Integration Health usually mean the minute runner was dead, not Graph API rate limits.

### Open ticket statuses

Verified against live SuperOps status enums (2026-07-15):

`Open`, `In Progress`, `On Hold`, `Pending`, `Reopened`, `Waiting on Client`, `Waiting on Customer`, `Waiting on Vendor`, `Waiting on third party`, `Still Issue`

`Waiting on third party` is someone outside the ticket. It counts as open, and it does not count as waiting on the client.

`Still Issue` means On IT emailed the client and had no reply after 24 hours. It counts as open and as waiting on the client. A later status that still has "Still Issue" in the name (the next chase) is treated the same way.

### Closed ticket statuses

`Closed`, `Closed (no response)`, `Resolved`, `Cancelled`

Closed counts use `resolutionTime`, not `createdTime`. Unknown statuses are excluded from both buckets and logged.

### SuperOps GraphQL request shape

Built from [developer.superops.com/msp](https://developer.superops.com/msp) and live-verified against the On IT tenant (2026-07-15). Auth matches the working Python scripts:

```http
POST https://api.superops.ai/msp
Content-Type: application/json
Authorization: Bearer <SUPEROPS_API_TOKEN>
CustomerSubDomain: onitltd
```

Body: `{ "query": "...", "variables": { "input": { ... } } }`

`ListInfoInput` (docs):

| Field | Type | Use |
|-------|------|-----|
| `page` | Int | 1-based page |
| `pageSize` | Int | page size (dashboard uses 100 for tickets, 1 for asset count) |
| `condition` | RuleConditionInput | `{ "attribute", "operator", "value" }` |
| `sort` | [SortInput] | array of `{ "attribute", "order": "ASC"|"DESC" }` |

Client-scoped filter (works for tickets and assets):

```json
{ "attribute": "client.accountId", "operator": "is", "value": "<clients.superops_account_id>" }
```

`client.name` with operator `is` also works. Do **not** use `field` / `eq`.

Hard SuperOps quirks (live-verified):

1. `getTicketList` must select `ticketId` - otherwise `totalCount` is set but `tickets` is empty.
2. `getAssetList` must select at least one asset field (e.g. `assetId`) - a `listInfo`-only selection returns **Internal Server Error**.
3. Date-range ticket filters are unreliable; the dashboard pages the client’s tickets and computes 7/14/30/all in PHP from `createdTime` / `resolutionTime`.
4. **`requester` and `client` on ticket/user list fields are leaf `JSON`**, not GraphQL objects. Selecting `requester { userId name email }` or `client { accountId }` fails with `SubSelectionNotAllowed` on the whole refresh - Integration Health freezes age on last success while M365 still looks fine. Select the leaf only and decode arrays/JSON strings in PHP (`normalizeJsonObject`). Same for embedded support (`SuperOpsTicketService`) and user link (`SuperOpsUserSyncService`).
5. **`createTicket` is MSP-wide, not per client.** `source` must be a `TicketSource` enum value (`INTEGRATION` for the portal; `PORTAL` is invalid). `requestType` is mandatory here (`Incident` / `SUPEROPS_DEFAULT_REQUEST_TYPE`) even though vendor docs mark it optional. SuperOps often returns HTTP 200 with empty `errors[].message` and the real reason in `extensions.clientError`. Full contract: [SuperOpsIntegration.md](SuperOpsIntegration.md#createticket-contract-all-clients).
6. **`Ticket` has no `description` field.** Selecting `description` on `getTicket` fails GraphQL for every client; the portal then redirects to `/support` with "Ticket not found" even though `getTicketList` still shows the ticket. Opening text is `getTicketConversationList.content`. See [SuperOpsIntegration.md](SuperOpsIntegration.md#ticket-detail-getticket).

Ticket query shape used by the dashboard:

```graphql
query getTicketList($input: ListInfoInput!) {
  getTicketList(input: $input) {
    tickets {
      ticketId displayId subject status priority
      createdTime resolutionTime
      client requester
    }
    listInfo { totalCount hasMore }
  }
}
```

Asset count query shape:

```graphql
query getAssetList($input: ListInfoInput!) {
  getAssetList(input: $input) {
    assets { assetId }
    listInfo { totalCount hasMore }
  }
}
```

If the asset query fails, tickets still cache and assets show as unavailable.

### SuperOps launch

Dashboard action buttons use `GET /integrations/superops/launch` - the same Client SSO entry as the main portal SuperOps tile (`/#/requester/login`). The dashboard is a **high-level snapshot only**; tickets, assets, and full detail live in SuperOps.

## Huntress security metrics

Service: `App\Services\Huntress\HuntressClientMetricsService`

Cache key: `client:{client_id}:huntress-security:v1`

Per-client link: `clients.huntress_organization_id` (Admin → Clients). The Organization ID is the number after `/org/` in the Huntress address bar. Do not paste the Organization Key or the Account Key (those are for the agent installer).

| Setting | Env | Default |
|---------|-----|---------|
| Enabled | `HUNTRESS_ENABLED` | `false` |
| API key | `HUNTRESS_API_KEY` | - |
| API secret | `HUNTRESS_API_SECRET` | - |

**Access is free** for Huntress partner accounts (generate key/secret in portal Account Settings). Auth: HTTP Basic to `https://api.huntress.io/v1`. Docs: [api.huntress.io/docs](https://api.huntress.io/docs).

Refresh: `GET /v1/organizations/{id}` maps:

| Cache field | API sources (first match) |
|-------------|---------------------------|
| `agents_total` | `edr.agents_count`, flat `agents_count` |
| `agents_unresponsive` | `edr.unresponsive_agents_count` |
| `open_incidents` | `open_incident_reports_count` |
| `edr_isolated_agents` | `edr.isolated_agents_count` |
| `itdr_identity_count` | `itdr.billable_identity_count`, then flat `billable_identity_count` |
| `itdr_known` | true only when `itdr` or `billable_identity_count` is present |

ITDR is its own tile on Security. Staff see a selling line only when EDR agents are above zero and the ITDR count is zero. A payload with no ITDR field does not raise that line (the snapshot has not reported it yet). Customers see "not on this plan" in that same case, without the selling wording.

Client Admin tile **Security (Huntress):** active cases hero + resolved count + agents / unresponsive / isolated. Amber when active or isolated &gt; 0. **View cases** opens the org-scoped case list.

### Incident cases (list + detail)

| Route | Who |
|-------|-----|
| `/security/huntress` | Client-facing users of that organisation only (gate `view-huntress-security`) |
| `/security/huntress/cases/{id}` | Same org + visibility rules below |
| `/admin/clients/{client}/security/huntress` | Staff with **view** on that client - full org security dashboard (metrics tiles + all cases). Same entry pattern as **View Microsoft 365 directory** from Admin → Clients → Edit. |
| `/admin/clients/{client}/security/huntress/cases/{id}` | Staff case detail for that client |

Staff open: **Admin → Clients → Edit → Client tools → View Huntress security** (requires numeric org ID + `HUNTRESS_ENABLED`). Optional **Open in Huntress** uses `HUNTRESS_CONSOLE_BASE_URL` + `/org/{id}/command_center`.


| Role | Cases they see |
|------|----------------|
| **Client Admin** | All Huntress cases for their organisation |
| **On IT staff** (SA / AM with client access) | All cases for that client |
| **Requester / Billing Admin** | Only cases linked to **them** (email/name on the report) - not colleagues’ cases |

Service: `App\Services\Huntress\HuntressIncidentService`  
Cache: `client:{id}:huntress-incidents:v1` (refreshed with `RefreshHuntressSecurityJob` / org metrics)

“Linked to them” matches work **email** (or local-part / display name) against subject, summary, body, and extracted emails on the report. Wrong-org IDs return **404**. Regular users cannot refresh the org-wide cache.

Background: `RefreshHuntressSecurityJob` on **`high`** (started/last_result for Integration Health). Tries **4** with backoff **60s / 2m / 5m**; **releases** (does not fail the queue row yet) on Huntress HTTP **502/503/504**, connect timeouts, and `cURL error 28`. Exhausted tries still record `last_result.success=false`; Admin → Clients paints **Refresh delayed** (amber) for `status code 503` and other transient upstream noise when last-good cache can still be served. Prewarm uses adaptive requeue (`PortalFreshnessService`). Smoke: `php artisan portal:probe-security-apis --huntress-org=…` (or `--client=`).

## Microsoft 365 directory (async)

Service: `App\Services\M365\M365DirectoryService`

- Page reads cached snapshot immediately (`m365_directory.client.{id}`).
- Stale (client soft wording) after `ENTRA_DIRECTORY_CACHE_MINUTES` (default **5**); still served up to `ENTRA_DIRECTORY_STALE_MINUTES` (default 1440).
- Prewarm / Integration Health requeue after `ENTRA_DIRECTORY_REFRESH_AFTER_MINUTES` (default **2.5**) with the shared prewarm cadence.
- Background refresh: `RefreshM365DirectoryJob` with lock `m365_directory.refresh.{id}` - queued (not `afterResponse()`). Same queue worker requirement as SuperOps metrics; see [Deployment.md](Deployment.md#11-run-the-queue-worker).
- Client Admin manual refresh: `POST /microsoft-365/directory/refresh` (cooldown `ENTRA_DIRECTORY_REFRESH_COOLDOWN_SECONDS`, default 60).
- Graph refresh reads `assignedLicenses` with the tenant user list and resolves display names with one `/subscribedSkus` request. The eligible-user result carries those SKU names into the directory snapshot, so it does not repeat per-user `licenseDetails` calls.
- **Directory people table** shows marketing licence names via `MicrosoftLicenseSkuNames` (same map as Organisation insights) as wrapping chips - not raw `skuPartNumber` (`O365_BUSINESS_PREMIUM`). Hover still shows the Graph SKU. Names are the Entra display name only; **(User Mailbox)** suffix is SuperOps-only (Type column covers mailbox kind). Phone: people rows as cards.
- **Export (2026-08-24):** Client Admins (org-wide) and staff on the client M365 page can **Download Excel** or **Download CSV**. File order: summary → **Licences** → **Users** (with licence names attached). Excel has sheets `Licences` and `Users`. Routes: `microsoft-365.directory.export?format=xlsx|csv` and `admin.clients.microsoft-365.export`. Service: `M365DirectoryExportService`. Insights cache may include `all_skus` (full inventory) for export; UI still shows top 8.
- Mailbox type detection still reads each user's `mailboxSettings` serially. A future optimisation can use Graph `$batch` in chunks of 20; this remains separate to keep shared-mailbox classification and its per-user error handling unchanged.
- **Live UI (not full-page reload):** directory chrome stays put; only the data panel polls `GET /microsoft-365/directory/live` (or admin `…/microsoft-365/live`) every **5 seconds** while cold or refreshing. Cached tables stay visible during refresh. Large tenants can take several minutes (mailboxSettings per user) - the panel says so; it does not imply an 8-second finish.
- **Client Admin overview** (`/client-admin`): metrics panel polls `GET /client-admin/live` while any refresh is in progress (no full-page reload).
- **Do not** run `php artisan cache:clear` on routine deploys - that wipes `m365_directory.client.{id}` snapshots and forces a cold “Directory synchronising” empty state until Graph rebuild finishes. Prefer `route:clear` / `config:clear` / `view:clear` / `optimize` - [Deployment.md](Deployment.md).
- **Admin Integration Health** (`/admin`): separate live poll every 5s (fragment endpoint).

MSP staff view client directory at `/admin/clients/{client}/microsoft-365` (unchanged).

## Microsoft 365 insights (Client Admin)

Service: `App\Services\M365\M365InsightsService`  
SKU labels / free-seat rules: `App\Services\M365\MicrosoftLicenseSkuNames`

**UI:** Microsoft 365 directory page shows licence utilisation, a list-price investment total, expandable MFA registration, and SharePoint storage. The home tile stays the utilisation summary.

Cache key: `client:{client_id}:m365-insights:v4`. New fields (SharePoint bytes, and the price total which is calculated when the page is read) do not need a new key. A snapshot from before this change has no SharePoint tile until the next insights refresh.

Source: Microsoft Graph `/subscribedSkus` (enabled user SKUs only). Licensed user count reuses `M365DirectorySnapshot` when present, otherwise counts tenants users with assigned licences.

**Licence investment:** `MicrosoftLicenseListPrices` times purchased paid seats by a UK list-price guide (ex VAT, annual commitment, dated `2025-04`). The page says it is not the invoice. Free/trial SKUs are skipped. A paid part number with no guide price is counted as unpriced and left out of the total.

**MFA tile:** registered percent and sample already on the insights payload. The tile expands to registered vs not registered and links to MFA methods.

**SharePoint storage:** `GET /reports/getSharePointSiteUsageDetail(period='D7')`, summed. Soft-fail if Reports.Read.All is missing, same as Secure Score. Also soft-fail on transient Graph gateway errors (HTTP 502/503/504) so licence / Secure Score / MFA insights still store that run; SharePoint tile stays empty until the next successful report. Allocated is the sum of site quotas, not the tenant's purchased pool.

### Seat totals + overall utilisation %

Counts **paid / commercial seats only**. Free / trial detection is heuristic (no need to hard-code every new SKU):

| Rule | Why |
|------|-----|
| Prepaid seats ≥ **10,000** | Free bulk pools (Power Pages maker trial, FLOW_FREE, IW, …) |
| Name contains FREE / TRIAL / VIRAL / PREVIEW / MADEIRA / MAKER / POWERPAGE / … | Microsoft giveaway part numbers |
| Sparse use of a ≥1,000 seat pool (≤2% consumed or ≤5 seats) | Unsold trial capacity disguised as prepaid |
| Exact free list for common SKUs | Fast path |

**Licensed users** count = directory **user mailboxes with licences only** - **does not** include shared mailboxes. UI labels say so.

Free/trial rows still appear in the licence list marked **Free / trial**, but do not affect Seats assigned or Paid utilisation %.

### Dropsuite tile + full backups

Org tile: totals + **succeeded in last 24 hours** + **with issues (open)** - no long mailbox list. **View all online backups** → `/client-admin/backups` (Client Admin) or staff client Dropsuite page (mailboxes / OneDrive / SharePoint tabs, 25/page).

### SKU row display

| Field | What clients see |
|-------|------------------|
| Name | Friendly product name from map (e.g. `SPB` → **Microsoft 365 Business Premium**, `EXCHANGEENTERPRISE` → **Exchange Online (Plan 2)**). Unknown SKUs humanized. |
| Counts | assigned / purchased |
| % | Per-SKU utilisation for paid products; free products show **· Free** instead of a misleading 0% |

Top five list prefers paid SKUs first, then free.

### Settings

| Setting | Env | Default |
|---------|-----|---------|
| Fresh TTL (client soft note) | `M365_INSIGHTS_CACHE_MINUTES` | **5** minutes |
| Prewarm requeue | `M365_INSIGHTS_REFRESH_AFTER_MINUTES` | **2.5** minutes |
| Stale retention | `M365_INSIGHTS_STALE_MINUTES` | 1440 minutes |
| Manual refresh cooldown | `M365_INSIGHTS_REFRESH_COOLDOWN_SECONDS` | 60 seconds |

Background refresh: `RefreshM365InsightsJob` (`ShouldQueue` + `ShouldBeUnique`). Fails keep last cache as stale. Same queue worker as SuperOps (`high,default` preferred). Optional Graph extras soft-miss on transient faults so licence inventory still stores: SharePoint usage **502/503/504** or connect timeout; **secureScores** connect timeout / gateway; MFA registration connect timeout / gateway. Hard failures (e.g. `subscribedSkus` down) still fail the job.

After deploy / mapping change: run `php artisan portal:prewarm-client-dashboards` or client **Refresh now** so v2 caches rebuild.

## Dropsuite / NinjaOne SaaS Backup

Service: `App\Services\Dropsuite\DropsuiteClientMetricsService`  
API client: `DropsuiteApiClient`  
Contract: sub-reseller **REST API for Sub-reseller v1.00** (partner PDF).

Cache key: `client:{client_id}:dropsuite-backup:v2`

Client mapping: `clients.dropsuite_organization_id` (Admin → Clients, or **Admin → Clients → Dropsuite orgs**). Value is the Dropsuite **organization_id** on backed-up accounts (`user.organization_id` in `GET /accounts` / reseller `GET /users`).

**How to get the id:** Dropsuite's UI shows a user id (`360787-12`). That is not this field. Staff import uses reseller `GET /users`, which returns `organization_id` (short number) + `organization_name`. Open **Admin → Clients → Dropsuite orgs** (default filter: everything from Dropsuite), or pick from the list on the Edit Client Dropsuite card. Do not paste the on-screen user id. The line under the table, **Dropsuite sold, not linked**, lists only clients with Dropsuite ticked and no organisation id. Clients who were not sold Dropsuite are not listed and are not in the link menu.

| Setting | Env | Default |
|---------|-----|---------|
| Enabled | `DROPSUITE_ENABLED` | `false` |
| API base URL | `DROPSUITE_API_URL` | `https://dropsuite.uk/api` (UK). US hosts use `https://dropsuite.us/api` |
| Reseller token | `DROPSUITE_RESELLER_TOKEN` | Partner **Reseller Token** (numeric id is normal) |
| Access / auth token | `DROPSUITE_AUTH_TOKEN` | OpenAPI **Admin Token** (list users / resellers) or **User Token** (mailboxes for that user). UI may call these Authentication / Secret - they are not interchangeable blindly |

/** Auth (live UK): X-Reseller-Token = Reseller Token (UUID). X-Access-Token = Authentication Token from API Information (Admin - lists `GET /users`). Per-org mailbox list uses each user’s `authentication_token` as User Token for `GET /accounts`. Secret Token is not used for these GETs. **/

**Primary refresh path:** `GET /users` (Admin Authentication Token) → pick that org’s `authentication_token` → `GET /accounts` as User Token (paginated `result_set`). Fields: `email`, `last_backup`, `current_backup_status`, `errors`, `display_name`, `user.organization_id`. Optional: `GET /onedrives`, then `GET /sharepoints` and `GET /sites`. A 404 on SharePoint or sites is normal for a mailbox-only organisation. Those calls are skipped and are not logged as a failure. Mailbox backups still save.

### Who sees what

| Who | Scope | Dropsuite view |
|-----|-------|----------------|
| **Technician Admin** (`super_admin` / `account_manager`) | All accessible customers | Full org backup health per client: **Staff Admin → Clients → Edit → View Dropsuite backups**, Integration Health Dropsuite column. |
| **Client Admin** (`client_admin`) | **Their customer only** | **Organisation overview → Backups (Dropsuite):** protected count, **succeeded last 24h**, **open issues**, OneDrive/SharePoint counts. Full inventory on **Online backups** (`/client-admin/backups`) with Mailboxes / OneDrive / SharePoint tabs. Same detail on staff View Dropsuite. Never other customers. |
| **Requester / Billing Admin** | Personal only | Same overview page tile **My backup**: last time **their** work-email mailbox was backed up. No colleague list, no org totals. Matched by email on the cached org snapshot. |

Shared rule: `ClientVisibilityService` (same as Huntress / tickets). Technician ≠ Client Admin ≠ requester.

Background: `RefreshDropsuiteBackupJob` on **`high`**, adaptive requeue, Integration Health column. Keep `DROPSUITE_ENABLED=false` until `php artisan portal:probe-security-apis --dropsuite-org=…` succeeds (requires tokens filled **and** `DROPSUITE_ENABLED=true` for `isConfigured()`). Do not commit the partner PDF into git.

### Production enable (ops)

| Ready on prod (2026-08-06) | Status |
|---|---|
| Code | Live - users → per-org accounts path |
| API URL | `https://dropsuite.uk/api` |
| Reseller Token | UUID from API Information (**not** the short numeric reseller id) |
| Authentication Token | Admin token (lists users) |
| `DROPSUITE_ENABLED` | **true** (after successful probe) |
| Sample probe | org `10879` Reid & Rose: 3 mailboxes; org `5979` On IT NFR: 23 mailboxes |
| Client map | Client #1 On IT Technology Partners → `5979` (NFR). **YorPower → `6182`**. Other orgs: Admin → Clients |

**Map only the short numeric `organization_id`.** Dropsuite does not show that number on screen. The id you can see is the user id, shaped like `177210-12` (YorPower) or `360787-12` (Finishing Design Services). Pasting `360787` or `177210-12` never matches and Integration Health stays Never loaded. YorPower's organization id is `6182`. Finishing Design Services is `11223`. Staff page: `/admin/dropsuite-organizations` imports the reseller organisation list, then filter Live portal matches / Unmapped / All. The Users column is the mailbox total from `GET /accounts` for that organisation. `GET /users` is only the reseller login, usually one row per organisation, so it is not the count. Tokens from `GET /users` never appear in the UI.

**Dropsuite organizations seen under On IT reseller (map `dropsuite_organization_id`):**

| organization_id | Name (API) |
|---:|---|
| 5979 | On IT LTD [789e] - NFR |
| 6182 | YorPower |
| 6185 | Stelvio Group |
| 6192 | Forest Care Selection |
| 6494 | Transfer Brand Solutions |
| 6504 | SLS Recruitment |
| 9096 | Urbana Town Planning |
| 10831 | Premier Fleet Solutions |
| 10879 | Reid & Rose Accounting |
| 11223 | Finishing Design Services |
| 12720 | Northern Property Partners |
| 13469 | Schneiderfm.co.uk |
| 14494 | GreenView Project |
| 16030 | Actio Recruitment |
| 16324 | AEDUS |

Secret Token is not required for current GET users/accounts flow.


## Promoting users

On IT staff (`account_manager`, `super_admin`) assign roles in **Admin → Portal Users** (pick the company, then edit the person). Role changes log `user.role_changed` in activity logs with previous and new role.

## Testing safely

PHPUnit mocks Graph, SuperOps, and Huntress - no live API calls. To verify in staging, use a client with `superops_account_id` / `huntress_organization_id` and Entra tenant configured; open `/services/support-devices` as a `client_admin` user.

## Change log

| Date | Change |
|------|--------|
| 2026-12-08 | Transient SuperOps failures with a fresh cache paint Clients chips amber ("Refresh delayed"), not red or green. |
| 2026-12-08 | Shared SuperOps API throttle (80/min default). Support & Devices Refresh now is SuperAdmin-only with 5m cooldown and budget check. Customers see last-updated + automatic refresh copy. Transient SuperOps failures with a fresh cache no longer paint Clients chips red. |
| 2026-12-08 | Customer Support & Devices no longer has Refresh now for Client Admins. SuperOps `rate_limit_exceeded` no longer paints Admin → Clients product chips red. |
| 2026-12-03 | SuperOps dashboard job spaces retries (60s/2m/5m) and releases on `rate_limit_exceeded` instead of failing all attempts at once. M365 SharePoint usage report soft-fails on Graph 502/503/504 so licences / Secure Score / MFA still store. |
| 2026-11-06 | Dropsuite org import: Admin → Clients → Dropsuite orgs pulls GET /users (id + name only), filters to live portal clients, Link maps `dropsuite_organization_id`. Edit Client can pick from the same list. |
| 2026-10-19 | Sold product coverage: Export CSV, account-manager column, and super-admin filter by AM (or no AM). |
| 2026-11-13 | SuperOps `Awaiting Approval` counts as open. A failed device-spec lookup waits an hour before retry, and a rate limit stops that refresh, so Support and Devices is not hammered. |
| 2026-11-13 | Huntress organization id in the setup guide is the number after `/org/`, not the Organization Key or Account Key. |
| 2026-11-13 | Device age and workstation standard on Support and Devices. Patching hidden from customers. Huntress ITDR split. M365 list-price total, MFA tile, SharePoint storage. New starter security groups. |
| 2026-10-14 | A failed SuperOps pull waits at least 15 minutes before the minute checker queues it again. Dropsuite SharePoint and sites 404s are optional and are not logged as failures. |
| 2026-10-09 | SuperOps `Waiting on third party` counts as open (someone outside the ticket). `Still Issue`, and a later status whose name contains Still Issue, count as open and waiting on the client. |
| 2026-10-02 | Product prewarm looks every minute and queues a feed as soon as that feed is past its refresh age. It no longer waits an hour after a sweep that skipped a still-fresh client. |
| 2026-10-02 | Dropsuite organization id is the short number (YorPower 6182, Finishing Design 11223). The website shows the user id, like 360787-12, and that must not be pasted. |
| 2026-10-02 | Save client and Microsoft Accept queue the first pull for every sold feed with no snapshot. The idle hour is only for later refreshes. |
| 2026-09-08 | Client home copy/chrome: quiet feedback strip (not Beta); glance matches On IT shell - [UIOverhaul.md](UIOverhaul.md) |
| 2026-08-24 | M365 Excel/CSV export (licences then users) |
| 2026-08-19 | Restart threshold 2+ days; paginated device names; RAM/disk card still hidden |
| 2026-08-19 | Removed Organisation nav/page. **Services** dropdown: Security, Microsoft 365, Support & Devices. SuperOps tickets/devices on `/services/support-devices` (cache `v5`). Licence utilisation on Microsoft 365 page. |
| 2026-08-13 | IH SuperOps SCIM repair path: 0 templates → Retry Graph setup then Apply (not only repair artisan) |
| 2026-08-13 | Integration Health **SuperOps SCIM** column - Entra export health (Sync 1) beside Devices & tickets; failed counts in KPI + notices |
| 2026-08-10 | Organisation overview layout revolve: dense 4-col grid, glance cards, no full-width empty health tiles |
| 2026-08-10 | Prewarm card UI: “SuperOps N, other feeds M” (not “critical N”) - counts are last-run queue totals |
| 2026-08-10 | Roadmap/PRD rewrite shipped; Admin sold coverage KPI; support SSO-first threads; prewarm cold-optional under queue deep; IH **only** service `cacheKey()` |
| 2026-08-10 | Integration Health read Dropsuite **v2** cache while feed wrote **v3** → false “Never loaded” for live snapshots (YorPower / On IT) |
| 2026-08-07 | M365: licensed users label excludes shared; free/trial SKUs via heuristics (10k pool + name fragments); Dropsuite tile = 24h success/issues + full backups page |
| 2026-08-07 | Dropsuite org mailbox list: **10 per page** (Prev/Next) on every surface using the tile partial |
| 2026-08-07 | Client users: nav **My Systems** (not Organisation); personal live tiles only. Client Admin keeps **Organisation** |
| 2026-08-07 | System health grid: max 3/row (1=full, 2=50/50, orphans 3+1 / 3+2…); Client Admin keeps not-sold upsell tiles; requester live-only |
| 2026-08-07 | Client Admin Dropsuite tile lists **all** protected mailboxes; requester still personal “My backup” only |
| 2026-08-07 | Staff **View Dropsuite backups** on Edit client; Integration Health jobs show client name (fix blank CLIENT from JSON-escaped payloads) |
| 2026-08-07 | Integration Health: **Never loaded** (`cold`) sold feeds raise warning severity/headline/notices + amber UI (no longer hidden under global OK) |
| 2026-08-06 | Dropsuite **live on prod**: UUID Reseller Token + Admin Authentication Token; per-org mailboxes via user tokens from `GET /users`; UK host |
| 2026-08-06 | Prod `main` @ `52bcac9` deployed Dropsuite PDF path; env keys present disabled; wait reseller/access tokens + client org maps before enable |
| 2026-08-06 | Clarify Technician Admin (all customers) vs Client Admin (own customer only) vs requester (personal) - Dropsuite + visibility |
| 2026-08-06 | Dropsuite: PDF `GET /accounts` org filter; Client Admin org-wide backups; requester personal last-backup only |
| 2026-08-06 | Integration Health What's going on summary mirrors Refresh timing drawer values (DB + unsaved live preview) |
| 2026-08-05 | Huntress + Dropsuite: full Client Admin tiles, adaptive requeue, Integration Health, dual Dropsuite auth, `portal:probe-security-apis` |
| 2026-08-05 | Integration Health: adaptive cadence docs complete; sticky nav; timing as side drawer |
| 2026-08-05 | Integration Health: timing settings as side drawer; live metrics are the main page |
| 2026-08-05 | Integration Health UX: collapsible Auto-refresh timing (localStorage), spacing/field widths, mobile stack for clients & jobs |
| 2026-08-05 | Root cause of multi-hour “aging”: stuck `cache_locks` + `onOneServer()` on single Plesk host blocked prewarm; removed it, clear long-lived schedule locks, minute scheduler tick, plain-English Integration Health UI |
| 2026-08-05 | Integration Health own Staff Admin nav tab (`/admin/integration-health`); dashboard only summary card; portal nav Organisation vs Staff Admin |
| 2026-08-05 | Integration Health pipeline panel: prewarm heartbeat, live jobs, flags, DUE status, blocker text |
| 2026-08-05 | Client-friendly vs technician copy on Client Admin + M365 directory; SuperOps requeue at 10m (before 15m client note); Integration Health **aging** past SLA - reduces ~20m lag from 15+5 cadence |
| 2026-08-05 | Technician Integration Health table on Admin Dashboard; dual queue workers; M365 directory/insights on `high`; clear stuck queue flags; no stale page-view auto-queue |
| 2026-08-05 | Auto-reload browser every 8s while M365 directory / Client Admin refresh is in progress |
| 2026-08-05 | M365 utilisation ignores free/bulk SKUs (e.g. FLOW_FREE 1M seats); friendly SKU display names on Client Admin |
| 2026-08-04 | Dashboard metrics pre-stored: cold SuperOps always prewarms (even under deep queue), `high` queue before Entra, page views no longer stampede refresh, 7-day cache retention |
