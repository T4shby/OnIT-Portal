# On IT Portal - Roadmap

Status as of **2026-08-21**. Shipped work is live product; backlog is ordered by real ops value.

## Shipped (do not re-plan as open work)

| Area | What exists |
|------|-------------|
| Auth | Multi-tenant Entra OIDC; pre-provision + optional Entra group sync; **object-id identity** + domain email update |
| Domain / email cutover | Portal + SuperOps email align on Entra Sync - [DomainEmailChange.md](DomainEmailChange.md) |
| Roles | `super_admin`, `account_manager`, `client_admin`, `client_requester`, `client_billing_admin` |
| Portal IA | **Dashboard** home; **Services** dropdown (Security, Microsoft 365, Support & Devices). Organisation page removed |
| SuperOps | Dashboard metrics, ticket list/create, public replies on the ticket and the home activity list. Internal notes, files, and the reply box stay in SuperOps (ADR-022) |
| Huntress | Org security tile + cases; staff board; Integration Health column |
| Dropsuite | Org backup summary (24h success / open issues); full Online backups inventory for Client Admin; IH column |
| M365 | Async directory + licence insights; free/trial SKUs excluded from paid util |
| Product entitlements | Sold vs mapped; tiles / prewarm / IH honour entitlements |
| Technician Integration Health | Live pipeline, cold (Never loaded), stuck/due/aging; adaptive idle vs hot; **reads current feed `cacheKey()` only** |
| Staff Admin dashboard | Clients / users stats (notices tile retired 2026-09-29, F9) + **Sold product coverage** KPI matrix with AM filter and CSV export |
| Onboarding | Technician checklist; GDAP lifecycle built and flag-gated ([Gdap.md](Gdap.md)); Client SSO per customer tenant (not Global SSO experiment) |
| Client home / Reports | Glance + Reports on **`main`**; Last month switches the home and Reports to the stored end-of-month figures - [UIOverhaul.md](UIOverhaul.md) |
| Client portal mobile | Bottom tab nav, slide-up menu, ticket cards, glance scroll strips - [UIOverhaul.md](UIOverhaul.md) |
| Deploy | GitHub → Plesk archive; production branch **`main`** - [Deployment.md](Deployment.md) |

Ops KPI for sold service feeds: **cold cells → 0**. Prewarm still queues **cold optional** feeds when the jobs table is deep (≥40); warm optional refresh is skipped under pressure.

## Near-term backlog (next value)

1. **Passkey / SMS-voice MFA retirement** - per-user methods, SMS risk, campaigns before Feb 2027 - [PasskeyMfaMigration.md](PasskeyMfaMigration.md). **Current NEXT_TASK (Phase 1).**
2. **Mail domains Phase C** - provider / history / CSV / extended DNS - built in repo; deploy when asked - [MailDomainDns.md](MailDomainDns.md).
3. **Pax8 deeper** - billed catalogue / usage beyond SSO launch tile (partner API).
4. **IH push alerts** - Teams/email when severity stays warning/critical - built (`portal:notify-integration-health`); enable in `.env` when webhook ready.
5. **Client-facing branding** - per-tenant logo / colour when multiportal presentation needs it.
6. **Performance budget** - queue round-robin fairness if partner count grows past current prewarm model.
7. **UI pipeline metrics** - activity, MTD threats, last-month compare, Secure Score/MFA soft-fail, sold-coverage CSV/AM filter are shipped. Still open: avg first response, patch posture, restore retention - [UIOverhaul.md](UIOverhaul.md).
8. **Optional SuperOps calendar-month ticket history** - not required for last-month compare; that view uses the nightly snapshots.
9. **GDAP lifecycle** - live as of 2026-11-13 (`552d51f`). Flag and partner tenant are set. Technician group id is still empty, and the On IT Graph permission may still be missing. It audits every portal client, requests missing relationships, assigns the technician group, and blocks Connect until that is active. - [Gdap.md](Gdap.md).

## Later / optional

- **usecure human-risk feed** - Phase 1 skeleton shipped (`USECURE_ENABLED=false`). Next action is vault key + pilot company id, then probe and enable. Steps: [UsecureIntegration.md](UsecureIntegration.md#next-steps).
- PWA install prompt / offline shell (mobile nav shipped 2026-08-18)
- Public API for AM tools
- Marketplace-style third-party tiles
- Self-service user invites (only if product deliberately leaves pre-provision model)

## Explicitly deferred / not planned

| Idea | Why not now |
|------|-------------|
| Reply box, attachments, and internal notes in the portal | Public replies are read-only on the ticket and the home list. Writing, files, and notes stay in SuperOps (ADR-022) |
| Global SuperOps Multitenant SSO experiment | Retired; **Client SSO per customer** only |
| Email-blast “AM reports” as primary surface | Prefer in-app coverage matrix + IH (ADR-023) |
| Hardcoding every free M365 SKU string | Heuristics + paid seat util labels only |

## Doc map

| Want to… | Read |
|----------|------|
| How CA / feeds / IH work | [ClientAdminDashboard.md](ClientAdminDashboard.md) |
| usecure (Phase 1 flagged off) | [UsecureIntegration.md](UsecureIntegration.md) |
| Auth | [Authentication.md](Authentication.md) |
| Support + SuperOps | [SuperOpsIntegration.md](SuperOpsIntegration.md) |
| Requirements / stories | [ProductRequirements.md](ProductRequirements.md) |
| ADRs | [Decisions.md](Decisions.md) |
