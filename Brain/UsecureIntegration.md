# usecure (Human Risk) - integration

**Status (2026-12-10): Phase 1 skeleton shipped on `main`, feature-flagged off.** Partner key + pilot company id still required before any live enablement.

## How optional sold products work

Same model as Huntress / Dropsuite:

| Gate | Field / config |
|------|----------------|
| Sold? | `product_entitlements.usecure.entitled` (Edit Client sold tick) |
| Mapped? | `clients.usecure_company_id` |
| Platform ready? | `USECURE_ENABLED=true` + API URL + API key + `USECURE_SUMMARY_QUERY` |

Non-buyers: no tile data, Integration Health **Not sold**.  
Sold, not mapped: **Setup needed**.  
Sold + mapped, API off: **API disabled** (safe default on production until pilot green).  
Sold + mapped + API on: optional prewarm feed + IH column like Huntress.

v1 is **read-only** and **Client Admin + staff** for the org summary tile. Requesters do not get personal scores yet.

---

## Next steps (human then engineer)

| Step | Who | Done when |
|------|-----|-----------|
| 1 | On IT technician | Logged into **uService**. |
| 2 | On IT technician | **Settings > API** key + region (US / EU / EU Legacy), or Support-issued URL ending in `/graphql`. |
| 3 | On IT technician | One pilot company id copied from the usecure company list (a client that already buys usecure). |
| 4 | On IT technician | Key, URL/region, and pilot company id in the **team password vault only** (not chat, not git). |
| 5 | Engineer | `php artisan portal:probe-usecure` (with vault values in local `.env` only). Paste **field names** into this file; set `USECURE_SUMMARY_QUERY`. Delete any `tmp/` probe leftovers. |
| 6 | On IT technician | Pilot client: sold + `usecure_company_id` mapped. Leave `USECURE_ENABLED=false` until IH shows the cell can load. |
| 7 | On IT technician | Production `.env`: set URL/key/summary query, then `USECURE_ENABLED=true` only after pilot IH is green. Map other buyers the same way. |

Do **not** enable on production before step 7.

---

## Shipped code (Phase 1)

| Piece | Location |
|-------|----------|
| Product key | `ClientProductService::KEY_USECURE` |
| Mapping column | `clients.usecure_company_id` (migration `2026_10_01_090000_…`) |
| Config / env | `config/services.php` → `services.usecure`; `.env.example` stubs |
| API | `App\Services\Usecure\UsecureApiClient` (GraphQL POST, timeout set) |
| Metrics | `UsecureClientMetricsService` + `UsecureClientSummary`; cache `client:{id}:usecure:v1` |
| Job | `RefreshUsecureMetricsJob` on `high` |
| Feed | `UsecureDashboardFeed` (`prewarmPriority=optional`), registered in `AppServiceProvider` |
| Admin UI | `admin/clients/products/_usecure.blade.php` via catalog |
| Client UI | `client-admin/feeds/_usecure.blade.php` |
| Integration Health | `FEED_COLUMNS` + `usecure()` builder |
| Probe | `php artisan portal:probe-usecure` |
| Tests | `tests/Unit/UsecureClientMetricsServiceTest.php`, registry + external-mapping coverage |

**Hard rules still in force:** never hardcode old cache key versions in IH/prewarm; never commit real keys; leave `USECURE_ENABLED=false` until pilot green.

---

## Suggested v1 tile KPIs (confirm against real schema)

Aliases already accepted when present in the GraphQL payload:

- Human risk score (`riskScore` / `risk_score` / `humanRiskScore`)
- Training completion %
- Users overdue training
- Phish fail rate
- Open breach alerts

After probe, paste discovered field names here:

```
(probe pending - vault key required)
```

---

## Getting API access (ops)

- **Junto:** uService → Settings → API → generate key; note region US / EU / EU Legacy.
- **Gradient (older):** contact Support for beta GraphQL key + URL ending `/graphql`.

Store in vault only. Portal calls GraphQL **directly** (no Gradient middleman).

---

## Phase 2+ (later)

- Staff “View usecure” page / console deep link  
- Requester personal training score  
- Risk-spike alerts  

Out of scope for first live enablement: full uService UI, customer self-buy, write-back to usecure.

---

## Related

| Doc | Role |
|-----|------|
| [ClientAdminDashboard.md](ClientAdminDashboard.md) | Feed checklist, IH, prewarm |
| [Deployment.md](Deployment.md) | Env keys |
| [DatabaseSchema.md](DatabaseSchema.md) | `usecure_company_id` |
| [Handover.md](Handover.md) | Waiting on vault key |

---

## Changelog

| Date | Note |
|------|------|
| 2026-12-10 | Phase 1 skeleton wired: entitlements, migration, feed, IH, admin/client UI, probe, tests. Still `USECURE_ENABLED=false` until vault key + pilot. |
| 2026-09-30 | Next steps written: key and one company id first, then a probe, then a flagged pilot. |
| 2026-09-30 | Rechecked public partner docs. API exists. Still no On IT key. |
| 2026-08-10 | Design-only plan. |
