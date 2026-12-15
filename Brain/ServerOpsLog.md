# Server ops log (production)

Running diary of **SSH / Plesk / live-site** work on On IT Portal production. Use this when something breaks after a deploy or server change - newest entries first.

**Host:** `root@159.65.83.156` (typical)  
**Live path:** `/var/www/vhosts/onit.ltd/app.onit.ltd`  
**Bare mirror:** `/var/www/vhosts/onit.ltd/git/laravel_af3fd1`  
**Branch:** `main` only  
**Full recipe:** [Deployment.md](Deployment.md)

Agents must append here whenever they work on the server - see `.cursor/rules/server-ops-log.mdc`.

**Never log secrets** (tokens, passwords, full `.env`).

---

## Entry template

```markdown
### YYYY-MM-DD HH:MM UK - short title

| | |
|---|---|
| Intent | ... |
| Operator | agent / human |
| SHA before -> after | `abc` -> `def` (or n/a) |
| Steps | bullet list of what ran |
| Result | success / partial / failed + evidence |
| Rollback / watch | how to undo; what to verify |
```

---

## Log

### 2026-12-15 ~16:55 UK - Deploy orange activity section label (`f07b108`)

| | |
|---|---|
| Intent | Match “What we have done for you” to orange `glance-label` style used by Your portals / Your services. |
| Operator | agent |
| SHA before -> after | `6faaa8f` -> `f07b108` |
| Steps | Pushed `f07b108`. SSH: bare fetch, archive, view clear, optimize, reload `plesk-php84-fpm`. `/up` 200. |
| Result | Success. Live `.deployed-commit` = `f07b108`. |
| Rollback / watch | Redeploy `6faaa8f`. Hard-refresh dashboard - activity heading should be orange uppercase like Your portals. |

### 2026-12-15 ~16:50 UK - Deploy activity title HTML/email cleanup (`6faaa8f`)

| | |
|---|---|
| Intent | Strip HTML from activity titles; rewrite Huntress ITDR email subjects to short “Security incident on {email}”. |
| Operator | agent |
| SHA before -> after | `00a9c97` -> `6faaa8f` |
| Steps | Pushed `6faaa8f`. SSH: bare fetch, archive, chown, composer (no-op), migrate (no-op), route/config/view clear, PortalLinkSeeder, optimize, reload `plesk-php84-fpm`. `/up` 200. Removed `/tmp/deploy-6faaa8f.sh`. |
| Result | Success. Live `.deployed-commit` = `6faaa8f`. |
| Rollback / watch | Redeploy `00a9c97`. Hard-refresh dashboard activity: first 3R row should read “Security incident on nick.trollope@3r.co.uk”, not the full Huntress email subject. |

### 2026-12-15 ~16:35 UK - Deploy glance width / activity tabs / Services nav (`00a9c97`)

| | |
|---|---|
| Intent | Full-width client home; replace Alpine activity filters with server-rendered + vanilla JS; stop Services dropdown sticking open (`x-if` + `@click.outside`). |
| Operator | agent |
| SHA before -> after | `9383b6d` -> `00a9c97` |
| Steps | Pushed `00a9c97`. SSH: bare fetch `main`, archive, chown, composer (no-op), migrate (no-op), route/config/view clear, PortalLinkSeeder, optimize, chown storage/bootstrap/cache, reload `plesk-php84-fpm`. Verified markers + `/up` 200. Removed `/tmp/deploy-00a9c97.sh`. |
| Result | Success. Live `.deployed-commit` = `00a9c97`. |
| Rollback / watch | Redeploy `9383b6d`. Hard-refresh dashboard: no stuck Services menu; activity Today/Week/Month clickable with rows when cache has events; page uses full main width. |

### 2026-12-15 ~16:15 UK - Deploy SCIM IH “Not checked” fix (`9383b6d`)

| | |
|---|---|
| Intent | Stop Integration Health SuperOps SCIM showing permanent “Not checked” for clients that already Applied SCIM; store Graph health after Apply/repair; cold cells queue warm job → Checking. |
| Operator | agent |
| SHA before -> after | `bbe3295` -> `9383b6d` |
| Steps | Pushed `9383b6d`. SSH: bare fetch `main`, archive, chown, composer (no-op), migrate (no-op), route/config/view clear, PortalLinkSeeder, optimize, chown storage/bootstrap/cache, reload `plesk-php84-fpm`. Verified markers + `/up` 200. Removed `/tmp/deploy-9383b6d.sh`. |
| Result | Success. Live `.deployed-commit` = `9383b6d`. |
| Rollback / watch | Redeploy `bbe3295`. Hard-refresh IH: cold SCIM cells say Checking then fill within ~1m if queue workers are healthy (WORKER LAG on the page will delay that). |

### 2026-12-15 ~16:05 UK - Deploy Portal Users nav rename (`bbe3295`)

| | |
|---|---|
| Intent | Rename Admin **Users** to **Portal Users**; keep that nav active on `/admin/clients/{id}/users` instead of flipping to Clients. |
| Operator | agent |
| SHA before -> after | `480ce51` -> `bbe3295` |
| Steps | Pushed `bbe3295`. SSH: bare fetch `main`, `git archive` into live path, chown, composer (no-op), migrate (no-op), route/config/view clear, PortalLinkSeeder, optimize, chown storage/bootstrap/cache, reload `plesk-php84-fpm`. Verified nav markers + `/up` 200. Removed `/tmp/deploy-bbe3295.sh`. |
| Result | Success. Live `.deployed-commit` = `bbe3295`. |
| Rollback / watch | Redeploy `480ce51`. Hard-refresh Admin: sidebar says Portal Users; open a company user list and confirm Portal Users stays highlighted. |

### 2026-12-15 ~16:00 UK - Deploy glance activity tabs + Cybersecurity Training polish (`480ce51`)

| | |
|---|---|
| Intent | Fix activity Today/This week/This month tabs; roomier 3-col service tiles; rename Human risk to Cybersecurity Training; fill not-sold Add-on tiles with pitch copy. |
| Operator | agent |
| SHA before -> after | `b01681e` -> `480ce51` |
| Steps | Pushed `480ce51`. SSH: bare fetch `main`, `git archive` into live path, chown, composer (no-op), migrate (no-op), route/config/view clear, PortalLinkSeeder, optimize, chown storage/bootstrap/cache, reload `plesk-php84-fpm`. Verified live markers + `/up` 200. Removed `/tmp/deploy-480ce51.sh`. |
| Result | Success. Live `.deployed-commit` = `480ce51`. |
| Rollback / watch | Redeploy `b01681e`. Hard-refresh client home: activity tabs filter calendar ranges; Cybersecurity Training tile; Add-on cards show full pitch text; cards not five-wide squashed. |

### 2026-12-15 ~15:45 UK - Deploy glance layout + SLA pause (`b01681e`)

| | |
|---|---|
| Intent | Ship equal-height multi-column glance, usecure Human risk tile, activity month default, pause under-95% SLA scare. |
| Operator | agent |
| SHA before -> after | `3c29be7` -> `b01681e` (live was behind ops-log-only `3c7ac49`) |
| Steps | Pushed `b01681e`. SSH: bare fetch, archive main, chown, composer, migrate (no-op), route/config/view clear, optimize, chown storage/bootstrap/cache, reload `plesk-php84-fpm`. Verified markers + `/up` 200. Removed `/tmp/deploy-b01681e.sh`. |
| Result | Success. Live `.deployed-commit` = `b01681e`. |
| Rollback / watch | Redeploy `3c29be7`. Hard-refresh client home: no “95% target” copy; Human risk tile present; activity defaults to working month; service cards equal height. |

### 2026-12-15 ~15:35 UK - Probe 3R activity feed (read-only)

| | |
|---|---|
| Intent | Diagnose empty “What we have done for you” for 3R Systems. |
| Operator | agent |
| SHA before -> after | live `3c29be7` (unchanged) |
| Steps | SSH: temporary `/tmp/probe-3r-activity.php` against client 7; deleted after. |
| Result | Feed healthy: 23 events, 16 in working month, 5 in working week, 2 today. Empty UI was range filtering (Today/week), not missing SuperOps data. |
| Rollback / watch | n/a |

### 2026-12-15 ~14:50 UK - Deploy Huntress/M365 hardenings + usecure Phase 1 (`3c29be7`)

| | |
|---|---|
| Intent | Ship transient Huntress/Graph soft-fail hardenings after failed_jobs flush; include usecure Phase 1 skeleton (`USECURE_ENABLED` remains off). |
| Operator | agent |
| SHA before -> after | `0109587` -> `3c29be7` |
| Steps | Pushed `3c29be7`. SSH: bare fetch, `git archive main`, chown, composer install --no-dev, migrate (`usecure_company_id`), route/config/view clear, optimize, chown storage/bootstrap/cache, reload `plesk-php84-fpm`. Verified live code markers + `/up` 200. Removed `/tmp/deploy-3c29be7.sh`. |
| Result | Success. Live `.deployed-commit` = `3c29be7`. `failed_jobs` still 0. Migration applied. |
| Rollback / watch | Redeploy `0109587`. Watch overnight IH Recent Failures for Huntress 503 / Graph secureScores; usecure stays dark until vault key + `USECURE_ENABLED=true`. |

### 2026-12-15 ~14:45 UK - Flush failed_jobs backlog (5291 -> 0)

| | |
|---|---|
| Intent | Clear historic Integration Health Recent Failures after log review; harden Huntress/M365 soft-fail in code (not yet deployed). |
| Operator | agent |
| SHA before -> after | live was `0109587` at flush; hardenings deployed as `3c29be7` after |
| Steps | SSH: `php artisan queue:flush` via `/tmp/flush-failed-jobs.php` (deleted after). Counted before/after. Local code: Huntress job release on 502/503/504/timeout + backoff; Graph `secureScores`/SharePoint/MFA connection timeouts soft-miss; ClientProductService treats `status code 503` as degraded. |
| Result | `failed_jobs` **5291 -> 0**. Queue pending still empty. Hardening tests: Huntress release/backoff, M365 secureScores timeout soft-miss, Huntress 503 amber chip. |
| Rollback / watch | Cannot un-delete failed_jobs rows. After deploy of hardenings, watch overnight Huntress/Graph; IH Recent Failures should stay empty or only hard failures. |

### 2026-12-15 ~14:35 UK - Read-only review of production logs / failed_jobs

| | |
|---|---|
| Intent | Answer "what is failing?" from Integration Health + live logs. |
| Operator | agent |
| SHA before -> after | `0109587` (unchanged; read-only) |
| Steps | SSH `root@159.65.83.156`. Counted `failed_jobs` / `jobs`. Grouped failures by job class, day, and exception signature. Summarised `storage/logs/laravel.log` ERROR/WARNING since 1 Dec and specifically today. Removed `/tmp/review-failures.php`, `/tmp/review-failures-since.php`, `/tmp/review-laravel-log.sh`, `/tmp/review-today-detail.php`. |
| Result | `failed_jobs` = **5291**, queue pending empty, **0 failures today**. Backlog is mostly historic: Dropsuite optional-endpoint 404s (4498, largely 30 Nov-1 Dec before soft-fail hotfix), Huntress API 503/502 burst on **12 Dec ~02:03-02:07 UK** (548), older SuperOps rate-limit/ISE (225), M365 insights SharePoint/timeouts (19). Today log noise is SuperOps per-asset `getAssetSummary` Internal Server Error (soft WARNING, job still completes) plus overnight M365 `secureScores` 30s timeouts for clients 6/7/9/12/19 (logged, not left in `failed_jobs` today). Scheduler/prewarm/workers healthy. |
| Rollback / watch | No change to reverse. Optional cleanup: prune stale `failed_jobs` (especially pre-8 Dec Dropsuite 404 rows). Watch overnight Huntress and Graph `secureScores` if Integration Health Recent Failures grows again. |

### 2026-12-08 ~11:05 UK - Amber Refresh delayed for transient SuperOps blips (`0109587`)

| | |
|---|---|
| Intent | Transient SuperOps failures with fresh cache should show yellow/amber on Admin → Clients, not green Live or red Error. |
| Operator | agent |
| SHA before -> after | `6d1d3bc` -> `0109587` |
| Steps | Added `STATUS_DEGRADED` ("Refresh delayed", amber). SSH: bare fetch, archive, route/config/view clear, optimize, chown, reload `plesk-php84-fpm`. |
| Result | Success. Live `.deployed-commit` = `0109587`. |
| Rollback / watch | Redeploy `6d1d3bc`. Hard-refresh Admin → Clients; hover SuperOps chip title should say Refresh delayed when last pull was rate-limited/gateway noise. |

### 2026-12-08 ~10:55 UK - Deploy SuperOps shared-token isolation hardenings (`6d1d3bc`)

| | |
|---|---|
| Intent | Cover remaining SuperOps coupling: portal-wide GraphQL throttle (80/min), SuperAdmin-only manual refresh with 5m cooldown + budget check, clearer customer last-updated copy, transient failures with fresh cache do not paint Clients chips red. |
| Operator | agent |
| SHA before -> after | `dec3ffb` -> `6d1d3bc` |
| Steps | Pushed `6d1d3bc`. SSH: bare fetch, archive `main`, route/config/view clear, optimize, chown, reload `plesk-php84-fpm`. Verified `api_max_requests_per_minute=80`, `manual_cooldown=300`, slots_remaining=80, Premier Fleet status live/green. Local tests 26/26. |
| Result | Success. Live `.deployed-commit` = `6d1d3bc`. `/up` 200. |
| Rollback / watch | Redeploy `dec3ffb`. Watch morning prewarm for fewer SuperOps rate-limit failures. Hard-refresh Support & Devices as a Client Admin - should show last-updated + automatic copy, no Refresh now. |

### 2026-12-08 ~10:30 UK - Stop customer SuperOps Refresh now cascading red chips (`dec3ffb`)

| | |
|---|---|
| Intent | Premier Fleet customer admin (`adminonit@premierfleetsolutions.com`) clicked Support & Devices Refresh now at ~10:21 while adaptive prewarm was also pulling SuperOps. Shared MSP token hit `rate_limit_exceeded`; Admin → Clients painted multiple SuperOps chips red via `last_result.success=false`. |
| Operator | agent |
| SHA before -> after | `e71c12f` -> `dec3ffb` |
| Steps | Removed customer Refresh now (staff/team only; customers see Updates automatically). `ClientProductService::hasRecentFailure` ignores SuperOps `rate_limit` errors so product chips stay green while last-good cache is served. Tests 11/11. SSH: bare fetch, archive `main`, route/config/view clear, optimize, chown, reload `plesk-php84-fpm`. Verified Premier Fleet + Bray Interiors product status = live/green. |
| Result | Success. Live `.deployed-commit` = `dec3ffb`. `/up` 200. |
| Rollback / watch | Redeploy `e71c12f`. Hard-refresh Admin → Clients. Customer Support & Devices should not show Refresh now. |

### 2026-12-03 ~18:50 UK - Deploy SuperOps rate-limit release + SharePoint 502 soft-fail (`e71c12f`)

| | |
|---|---|
| Intent | Stop SuperOps `rate_limit_exceeded` and Graph SharePoint HTTP 502 from filling `failed_jobs` during prewarm / overnight insights. |
| Operator | agent |
| SHA before -> after | `c2be64c` -> `e71c12f` |
| Steps | Pushed `e71c12f` (job backoff 60s/2m/5m, 4 tries, release on rate limit; SharePoint usage soft-fail on 502/503/504). SSH: vhost fetch, `git archive main`, chown, composer install --no-dev, migrate (no-op), route/config/view clear, PortalLinkSeeder, optimize, chown storage/bootstrap/cache, reload `plesk-php84-fpm`. Smoke-tested job backoff/tries via tinker; `M365InsightsService::refreshAndStore` for Ductec LTD (seats=14, SharePoint used bytes present); `SuperOpsClientMetricsService::refreshAndStore` for Ductec LTD (assets=9, open=2). |
| Result | Success. Live `.deployed-commit` = `e71c12f`. `/up` 200. Local unit tests 16/16 for SuperOps + M365 insights. |
| Rollback / watch | Redeploy `c2be64c`. Watch Integration Health overnight for fewer SuperOps rate-limit and M365 SharePoint 502 failed_jobs rows. |

### 2026-12-01 ~15:40 UK - Fix GDAP dark-theme inputs and Active + extra pending badge (`c2be64c`)

| | |
|---|---|
| Intent | Fix white-on-white inputs on GDAP pages (`portal-input` -> `admin-input`) and keep the green `Active` badge on healthy clients that also have a leftover `approvalPending` request from 16 Nov. |
| Operator | agent |
| SHA before -> after | `a0b55fa` -> `c2be64c` |
| Steps | Updated `GdapRelationshipAssessor` to emit `healthy` before checking leftover `pending` requests; switched GDAP Blade inputs/select to `admin-input` and rendered `+ extra pending` muted beside green `Active`; rebuilt Vite CSS (`app-Bbva1k3i.css`); pushed `c2be64c`. SSH: bare fetch, `git archive main`, removed old `app-CLOXpnRu.css`, chown, route/config/view clear, optimize, chown storage/bootstrap/cache, reload `plesk-php84-fpm`. |
| Result | Success. Live `.deployed-commit` = `c2be64c`. `/up` 200. 18/18 GDAP tests pass. |
| Rollback / watch | Redeploy `a0b55fa` if needed. Hard-refresh `/admin/gdap` and a client GDAP detail page to verify dark inputs and green `Active` badges on `Find`, `MXVI`, `Actio Recruitment`, `Premier Fleet Solutions`, and `Bravado Builders`. |

### 2026-12-01 ~14:52 UK - Update production `GDAP_TECHNICIAN_GROUP_ID` to standard `GDAPEngineers` group

| | |
|---|---|
| Intent | Production `.env` still pointed `GDAP_TECHNICIAN_GROUP_ID` at the older 8-role `GDAPEngineers` group (`3efcf8da-...`), causing all 11 active clients (whose relationships assign the 11-role `GDAPEngineers` group `8c823fa5-37c0-41a6-b488-b83f6b3c568f`) to show as `unassigned`. |
| Operator | agent |
| SHA before -> after | `a0b55fa` (live code unchanged; `.env` update only) |
| Steps | Updated `GDAP_TECHNICIAN_GROUP_ID=8c823fa5-37c0-41a6-b488-b83f6b3c568f` in `/var/www/vhosts/onit.ltd/app.onit.ltd/.env`; ran `config:clear`, `optimize`, chown `storage` + `bootstrap/cache`, `systemctl reload plesk-php84-fpm`, `portal:audit-gdap`, and drained the queue. |
| Result | Success. GDAP portfolio counts updated from `ready=0, unassigned=11` to `ready=11, unassigned=0, approval_pending=3, needs_tenant=1`. |
| Rollback / watch | Restore prior `GDAP_TECHNICIAN_GROUP_ID` (`3efcf8da-c59d-4d29-8c5e-b0d0938fbfe6`) if ever needed. Remaining 3 `approval_pending` clients (`Finishing Design Services`, `Reid & Rose Bookkeeping`, `Bray Interiors`) genuinely have no active GDAP in Partner Center. |

### 2026-12-01 ~13:33 UK - Hotfix Dropsuite 404 optional endpoints + SuperOps per-asset hardware catch (`a0b55fa`)

| | |
|---|---|
| Intent | Stop false failures on Integration Health caused by `39a1e62` turning Dropsuite 404 on optional `sharepoints`/`sites` endpoints and SuperOps per-asset `getAssetSummary` 500s into whole-client job failures. |
| Operator | agent |
| SHA before -> after | `4fb2e1e` -> `a0b55fa` |
| Steps | Updated `DropsuiteClientMetricsService::fetchOptionalResourceRows()` to return `[]` on HTTP 404 only (still throws on 401/403/5xx); restored per-asset `try/catch` + 1h `failed_at` cooldown in `SuperOpsClientMetricsService::collectHardwareSamples()`; updated unit tests (17/17 pass); pushed `a0b55fa`. SSH: vhost fetch, `git archive main`, chown, composer, migrate (no-op), route/config/view clear, PortalLinkSeeder, optimize, chown storage/bootstrap/cache, reload `plesk-php84-fpm`. |
| Result | Success. Live `.deployed-commit` = `a0b55fa`. `/up` 200. Smoke-tested `DropsuiteClientMetricsService::refreshAndStore` (client 17: 24 mailboxes, 0 SharePoint sites, no error) and `SuperOpsClientMetricsService::refreshAndStore` (client 12: completed cleanly without throwing). |
| Rollback / watch | Redeploy `4fb2e1e` if needed. Watch Integration Health over the next 15 minutes as queued Dropsuite and SuperOps jobs clear the earlier action-list errors. |

### 2026-11-30 ~22:28 UK - Deploy fail-fast reliability pass + GDAP management (`4fb2e1e`)

| | |
|---|---|
| Intent | Ship reliability fail-fast pass (`39a1e62`), OnIT - Standard GDAP read-only sync and management UI/jobs (`b734a20`), and rebuilt Vite CSS (`4fb2e1e`). |
| Operator | agent |
| SHA before -> after | `9aeb13e` -> `4fb2e1e` |
| Steps | Pre-flight `.env` key presence check found `ENTRA_SYNC_CLIENT_ID`, `ENTRA_SYNC_CLIENT_SECRET`, `GDAP_CLIENT_ID`, `GDAP_CLIENT_SECRET`, and `HUNTRESS_CONSOLE_BASE_URL` missing (previously relied on silent fallbacks). Backed up `.env` to `/root/onit-portal-env-20261130.bak` (chmod 600) and added those 5 explicit keys (Microsoft app credentials copied in-process; no secrets printed). Rebuilt `public/build` (`app-CLOXpnRu.css`) and pushed `4fb2e1e`. SSH: vhost fetch on bare mirror, `git archive main` into live path, removed stale `app-B074yVdZ.css` and `public/hot`, chown, composer install --no-dev, `migrate --force` (`2026_11_30_120000_create_gdap_relationships_and_audit_logs_tables`), route/config/view clear (no `cache:clear`), `PortalLinkSeeder`, `optimize`, chown storage and bootstrap/cache, `systemctl reload plesk-php84-fpm`. |
| Result | Success. Live `.deployed-commit` = `4fb2e1e`. Migration ran in 360ms. `/up` 200, `/login` 200, `/admin/gdap` 302. `admin/gdap` routes and `portal:audit-gdap` / `portal:poll-gdap-approvals` schedules verified. |
| Rollback / watch | Redeploy `9aeb13e` from bare mirror if needed (new GDAP tables are additive and safe to leave; `.env` backup at `/root/onit-portal-env-20261130.bak`). Verify `/admin/gdap`, client GDAP detail page, and Integration Health after first read-only GDAP refresh. |

### 2026-11-18 ~00:50 UK - Dropsuite orgs defaults to everything

| | |
|---|---|
| Intent | Open Dropsuite organisations on Everything from Dropsuite. |
| Operator | agent |
| SHA before -> after | `47953e7` -> `9aeb13e` |
| Steps | Pushed `9aeb13e`. SSH: vhost fetch, `git archive main` into the live path, chown, composer install --no-dev, migrate --force, route/config/view clear, PortalLinkSeeder, optimize, chown storage and bootstrap/cache, reload plesk-php84-fpm. No cache:clear. |
| Result | Live `.deployed-commit` `9aeb13e`. `/up` 200. |
| Rollback / watch | Redeploy `47953e7`. Hard-refresh Dropsuite orgs with no filter in the address bar. Show should be Everything from Dropsuite. |

### 2026-11-17 ~16:07 UK - Deploy Dropsuite list and mailbox counts

| | |
|---|---|
| Intent | Put the sold-only Dropsuite waiting list and the mailbox user counts on the live site. Earlier SSH attempts failed while the VPN was on. |
| Operator | agent |
| SHA before -> after | `9311374` -> `47953e7` |
| Steps | SSH: vhost fetch, `git archive main` into the live path, chown, composer install --no-dev, migrate --force, route/config/view clear, PortalLinkSeeder, optimize, chown storage and bootstrap/cache, reload plesk-php84-fpm. No cache:clear. |
| Result | Live `.deployed-commit` `47953e7`. `/up` 200. |
| Rollback / watch | Redeploy `9311374`. Hard-refresh Dropsuite orgs. Users should be mailbox totals. The waiting line should only list clients with Dropsuite sold and no organisation id. |

### 2026-11-17 ~16:10 UK - Dropsuite mailbox counts not deployed

| | |
|---|---|
| Intent | Users column should be mailbox totals from GET /accounts, and the earlier sold-only waiting list should go live with it. |
| Operator | agent |
| SHA before -> after | live unchanged. GitHub `main` is `601fdb6`. |
| Steps | Pushed `601fdb6`. SSH to `root@159.65.83.156` port 22 timed out during banner exchange. No fetch, archive, or artisan. |
| Result | Failed. Live Dropsuite orgs page still counts GET /users rows. |
| Rollback / watch | Nothing changed on the server. When SSH works, deploy `601fdb6`. Hard-refresh Dropsuite orgs, or use Refresh from Dropsuite. Users should be mailbox totals, not 1. |

### 2026-11-17 ~15:50 UK - Dropsuite waiting list deploy did not reach the server

| | |
|---|---|
| Intent | Show Dropsuite sold-but-unlinked clients only, in one short line. |
| Operator | agent |
| SHA before -> after | live unchanged. GitHub `main` is `e337b52`. |
| Steps | Pushed `e337b52`. Two SSH attempts to `root@159.65.83.156` port 22 timed out before fetch or archive. No artisan commands ran. |
| Result | Failed. Live site was not updated. |
| Rollback / watch | Nothing to undo on the server. When SSH is back, deploy `e337b52` with the usual archive and post-deploy block. Hard-refresh Dropsuite orgs. Clients without Dropsuite sold should be gone from the waiting list. |

### 2026-11-16 ~14:40 UK - Timing settings no longer stuck open

| | |
|---|---|
| Intent | Integration Health opened with Refresh timing in front of the page, and Close did nothing. |
| Operator | agent |
| SHA before -> after | `f5a1646` -> `9311374` |
| Steps | Pushed `9311374`. SSH: vhost fetch, `git archive main` into the live path, chown, composer install --no-dev, migrate --force, route/config/view clear, PortalLinkSeeder, optimize, chown storage and bootstrap/cache, reload plesk-php84-fpm. No cache:clear. |
| Result | Live `.deployed-commit` `9311374`. `/up` 200. Timing panel is a closed dialog (`id="ih-timing"`). |
| Rollback / watch | Redeploy `f5a1646`. Hard-refresh Integration Health. The page should show the health view. Timing settings opens only from the button. Close, the dimmed area, and Escape dismiss it. |

### 2026-11-16 ~14:15 UK - Clients key wording

| | |
|---|---|
| Intent | Replace the Clients list key. The licence line read like a design note. |
| Operator | agent |
| SHA before -> after | `e915af2` -> `f5a1646` |
| Steps | Pushed `f5a1646`. SSH: vhost fetch, `git archive main` into the live path, chown, composer install --no-dev, migrate --force, route/config/view clear, PortalLinkSeeder, optimize, chown storage and bootstrap/cache, reload plesk-php84-fpm. No cache:clear. |
| Result | Live `.deployed-commit` `f5a1646`. `/up` 200. |
| Rollback / watch | Redeploy `e915af2`. Hard-refresh Admin Clients. The key should say what we sell, where they buy licences, and GDAP in place / not set up / not checked. |

### 2026-11-16 ~14:05 UK - Clients columns and Integration Health speed

| | |
|---|---|
| Intent | Clients list should name SuperOps, M365, Huntress and Dropsuite, keep Licence separate (Pax8 now), and show a GDAP tick, cross, or question mark. Integration Health was waiting on Microsoft before it could render, and opened the timing drawer. |
| Operator | agent |
| SHA before -> after | `8f9d9f7` -> `e915af2` |
| Steps | Pushed `e915af2`. SSH: vhost fetch, `git archive main` into `/var/www/vhosts/onit.ltd/app.onit.ltd`, chown, composer install --no-dev, migrate --force, route/config/view clear, PortalLinkSeeder, optimize, chown storage and bootstrap/cache, reload plesk-php84-fpm. No cache:clear. usecure skeleton left uncommitted. |
| Result | Live `.deployed-commit` `e915af2`. `/up` 200. Clients index has Licence and GDAP columns. Integration Health passes `liveScimHealth: false`. |
| Rollback / watch | Redeploy `8f9d9f7`. Hard-refresh Admin Clients and Integration Health. Clients should show named product pills, a Licence column, and GDAP marks. Integration Health should open on the health view, not the timing drawer. |

### 2026-11-16 ~13:50 UK - Read GDAP client names (no changes)

| | |
|---|---|
| Intent | Name the client with no Microsoft tenant, and the eight waiting on approval. |
| Operator | agent (Cursor) |
| SHA before -> after | n/a (read only) |
| Steps | SSH. Read `gdap_snapshot` status, client id, and name for active clients in `needs_tenant`, `approval_pending`, and `unassigned`. |
| Result | `needs_tenant`: On IT Technology Partners (id 1). `approval_pending`: Actio Recruitment, Bravado Builders, Bray Interiors, Find, Finishing Design Services, MXVI, Premier Fleet Solutions, Reid & Rose Bookkeeping & Accounting. `unassigned`: 3R Systems, Ductec, JustLife, Rayner Smith, Urbana Town Planning, YorPower. |
| Rollback / watch | Nothing to undo. |

### 2026-11-16 ~13:40 UK - Set GDAP technician group and drop a rejected role

| | |
|---|---|
| Intent | Store the technician security group object id Tom supplied, then make Graph create succeed. |
| Operator | agent (Cursor) |
| SHA before -> after | `a2d74bc` -> this commit |
| Steps | Set `GDAP_TECHNICIAN_GROUP_ID` on the server `.env` (security-enabled group, not mail-enabled). `config:clear` and `optimize`. No `cache:clear`. Confirmed the portal token includes `DelegatedAdminRelationship.ReadWrite.All` and relationship list returns 200. Create with all nine standing roles returned 400. Privileged Authentication Administrator alone returned 400. The other eight roles with `P730D` and `P180D` returned 201. Deleted 11 draft probe relationships (status `created`, names `On IT scan *` or `On IT {id} {date}-3`) with `If-Match`. Removed that role from `GdapRoleSet`. |
| Result | Live `.deployed-commit` `8f9d9f7`. `/up` 200. Group id set. Audit: 8 `approval_pending` (created), 6 `unassigned` (group assignment sent), 1 `needs_tenant`, 0 failed. |
| Rollback / watch | Remove `GDAP_TECHNICIAN_GROUP_ID`, `config:clear`, `optimize`. Redeploy the previous SHA to put the rejected role back. Draft probes must stay deleted so the audit does not lock a one-role request. |

### 2026-11-16 ~13:10 UK - Fix Integration Health 500

| | |
|---|---|
| Intent | Integration Health returned 500. The GDAP block used `@php(...)` with `??`, so Blade left that section uncompiled and PHP died on `endif`. |
| Operator | agent (Cursor) |
| SHA before -> after | `92c6b8c` -> `a2d74bc` |
| Steps | Commit `a2d74bc`. Push `main`. SSH bare fetch, `git archive`, composer, migrate (nothing), route/config/view clear, PortalLinkSeeder, optimize, chown storage and bootstrap/cache, reload `plesk-php84-fpm`. No `.env` change. No `cache:clear`. |
| Result | Live `.deployed-commit` `a2d74bc`. `/up` 200. GDAP flag still on. Compiled views rebuilt. |
| Rollback / watch | Redeploy `92c6b8c`. Hard-refresh Admin Integration Health. The GDAP section should list the check-failed clients. |

### 2026-11-16 ~12:55 UK - Read GDAP audit results (no changes)

| | |
|---|---|
| Intent | See whether the 04:40 GDAP job has created relationships, before explaining remaining setup. |
| Operator | agent (Cursor) |
| SHA before -> after | n/a (read only) |
| Steps | SSH. PHP bootstrap on the live app. Counted `gdap_snapshot` status for active clients, distinct error text, `client.gdap_%` activity, queued and failed `AuditGdapRelationshipsJob`. Printed whether the flag and technician group id are set. No writes. |
| Result | Flag on. Technician group id empty. Last check `2026-11-16T04:40:28+00:00`. 14 active clients `error` with `Access to the resource is restricted.` 1 active client `needs_tenant`. No `client.gdap_%` activity. Failed jobs 0, queued 0. No relationships were created. |
| Rollback / watch | Nothing to undo. Next 04:40 will keep failing the same way until the On IT app has `DelegatedAdminRelationship.ReadWrite.All` and service principal `2832473f-ec63-45fb-976f-5d45a7d4bb91`, and until `GDAP_TECHNICIAN_GROUP_ID` is set. |

### 2026-11-13 ~17:00 UK - Fix stuck menus and SuperOps rate-limit loop

| | |
|---|---|
| Intent | Sign out and the Entra Dry run / Sync now buttons were stuck visible with spinners. Production log showed SuperOps `rate_limit_exceeded` and asset-summary errors from retrying failed device lookups. |
| Operator | agent |
| SHA before -> after | `0a85cbc` -> `3c37758` |
| Steps | Read-only tail of `storage/logs/laravel.log` earlier the same afternoon (no cache clear, no live edits). Then push `main`, bare mirror `fetch origin main:main`, `git archive main` into the live tree, `composer install --no-dev`, `migrate --force` (nothing), `route:clear`, `config:clear`, `view:clear`, `PortalLinkSeeder`, `optimize`, chown storage, reload `plesk-php84-fpm`. No `cache:clear`. |
| Result | Live `.deployed-commit` is `3c37758`. `/up` 200. Usecure client still absent. Menu blade on disk contains `x-if="userOpen"`. |
| Rollback / watch | Redeploy `0a85cbc` with the same archive steps. After a hard refresh, Sign out stays closed until the avatar is clicked, and Dry run / Sync now show one label each. SuperOps device lookups that fail wait an hour and stop the rest of that refresh on a rate limit. Microsoft Graph `$batch` timeouts from earlier today (directory and Entra, clients 10 and 12) are separate and were not changed. |

### 2026-11-13 ~15:00 UK - Deploy setup guide corrections

| | |
|---|---|
| Intent | Put the setup-guide corrections on https://app.onit.ltd: create the SuperOps client first, Huntress id is the number after `/org/`, Dropsuite short id is not a UUID, Client Admin role after Sync now, wider guide column. Leave the local usecure skeleton uncommitted. |
| Operator | agent (Cursor) |
| SHA before -> after | `e6e88a1` -> `e79559d` |
| Steps | Push `main`. SSH: bare fetch `origin main:main`, `git archive main`, chown, composer (nothing to install), migrate (nothing), route/config/view clear, PortalLinkSeeder, optimize, chown `storage` and `bootstrap/cache`, reload `plesk-php84-fpm`. Did not `cache:clear`. Did not enable usecure. |
| Result | Guide archive landed `e79559d`. `/up` 200. FPM active. New CSS `public/build/assets/app-DHzgk2-d.css` on disk. This diary row is committed after that archive and then archived itself, so the stamp moves to this docs commit. The guide behaviour stays `e79559d`. |
| Rollback / watch | Redeploy `e6e88a1` the same way, then route/config/view clear and optimize. Hard-refresh Edit Client. Check Add Client (SuperOps first), the Huntress step (number after `/org/`, not the installer key), Dropsuite (short number, not a UUID), and step 10 (set the IT lead to Client Admin). The guide column should be the wide one. |

### 2026-11-13 ~14:40 UK - Deploy colleague services pass

| | |
|---|---|
| Intent | Put the colleague meeting checks on https://app.onit.ltd: ticket timeline, device age and workstation standard, customer patching hidden, licence list-price total, Huntress ITDR, MFA and SharePoint tiles, new-starter security groups. Leave the local usecure skeleton uncommitted. |
| Operator | agent (Cursor) |
| SHA before -> after | `cf16b68` -> `1297822` |
| Steps | Feature commit was already on `origin/main`. A first SSH session was killed before it printed anything (the script never reached the server). Second SSH: bare fetch `origin main:main`, `git archive main` into the live path, chown, composer (nothing to install), migrate (nothing), route/config/view clear, PortalLinkSeeder, optimize, chown `storage` and `bootstrap/cache`, reload `plesk-php84-fpm`. Did not `cache:clear`. Did not enable usecure. Removed `/tmp/deploy-1297822.sh`. The script then exited 127 on a trailing carriage return after `DONE`. |
| Result | Feature archive landed `1297822`. `/up` 200. FPM active. `DeviceEstateAssessor.php` on disk. The on-disk stamp before that archive was `cf16b68` (the GDAP diary commit), not the `552d51f` named in the 11:00 row. This diary row is committed after that archive and then archived itself, so the stamp moves to this docs commit. App behaviour stays the colleague services pass. |
| Rollback / watch | Redeploy `cf16b68` the same way (archive `main` at that SHA, then route/config/view clear and optimize). Hard-refresh. Check Support & Devices (age, workstation standard, patching visible to staff only), a ticket timeline, Microsoft 365 licences / MFA / SharePoint, Security ITDR, and New starter security groups. Device figures stay on the old snapshot until the next SuperOps refresh rebuilds cache key v7. Licence totals are UK list price ex VAT, not the invoice. GPU is not in the SuperOps asset summary, so it is not part of the pass/fail. |

### 2026-11-13 ~11:00 UK - Deploy GDAP lifecycle and turn it on for testing

| | |
|---|---|
| Intent | Ship the GDAP audit so Edit Client and Integration Health can be tested on app.onit.ltd. Leave the local usecure skeleton uncommitted. |
| Operator | agent (Cursor) |
| SHA before -> after | `2c08cd4` -> `552d51f` |
| Steps | Push `main`. SSH: bare fetch `origin main:main`, `git archive main` into the live path, chown, composer (nothing to install), migrate `2026_11_12_120000_add_gdap_snapshot_to_clients`, route/config/view clear, PortalLinkSeeder, optimize, chown `storage` and `bootstrap/cache`, reload `plesk-php84-fpm`. Set `GDAP_ENABLED=true`. `MICROSOFT_TENANT_ID` is not a GUID, so `GDAP_PARTNER_TENANT_ID` was set to the directory that publishes `onit.ltd` OpenID metadata. `GDAP_TECHNICIAN_GROUP_ID` was not present. `config:clear` then `optimize` again so the cached config sees the new keys. Did not run `portal:audit-gdap` and did not `cache:clear`. |
| Result | Live `.deployed-commit` `552d51f`. `/up` 200. FPM active. Route `admin.clients.gdap.refresh` registered. Migration ran. Cached config: enabled, partner tenant, client id, and client secret set. Technician group id empty. |
| Rollback / watch | Redeploy `2c08cd4` and set `GDAP_ENABLED=false`, then `config:clear` and `optimize`. Hard-refresh Edit Client. Check GDAP now calls Microsoft for that one client. The 04:40 job will try every client with a tenant or domain. Assignment cannot finish until `GDAP_TECHNICIAN_GROUP_ID` is the On IT security group object id. If Graph returns a permission error, admin-consent `DelegatedAdminRelationship.ReadWrite.All` in the On IT tenant and provision service principal `2832473f-ec63-45fb-976f-5d45a7d4bb91`. |

### 2026-11-10 ~18:49 UK - Deploy security remediation (ticket authz, Symfony, CSP, CI)

| | |
|---|---|
| Intent | Ship verified security fixes from SECURITY_FINDINGS remediation; exclude local usecure skeleton |
| Operator | agent (Cursor) |
| SHA before -> after | `cd4d7aa` -> `2c08cd4` |
| Steps | Earlier push blocked by SSH timeout (Israel VPN). After VPN off: fetch bare `main` to `2c08cd4`, `git archive`, composer (Symfony HTTP 7.4.23), migrate (nothing), route/config/view clear, PortalLinkSeeder, optimize, reload `plesk-php84-fpm`. Removed leftover `HANDOFF.md` / `docs/*`. Left local usecure uncommitted. |
| Result | Live `.deployed-commit` `2c08cd4`. `/up` 200. FPM active. `SECURITY_FINDINGS.md` on disk. |
| Rollback / watch | Redeploy `cd4d7aa`. Watch login, support ticket show, portal-links admin for AMs. Laravel 11 major upgrade (SEC-001) still deferred pending explicit approval. |

### 2026-11-09 ~14:22 UK - Deploy Dropsuite org import + Defender DKIM auto-read

| | |
|---|---|
| Intent | Staff import Dropsuite organization_id from GET /users (filter to live clients). Auto-read Defender DKIM Enabled/Valid for every accepted domain instead of a per-domain walk. |
| Operator | agent |
| SHA before -> after | `0e02e6b` -> `df43ed0` |
| Steps | Push `main`. SSH: bare fetch `origin main:main`, `git archive main`, composer, migrate (nothing), route/config/view clear, PortalLinkSeeder, optimize. Reloaded `plesk-php84-fpm`. Removed `/tmp/deploy-df43ed0.sh`. Left local usecure skeleton uncommitted. |
| Result | Live `.deployed-commit` `df43ed0`. FPM active. `/up` 200. New routes and `DkimSigningStatusService` on disk. |
| Rollback / watch | Redeploy `0e02e6b`. Hard-refresh Admin → Clients → Dropsuite orgs, and Edit Client Mail domains. DKIM list stays empty until Exchange.ManageAsApp + customer Exchange Administrator on the portal app. Send-test tick still manual. |

### 2026-11-06 ~23:05 UK - Deploy 2-up condensed product cards

| | |
|---|---|
| Intent | Identity and products: SuperOps / M365 / Huntress / Dropsuite as a 2-column condensed grid instead of full-width stacks. |
| Operator | agent |
| SHA before -> after | `970f1a1` -> `b481795` |
| Steps | Push Vite rebuild. SSH: bare fetch, archive, composer, migrate (nothing), route/config/view clear, PortalLinkSeeder, optimize. Restarted `plesk-php84-fpm`. Removed stale CSS hash. |
| Result | Live `.deployed-commit` `b481795`. FPM active. `/up` 200. |
| Rollback / watch | Redeploy `970f1a1`. Hard-refresh Edit Client (Ctrl+F5). |

### 2026-11-06 ~22:50 UK - Deploy email-auth panel collapse + contrast

| | |
|---|---|
| Intent | Collapse huge M365 email-auth box; solid background; readable status colours. |
| Operator | agent |
| SHA before -> after | `4db3e08` -> `bb5d9e4` |
| Steps | Push; bare fetch + archive; composer; migrate (nothing); route/config/view clear; PortalLinkSeeder; optimize. Restarted `plesk-php84-fpm`. |
| Result | Live `.deployed-commit` `bb5d9e4`. FPM active. `/up` 200. |
| Rollback / watch | Redeploy `4db3e08`. Hard-refresh Edit Client Mail domains. |

### 2026-11-06 ~14:10 UK - Deploy M365 DKIM signing onboarding verification

| | |
|---|---|
| Intent | Close Rayner Smith gap: DNS DKIM CNAMEs green while Defender NoDKIMKeys / dkim=none. Require Defender Enabled + test email for M365 step 00. |
| Operator | agent |
| SHA before -> after | `f7e587c` -> `9b528fe` |
| Steps | Push; bare fetch + archive; composer; migrate (nothing); route/config/view clear; PortalLinkSeeder; optimize. Restarted `plesk-php84-fpm`. |
| Result | Live `.deployed-commit` `9b528fe`. FPM active. `/up` 200. MailDnsEmailAuthVerificationTest + ClientMailDomainTest green. |
| Rollback / watch | Redeploy `f7e587c`. Hard-refresh Edit Client → Customer tools → Mail domains. Graph auto-read of dkimSigningConfigs is backlog. |

### 2026-11-04 ~16:40 UK - Deploy Edit Client tools-at-top layout

| | |
|---|---|
| Intent | Move tools + Mail DNS into top **Customer tools and checkers**; collapse Recent DNS / Advanced; fix overflow/squish. |
| Operator | agent |
| SHA before -> after | `314fab8` -> `fd99255` |
| Steps | Push Vite rebuild. SSH: bare fetch, archive, composer, migrate (nothing), route/config/view clear, PortalLinkSeeder, optimize. Restarted `plesk-php84-fpm`. Removed stale CSS hashes. |
| Result | Live `.deployed-commit` `fd99255`. FPM active. `/up` 200. ClientMailDomainTest 8/8. |
| Rollback / watch | Redeploy `314fab8`. Hard-refresh Edit Client (Ctrl+F5). |

### 2026-11-04 ~16:30 UK - Deploy mail DNS MXToolbox UX alignment

| | |
|---|---|
| Intent | Align Mail domains card to onboarding DNS tester: core MX/SPF/DKIM/DMARC primary; advisory + Add domain collapsed. |
| Operator | agent |
| SHA before -> after | `00be430` -> `6ad5034` |
| Steps | Push; bare fetch + archive; composer; migrate (nothing); route/config/view clear; PortalLinkSeeder; optimize. **Restarted** `plesk-php84-fpm` (+ portal timers best-effort). |
| Result | Live `.deployed-commit` `6ad5034`. FPM active. `/up` 200, `/login` 200. ClientMailDomainTest 8/8 local. |
| Rollback / watch | Redeploy `00be430`. Hard-refresh Edit Client Mail domains card. |

### 2026-11-04 ~13:30 UK - Deploy Edit Client guide/form rebalance

| | |
|---|---|
| Intent | Setup guide too narrow after wide-form change; step titles unreadable. Rebalance guide width + collapse chrome. |
| Operator | agent |
| SHA before -> after | `30e2860` -> `6f28b38` |
| Steps | Push Vite rebuild. SSH: bare fetch, archive, composer, migrate (nothing), route/config/view clear, PortalLinkSeeder, optimize. Reloaded PHP-FPM 8.4. Removed stale `app-Cak8oOAo.css`. |
| Result | Live `.deployed-commit` `6f28b38`. Guide ~28-38rem; form grids `max-w-3xl`; how-to / Graph tools behind `<details>`. `/up` 200. |
| Rollback / watch | Redeploy `30e2860`. Hard-refresh Edit Client (Ctrl+F5) for new CSS hash. |

### 2026-11-03 ~16:10 UK - Hotfix dashboard 500 (usecure glance leak)

| | |
|---|---|
| Intent | Live `/dashboard` 500 after MTD deploy - unfinished usecure column referenced `ClientProductService::KEY_USECURE` which was never shipped. |
| Operator | agent |
| SHA before -> after | `c511690` -> `96cf1e3` |
| Steps | Strip usecure glance/staff composition wiring from `ClientHomeOverviewService`. Push; bare fetch + archive; composer/artisan post-deploy; reload PHP-FPM 8.4. Smoke: `forUser(83)` returns 4 columns; tickets closed MTD 0. |
| Result | Live `.deployed-commit` `96cf1e3`. Dashboard overview OK. IH overview still OK (usecure feed stays “not sold” without product key/column). |
| Rollback / watch | Redeploy `c511690` only if needed (that SHA still 500s dashboard). Hard-refresh `/dashboard`. Leave local usecure skeleton uncommitted. |

### 2026-11-03 ~16:05 UK - Deploy glance calendar MTD tickets/SLA

| | |
|---|---|
| Intent | Demo bug: "this month" tickets matched last month because closed count was rolling 30d labeled as MTD. Ship calendar-month SuperOps dashboard v6. |
| Operator | agent |
| SHA before -> after | `ee7456c` -> `447f96e` (live tip then `7ca8c97` docs) |
| Steps | Push `447f96e` (usecure left uncommitted). SSH: bare `fetch origin main:main`, archive, composer, migrate (nothing), route/config/view clear, PortalLinkSeeder, optimize. Reloaded PHP-FPM 8.4. `RefreshSuperOpsDashboardJob::dispatchSync(7)` for 3R. Removed `/tmp/deploy-mtd-glance.sh`. Follow-up: push/deploy `7ca8c97` ServerOpsLog + ColleagueDemo MTD note. |
| Result | Live `.deployed-commit` `7ca8c97`. Feature fix is `447f96e`. `/up` 200. 3R closed: `mtd=0`, `prev_month=14`, rolling `30=14` (explains the old false match). |
| Rollback / watch | Redeploy `ee7456c`. Hard-refresh Client Admin `/dashboard`; other clients cold-miss into v6 on next prewarm/visit. |

### 2026-11-03 ~14:40 UK - Deploy mail DNS Phase C + IH alerts + demo guide

| | |
|---|---|
| Intent | Ship Phase C mail DNS (provider, history, CSV, extended checks), optional IH Teams/email alerts, colleague demo MD. |
| Operator | agent |
| SHA before -> after | `2c8c538` -> `ee7456c` |
| Steps | Push `ee7456c` (usecure left uncommitted). SSH: bare `fetch origin main:main`, archive, composer, **migrate** (`client_domain_dns_checks`), route/config/view clear, PortalLinkSeeder, optimize. Reloaded PHP-FPM 8.4. Removed `/tmp/deploy-phase-c.sh`. |
| Result | Live `.deployed-commit` `ee7456c`. Migration done. Export route + `portal:notify-integration-health` present. `/up` 200, `/login` 200. Alerts remain **off** until `.env` webhook/email enabled. |
| Rollback / watch | Redeploy `2c8c538`. Demo: [ColleagueDemo.md](ColleagueDemo.md). Edit Client mail domains - extended columns + history + CSV. |

### 2026-11-03 ~10:00 UK - Deploy Client Admin MFA + mail DNS pending fix

| | |
|---|---|
| Intent | Ship Client Admin MFA methods page (`/microsoft-365/mfa-methods`) and stop unchecked mail domains painting as red (PENDING + sync DNS on Save/Add/heal). |
| Operator | agent |
| SHA before -> after | `e21c979` -> `2c8c538` |
| Steps | Push `2c8c538` (usecure skeleton left uncommitted). SSH: bare `fetch origin main:main`, `git archive main`, composer, migrate (nothing), route/config/view clear, PortalLinkSeeder, optimize. Reloaded PHP-FPM 8.4. Removed `/tmp/deploy-mfa-client-admin.sh`. |
| Result | Live `.deployed-commit` `2c8c538`. MFA controller + 3 `microsoft-365.mfa-methods*` routes present. `/up` 200, `/login` 200. |
| Rollback / watch | Redeploy `e21c979`. Client Admin: Services → MFA methods. Edit Client mail domains: unchecked = PENDING; Save runs check now. |

### 2026-11-02 ~12:10 UK - Deploy Edit Client wide layout

| | |
|---|---|
| Intent | Fix admin-split so the form uses full width and the setup guide sits on the right (was reversed ~22rem form column). |
| Operator | agent |
| SHA before -> after | `b263c4b` -> `e21c979` |
| Steps | Push `e21c979` (Vite rebuild). SSH: bare fetch, archive, composer, migrate (nothing), route/config/view clear, PortalLinkSeeder, optimize. Reloaded PHP-FPM 8.4. Removed `/tmp/deploy-edit-layout.sh`. |
| Result | Live `.deployed-commit` `e21c979`. New CSS `app-Cak8oOAo.css` present. `/up` 200. |
| Rollback / watch | Redeploy `b263c4b`. Hard-refresh Edit Client - wide identity/products column + sticky Client setup guide on the right. |

### 2026-11-02 ~11:56 UK - Deploy Edit Client mail domain form fix

| | |
|---|---|
| Intent | Fix nested forms so Import / Add domain / Check DNS work; heal primary without DNS row. |
| Operator | agent |
| SHA before -> after | `e301dea` -> `b263c4b` |
| Steps | Push `b263c4b`. SSH: bare fetch, `git archive refs/heads/main`, composer install, migrate (nothing), route/config/view clear, PortalLinkSeeder, optimize. No `cache:clear`. Reloaded `plesk-php84-fpm`. Removed `/tmp/deploy-mail-domains-ux.sh`. |
| Result | Live `.deployed-commit` `b263c4b`. `client-edit-form` present. `/up` 200, `/login` 200. |
| Rollback / watch | Redeploy `e301dea`. Open Edit Client (e.g. 3R) - Save client for main domain; Mail domains card for Import/Add. |

### 2026-11-02 ~11:35 UK - Deploy Staff Admin SCIM speed fix + MFA Phase 1

| | |
|---|---|
| Intent | Fix Staff Admin hang (skip live SCIM Graph on `/admin`); also ship MFA methods inventory already on GitHub. |
| Operator | agent |
| SHA before -> after | `0736e07` -> `e301dea` |
| Steps | Push `e301dea`. SSH: bare fetch (refs/heads/main), `git archive refs/heads/main`, composer install, migrate (nothing), route/config/view clear, PortalLinkSeeder, optimize. No `cache:clear`. Reloaded `plesk-php84-fpm`; restarted `onit-portal-*.timer`. Removed `/tmp/deploy-staff-admin-fix.sh`. |
| Result | Live `.deployed-commit` `e301dea`. MFA controller present. Dashboard uses `liveScimHealth: false`. `/up` 200, `/login` 200. PHP-FPM active; timers listed. **No Docker** on this host - FPM + systemd timers restarted instead. |
| Rollback / watch | Redeploy `0736e07`. Click Staff Admin - should load quickly. Edit Client → MFA methods / passkey readiness → Refresh. |

### 2026-10-27 ~14:50 UK - Deploy mail domains Phase B

| | |
|---|---|
| Intent | Deploy Phase B so Tom can test Import from Microsoft / empty primary seed / IH notices. |
| Operator | agent |
| SHA before -> after | `ca60705` -> `2d34082` |
| Steps | SSH: bare fetch, `git archive refs/heads/main`, composer install, migrate (nothing), route/config/view clear, PortalLinkSeeder, optimize. No `cache:clear`. PHP 8.4. Removed `/tmp/deploy-phase-b.sh`. |
| Result | Live `.deployed-commit` `2d34082`. Phase B service present. Artisan commands registered. `/up` 200, `/login` 200. |
| Rollback / watch | Redeploy `ca60705`. Test Edit Client → Import from Microsoft on a connected tenant. Optional: `portal:sync-entra-mail-domains --empty-primary-only`. |

### 2026-10-26 ~11:35 UK - Fix schedule unit after PHP 8.4 upgrade

| | |
|---|---|
| Intent | `onit-portal-schedule.service` still called removed `/opt/plesk/php/8.3/bin/php` (exit 203). Queue units already on 8.4. Scheduler was failing every minute - prewarm/Entra cadence stalled. |
| Operator | agent |
| SHA before -> after | n/a (host systemd only). App still `f403fcb`. |
| Steps | Confirmed only `/opt/plesk/php/8.4/bin/php` exists. Updated `ExecStart` on `onit-portal-schedule.service` to 8.4. `daemon-reload`. Manual `systemctl start onit-portal-schedule.service` → status 0; ran `portal:prewarm-client-dashboards` + scheduler tick. Root crontab already on 8.4. Updated Brain/Deployment.md paths. |
| Result | Schedule service SUCCESS. Timers still active. |
| Rollback / watch | Revert unit to previous path only if 8.3 is reinstalled. Watch Integration Health scheduler tick age. |

### 2026-10-21 ~16:25 UK - Deploy main (last-month, coverage, mail DNS Phase A, email-align throttle)

| | |
|---|---|
| Intent | Deploy pending `main` after Tom asked to sort log noise items and go live. SuperOps 15m backoff + quiet Dropsuite SharePoint/sites 404s were already on live from 14 Oct. This release adds last-month compare, sold-coverage CSV/AM filter, mail domains Phase A (`migrate`), and once-per-day throttle on SuperOps email-align skip warnings. |
| Operator | agent |
| SHA before -> after | `8d314d8` -> `34e3a88` |
| Steps | `git push origin main` (`34e3a88`). SSH: bare fetch, `git archive refs/heads/main` into live tree, `composer install --no-dev`, `migrate --force` (ran `2026_10_19_120000_add_client_mail_domains`), route/config/view clear, PortalLinkSeeder, optimize. Did **not** `cache:clear`. Removed `/tmp/deploy-main.sh`. |
| Result | Live `.deployed-commit` `34e3a88`. `MailDns` present. `/up` 200, `/login` 200. |
| Rollback / watch | Redeploy `8d314d8`. Watch Integration Health scheduler, Edit Client mail domains, last-month links once snapshots exist. |
| YorPower manual fix | Client **10**. Many SuperOps requesters share the M365 primary. For each address below, keep it on the **correct** person and clear it from the other requester (`from_user_id` wants the address; `holder_user_id` already has it). Seen 2026-10-21 15:16 UTC: `phoebe.slater@yorpower.com`, `stacy.laycock@yorpower.com`, `jack.mcmean@yorpower.com`, `mike.patching@yorpower.com`, `silvia@yorpower.com`, `peter.fort@yorpower.com`, `michaela.johnson@yorpower.com`, `dawn.barlow@yorpower.com`, `mike.patching@glenace.co.uk`, `james.palmer@yorpower.com`, `workshop@yorpower.com`, `harry.brimble@yorpower.com`, `tori.brimble@yorpower.com`, `andrew.lambourne@yorpower.com`, `sales@yorpower.com`, `carrie.lloydstork@generatorwarehouse.co.uk`, `geoff.miles@generatorwarehouse.co.uk`, `maddy.burton@generatorwarehouse.co.uk`, `stacy.laycock@generatorwarehouse.co.uk`, `steve.gill@generatorwarehouse.co.uk`. usecure still off / not deployed. |

### 2026-10-15 00:32 UK - Handover guide

| | |
|---|---|
| Intent | Put Brain/Handover.md on main and on the live tree so a new chat can start from what the app is. |
| Operator | agent |
| SHA before -> after | `96fee47` -> `9023f1d` |
| Steps | Pushed `9023f1d`. Fetched the bare mirror, `git archive main`, migrate (nothing), route/config/view clear, PortalLinkSeeder, optimize. Did not `cache:clear`. Removed `/tmp/deploy-handover.sh`. |
| Result | Live `.deployed-commit` was `9023f1d`. `/up` 200. `Brain/Handover.md` is on the live tree. This diary row is deployed straight after, so the marker may be this commit instead. |
| Rollback / watch | Redeploy `96fee47`. The guide is documentation only. |

### 2026-10-14 14:30 UK - SuperOps backoff and Dropsuite 404 noise

| | |
|---|---|
| Intent | Stop a SuperOps outage from being retried every minute, and stop logging optional Dropsuite SharePoint 404s. |
| Operator | agent |
| SHA before -> after | `5773977` -> `53b1680` |
| Steps | Pushed `53b1680`. Fetched the bare mirror, `git archive main`, migrate (nothing), route/config/view clear, optimize. Did not `cache:clear`. Removed `/tmp/deploy-audit.sh`. |
| Result | Live `.deployed-commit` `53b1680`. `/up` 200. |
| Rollback / watch | Redeploy `5773977`. After the next failed SuperOps pull, Integration Health should wait at least 15 minutes before that client is queued again. |

### 2026-10-14 13:58 UK - Usage and error review

| | |
|---|---|
| Intent | See who has signed in, which errors are still only in the log, and whether the queue is keeping up. |
| Operator | agent |
| SHA before -> after | n/a (read only, live `5773977`) |
| Steps | Counted `user.login`, recent sessions, `failed_jobs`, queue depth, cache size, and prewarm heartbeat. Grouped `laravel.log` errors and warnings since 10 October. Deleted `/tmp/review-usage.php`, `/tmp/review-logs.php`, `/tmp/review-fail.php`, `/tmp/review-more.php`. |
| Result | No login events since 2 October. A 3R Systems client admin session was active at 09:28 UK today. `failed_jobs` 0, queue empty, cache 1.1 MB. SuperOps HTTP failures were 11-12 October only (502 and 401), none on 13-14 October. Dropsuite `sharepoints`/`sites` 404 warnings continue every refresh. YorPower email-align skip is still logging. |
| Rollback / watch | Nothing changed. |

### 2026-10-09 15:25 UK - SuperOps third party and Still Issue

| | |
|---|---|
| Intent | Count `Waiting on third party` as open, and `Still Issue` (plus a later status whose name contains Still Issue) as waiting on the client. |
| Operator | agent |
| SHA before -> after | `56446ad` -> `c7c545d` |
| Steps | Pushed `c7c545d`. Fetched the bare mirror, `git archive main` into the live tree, migrate (nothing), route/config/view clear, optimize. Did not `cache:clear`. Queued a SuperOps refresh for each active mapped client. Removed `/tmp/deploy-status.sh` and `/tmp/queue-superops.php`. |
| Result | Live `.deployed-commit` `c7c545d`. Queued clients 5, 6, 7, 9, 10, 12, 13. |
| Rollback / watch | Redeploy `56446ad`. After the queued jobs finish, open-ticket and waiting-on-you figures include those statuses. |

### 2026-10-09 14:56 UK - Recent production errors

| | |
|---|---|
| Intent | See whether failed jobs or log errors since 1 October had been missed. |
| Operator | agent |
| SHA before -> after | n/a (read only) |
| Steps | Counted `failed_jobs`. Grouped `storage/logs/laravel.log` ERROR and WARNING lines since 1 October. Deleted `/tmp/recent-errors.php`, `/tmp/scan-logs.sh`, `/tmp/parse-log.php`, `/tmp/error-detail.php`. |
| Result | `failed_jobs` is empty. Two SuperOps statuses are logged and then dropped from open and closed counts: `Waiting on third party` (6672 lines) and `Still Issue` (960). YorPower (client 10) email align is skipped on every sync because the target address is already another requester (6008 lines). Five SuperOps `rate_limit_exceeded` errors on 6 October 08:16 UK, none since. Two view permission errors on 2 October during deploy, none since. |
| Rollback / watch | Nothing changed. |

### 2026-10-05 09:45 UK - Check Finishing Design Dropsuite and JustLife SSO

| | |
|---|---|
| Intent | Confirm whether the Dropsuite organization id and JustLife Client SSO wire were already saved, before running either again. |
| Operator | agent |
| SHA before -> after | n/a (read only) |
| Steps | Read client 13 `dropsuite_organization_id` and Dropsuite cache result. Read client 12 SSO checklist flag, IdP cache presence (host and certificate length only), and SSO activity rows. Deleted `/tmp/check-onboarding.php`. |
| Result | Finishing Design organization id is 11223, saved 09:05 UK, Dropsuite pull succeeded 09:17 UK. JustLife Wire succeeded 2026-10-02 14:01 UK: login host set, certificate present. Nothing re-run. |
| Rollback / watch | Nothing changed. |

### 2026-10-02 17:39 UK - Prewarm looks every minute

| | |
|---|---|
| Intent | Finishing Design SuperOps sat past the freshness target because the last sweep had skipped it and the next look was gated for an hour. |
| Operator | agent |
| SHA before -> after | `fa3304e` -> `2e3f4c1` (diary commit follows on `main`) |
| Steps | Pushed `2e3f4c1`. Fetched the bare mirror, `git archive main` into the live tree, migrate (nothing), route/config/view clear, PortalLinkSeeder, optimize. Did not `cache:clear`. Then `portal:prewarm-client-dashboards`. Removed `/tmp/deploy-prewarm.sh`. |
| Result | Live `.deployed-commit` `2e3f4c1`. Prewarm queued 7 SuperOps and 22 other feeds. Client 13 SuperOps `last_refreshed_at` 17:38 UK. Login 200, `/up` 200. |
| Rollback / watch | Redeploy `fa3304e` with the same archive steps. Refresh Integration Health; Finishing Design SuperOps should show Up to date. |

### 2026-10-02 17:20 UK - Finishing Design SuperOps age

| | |
|---|---|
| Intent | Integration Health showed SuperOps Getting old at about 89 minutes while the other Finishing Design feeds were a few minutes old. |
| Operator | agent |
| SHA before -> after | n/a (read only, live `fa3304e`) |
| Steps | Read SuperOps cache time, prewarm heartbeat, and freshness mode for client 13. Deleted `/tmp/fds-superops-age.php`. |
| Result | SuperOps last success 15:59 UK. Last prewarm 16:37 UK queued the never-loaded feeds only; SuperOps was 38 minutes old, under the 54 minute requeue. Next idle prewarm about 17:37 UK. No customer sessions, so cadence is 60 minutes. |
| Rollback / watch | Nothing changed. |

### 2026-10-02 17:15 UK - Dropsuite organization id is not the user id

| | |
|---|---|
| Intent | Help text told staff to copy an organization id from Dropsuite. That number is not on screen. Finishing Design had `360787` saved. |
| Operator | agent |
| SHA before -> after | n/a for the read. Help-text change deployed in the same session. |
| Steps | `GET /users` via the app bootstrap. Printed organization_id, organization_name, and user id only. No tokens. Deleted `/tmp/dropsuite-orgs.php`. |
| Result | Finishing Design organization_id is `11223`. User id is `360787-12`. YorPower organization_id is `6182`, user id `177210-12`. Saved value `360787` is the user id, not the organization id. |
| Rollback / watch | Nothing changed in the client row. Replace `360787` with `11223` on Save. |

### 2026-10-02 16:45 UK - First dashboard pull on client save

| | |
|---|---|
| Intent | Saving a new client only queued SuperOps. Huntress, Dropsuite, and Microsoft 365 waited for the idle hour, which had not come around since Finishing Design was created. |
| Operator | agent |
| SHA before -> after | `2403653` -> `9690b99` |
| Steps | `git push origin main`. Bare mirror fetch `main`. `git archive main` into the live tree. Post-deploy artisan block. Not `cache:clear`. |
| Result | `9690b99` deployed. Login HTTP 200. `/up` HTTP 200. Nothing to migrate. Save client and Microsoft Accept now queue a first pull for every sold feed with no snapshot. |
| Rollback / watch | Redeploy `2403653`. Next new client should leave Never loaded within a minute of Save, not after the idle hour. |

### 2026-10-02 16:40 UK - Prewarm Finishing Design feeds

| | |
|---|---|
| Intent | Finishing Design was sold and mapped, but M365 directory, M365 licences, Huntress, and Dropsuite had never loaded. Last automatic prewarm was 15:41 UK, before the client existed. Idle cadence is 60 minutes while no customer is online. |
| Operator | agent |
| SHA before -> after | n/a (read + `portal:prewarm-client-dashboards`, live `2403653`) |
| Steps | Read client 13 mapping, cache keys, prewarm heartbeat. Then `php artisan portal:prewarm-client-dashboards`. |
| Result | Prewarm queued 6 critical, 23 optional, 4 of those cold. No migrate, no cache:clear. |
| Rollback / watch | Nothing to undo. Integration Health should leave Never loaded once those four jobs finish. |

### 2026-10-02 16:20 UK - Read Finishing Design portal login flags

| | |
|---|---|
| Intent | Check whether Entra sync created sign-in accounts for shared mailboxes on Finishing Design Services. |
| Operator | agent |
| SHA before -> after | n/a (read only, live `2403653`) |
| Steps | One-off PHP under `/tmp` via the app bootstrap. Listed that client's users: identity type, active, portal login. Deleted the script after. |
| Result | 30 users. 24 can sign in. 6 are shared mailboxes with sign-in off. No data changed. |
| Rollback / watch | Nothing to undo. |

### 2026-10-02 14:25 UK - Pax8 company id is the link

| | |
|---|---|
| Intent | JustLife had a Pax8 company id saved and still showed Link needed, because a second portal-access tick was required. A saved company id is the link. |
| Operator | agent |
| SHA before -> after | `a254cc2` -> `ec97548` |
| Steps | `git push origin main`. Bare mirror fetch `main`. `git archive main` into the live tree. Post-deploy artisan block. Not `cache:clear`. |
| Result | `ec97548` deployed. Login HTTP 200. `/up` HTTP 200. Nothing to migrate. Clients with a Pax8 company id show linked without the old access tick. |
| Rollback / watch | Redeploy `a254cc2`. Clients list P badge and the Pax8 product card. Microsoft 365 licences are unchanged. |

### 2026-10-02 14:00 UK - Client SSO wire creates the IDP certificate

| | |
|---|---|
| Intent | JustLife Wire died on HostNameNotOnVerifiedDomain, so SuperOps Step 3 had no IDP login URL or certificate. Ship the v2-token fix. |
| Operator | agent |
| SHA before -> after | `1a6212a` -> `db13c68` |
| Steps | `git push origin main`. Bare mirror fetch `main`. `git archive main` into the live tree. Post-deploy artisan block. Not `cache:clear`. |
| Result | `db13c68` deployed. Login HTTP 200. `/up` HTTP 200. Nothing to migrate. Re-run Wire on JustLife. Do not verify superops.ai. |
| Rollback / watch | Redeploy `1a6212a`. If Wire still returns HostNameNotOnVerifiedDomain, the v2 token patch did not stick. Check `storage/logs/laravel.log` for "Background Apply Client SSO failed". |

### 2026-09-30 20:10 UK - Keep GitHub and live on main only

| | |
|---|---|
| Intent | Docs for the usecure next steps, and remove merged branches so GitHub has `main` only. Live stays on that same `main`. |
| Operator | agent |
| SHA before -> after | `00cd8bf` -> `b88c525` |
| Steps | Confirm `UIOverhaul` and `claude/jolly-hopper-6w33al` are already in `main`. `git push origin main`. Delete those two remote branches and the local `UIOverhaul` branch. Delete the same two refs on the bare mirror. Bare mirror fetch `main`. `git archive main` into the live tree. Post-deploy artisan block. Not `cache:clear`. |
| Result | GitHub branch list is `main` only. Bare mirror heads are `main` only. Plesk repository branch is `main`. `b88c525` deployed. Login HTTP 200. `/up` HTTP 200. |
| Rollback / watch | Redeploy `00cd8bf`. Branches can be recreated from their old SHAs if a name is needed; their commits are already on `main`. |

### 2026-09-30 19:55 UK - Deploy the condensed activity list

| | |
|---|---|
| Intent | The live home still had the long timeline and a services strip that stuck out past the cards. Ship the full-width list (5 rows, up to 10, today / working week / working month). |
| Operator | agent |
| SHA before -> after | `c9dcac2` -> `c18c385` |
| Steps | `git push origin main`. Bare mirror fetch `main`. `git archive main` into `/var/www/vhosts/onit.ltd/app.onit.ltd`. Post-deploy artisan block (migrate, route/config/view clear, PortalLinkSeeder, optimize). Not `cache:clear`. |
| Result | `c18c385` deployed. Login HTTP 200. `/up` HTTP 200. Nothing to migrate. Hard-refresh the customer home. |
| Rollback / watch | Redeploy `c9dcac2`. |

### 2026-09-30 19:35 UK - Deploy the customer activity timeline

| | |
|---|---|
| Intent | Put the customer "what we have done" timeline on GitHub `main` and on the live tree. Each ticket shows its action; Show detail loads public replies. |
| Operator | agent |
| SHA before -> after | `923ff65` -> `86b839d` |
| Steps | `git push origin main`. Bare mirror fetch `main`. `git archive main` into `/var/www/vhosts/onit.ltd/app.onit.ltd`. Post-deploy artisan block (migrate, route/config/view clear, PortalLinkSeeder, optimize). Not `cache:clear`. |
| Result | `86b839d` deployed. Login HTTP 200. `/up` HTTP 200. Nothing to migrate. Ticket detail links wait for the next SuperOps refresh because older cache rows have no `ticketId`. |
| Rollback / watch | Redeploy `923ff65`. Hard-refresh the customer home. If Show detail fails, check `GET /support/{ticketId}/actions` and `storage/logs/laravel.log`. |

### 2026-09-30 18:50 UK - Deploy the sign-in confirmation diary

| | |
|---|---|
| Intent | GitHub and live were still `2cfb6af`. The 29 Sep sign-in confirmation and the 30 Sep usecure API note existed only in the working tree. Put that diary on `main` and on the live tree. |
| Operator | agent |
| SHA before -> after | `2cfb6af` -> `414ef09` |
| Steps | `git push origin main`. Bare mirror fetch. `git archive main` into `/var/www/vhosts/onit.ltd/app.onit.ltd`. Post-deploy artisan block (migrate, route/config/view clear, PortalLinkSeeder, optimize). Not `cache:clear`. |
| Result | `414ef09` deployed. Login HTTP 200. `/up` HTTP 200. Nothing to migrate. Timers `onit-portal-queue`, `onit-portal-queue-b`, and `onit-portal-schedule` fired at 18:50 UK. |
| Rollback / watch | Redeploy `2cfb6af`. |

### 2026-09-29 16:40 UK - Confirm first production Microsoft sign-in after the audit

| | |
|---|---|
| Intent | The audit deploy left one human check: a real Microsoft sign-in, to prove the OAuth state cookie survives the redirect. |
| Operator | Tom signed in. Agent checked the live log and activity table afterwards. |
| SHA before -> after | Live stayed `2cfb6af`. No code change. |
| Steps | SSH `root@159.65.83.156`. Searched `storage/logs/laravel.log` for `Microsoft OAuth state check failed` (0 matches). Queried `activity_logs` for `user.login`. Removed the temporary query script. |
| Result | Sign-in succeeded. Latest `user.login` is id 9234 at 2026-09-29 15:34:50 UTC (16:34 UK). `LOG_LEVEL=warning`, so the info line `Microsoft OAuth callback succeeded` is not written. A failed state check is a warning and would be in the log. It is not. |
| Rollback / watch | None. If a later sign-in fails, the log line is `Microsoft OAuth state check failed` with `reason` `missing_cookie`, `mismatch`, or `expired`. |

### 2026-09-29 14:55 UK - Deploy Claude portal audit (this commit)

| | |
|---|---|
| Intent | GitHub `main` had eight audit passes that were not on the live tree (`7383d00`). Deploy them after the usual production checks in [Deployment.md](Deployment.md) / [Handover.md](Handover.md). |
| Operator | agent |
| SHA before -> after | `7383d00` -> the commit that adds this row |
| Steps | Duplicate external-id check: 0 groups on `superops_account_id`, `huntress_organization_id`, `dropsuite_organization_id`, `pax8_company_id`, `entra_tenant_id`. `MICROSOFT_OAUTH_STATELESS` unset. Retired tables had 3 seed rows each on client On IT Technology Partners (Notice 1-3, sample recommendations, sample opportunities). `git push origin main`. Archive `main` into the live path. Post-deploy artisan block including `migrate --force` (drops those three tables, adds the SuperOps account index). `optimize` caches the new `config/queue.php`. Not `cache:clear`. |
| Result | Live `.deployed-commit` is `2cfb6af`. Login page and `/up` were HTTP 200. The sign-in check was completed later the same day (see the 16:40 UK entry). |
| Rollback / watch | Redeploy `7383d00`. The dropped notice/recommendation/opportunity rows are not restored by rollback (migration `down()` recreates empty tables). |

### 2026-09-29 14:45 UK - CoPilot readiness audit follow-up (same host, not the portal app)

| | |
|---|---|
| Intent | Claude's CoPilot readiness audit left operator steps that need SSH. Close the ones that do not need Entra. |
| Operator | agent |
| SHA before -> after | Portal live stays the commit that adds this row. CoPilot app was already the audit image (container healthy, created 28 Sep). |
| Steps | SSH `root@159.65.83.156`. Confirmed `/api/auth/local` is HTTP 404, `ALLOW_LOCAL_LOGIN` absent, password-free route file absent, `ONIT_ADMIN_TENANT_ID` set. Ended 1 pre-deploy session (`tom.ashby@onit.ltd`, created 28 Sep 13:27 UTC, before the audit container). Installed `/srv/copilot-readiness/bin/backup-copilot.sh` and `copilot-deploy` cron `40 2 * * *`. Ran one backup. Removed the temporary session-query script from the container. |
| Result | Health HTTP 200. Daily backup cron in place. One fresh database backup and uploads archive in `/srv/copilot-readiness/backups`. |
| Rollback / watch | Remove the cron line and `backup-copilot.sh` to stop daily backups. Tom must sign in again at `https://copilotready.onit.ltd`. Still to do by hand: rotate both Microsoft app secrets in Entra and save them on `/microsoft`. Do not remove `tye@onit.ltd` or `viewing@onit-ai-training-internal.local` without checking. |

### 2026-09-28 14:35 UK - Align live Plesk tree with GitHub main

| | |
|---|---|
| Intent | Live and bare mirror were still `388a809` while GitHub `main` was `6c9036f` (ops diary only). Bring them to the same commit, including this row. |
| Operator | agent |
| SHA before -> after | `388a809` -> the commit that adds this row |
| Steps | `git push origin main`. SSH fetch bare `/var/www/vhosts/onit.ltd/git/laravel_af3fd1`. `git archive main` into `/var/www/vhosts/onit.ltd/app.onit.ltd`. Post-deploy: composer install --no-dev, migrate, route/config/view clear, PortalLinkSeeder, optimize. Not `cache:clear`. `rm -f public/hot`. chown storage. Remove `/tmp` deploy script. |
| Result | Deploy this commit so live `.deployed-commit` matches GitHub `main`. Code behaviour stays the 8 Sep activity-feed and ticket-show fix; the gap was the ops diary only. |
| Rollback / watch | Redeploy `388a809`. App behaviour is the 8 Sep activity-feed and ticket-show fix; this alignment is docs plus that code. Hard-refresh Dashboard. |

### 2026-09-08 14:40 UK - Deploy activity feed + ticket-show 403 fix (388a809)

| | |
|---|---|
| Intent | Ship readable Dashboard activity copy/badges and stop 403 on ticket confirmation after SuperOps create |
| Operator | agent |
| SHA before -> after | `ec5b4f1` -> `388a809` |
| Steps | Commit and `git push origin main` (`388a809`). SSH: fetch Plesk bare `laravel_af3fd1`; `git archive main` into `/var/www/vhosts/onit.ltd/app.onit.ltd`; composer/artisan post-deploy (migrate none, route/config/view clear, PortalLinkSeeder, optimize, not `cache:clear`); `rm public/hot`; chown storage. Removed `/tmp/deploy-prod.sh` after. First archive attempt used `origin/main` (bare repo has `main` only) and failed before extract. |
| Result | Success. Live `.deployed-commit` = `388a809`. Live Blade has `glance-activity-badge`; `userCanViewTicket` present. Login HTTP 200. |
| Rollback / watch | Redeploy `ec5b4f1`. Hard-refresh Dashboard activity; log a ticket and confirm `/support/{id}` is not 403. |

### 2026-09-08 - Deploy instant filter chips (ec5b4f1)

| | |
|---|---|
| Intent | Stop M365/Huntress filter chips taking seconds (full reload / Alpine x-show on every row) |
| Operator | agent |
| SHA before -> after | `7b1685b` -> `ec5b4f1` |
| Steps | Push `origin/main` (includes rebuilt `public/build` CSS). Archive deploy; artisan post-deploy; `rm public/hot`. Confirmed live Blade has `huntress-cases` and built CSS has `m365-dir`. |
| Result | Success. Live `.deployed-commit` = `ec5b4f1`. |
| Rollback / watch | Redeploy `7b1685b`. Hard-refresh Microsoft 365 (People/Users/Shared) and Security (All/Active/Resolved) - chips should switch instantly. |

### 2026-09-08 - Deploy client voice pass (06cb9a9)

| | |
|---|---|
| Intent | Ship client-facing copy and glance chrome to production |
| Operator | agent |
| SHA before -> after | `8fa5d7a` -> `06cb9a9` |
| Steps | Push `origin/main`. `git fetch` + `git archive` into `/var/www/vhosts/onit.ltd/app.onit.ltd`; composer/artisan post-deploy. SSH: live layout has "Something look off?", no Beta warning; glance heading "at a glance"; login HTTP 200. Removed `/tmp` deploy/verify scripts. |
| Result | Success. Live `.deployed-commit` = `06cb9a9`. |
| Rollback / watch | Redeploy `8fa5d7a`. Hard-refresh Dashboard as a client user: no Beta strip, Checking empty states, tickets say full service desk. |

### 2026-09-07 - Deploy activity-log docs alignment (f44ca36)

| | |
|---|---|
| Intent | Put retention/IP Brain docs on GitHub and live; confirm prune works |
| Operator | agent |
| SHA before -> after | `6648d95` -> `f44ca36` |
| Steps | Commit Brain (schema, ADR-010, Architecture, Authentication, Deployment, README, prior 6648d95 ops row). Push `origin/main`. `git fetch` + `git archive` into live; composer/artisan post-deploy. SSH verify: schedule prune 03:20 UTC, `model:prune --pretend` (0 rows), table count 6029, login HTTP 200, `/admin/activity-logs` 302 to login. Removed `/tmp` deploy/verify scripts. |
| Result | Success. Live `.deployed-commit` = `f44ca36`. `APP_TIMEZONE=UTC`. `ACTIVITY_LOG_RETAIN_DAYS` unset (default 90). Next prune due ~10 hours. No rows older than 90 days yet. |
| Rollback / watch | Redeploy `6648d95`. Admin Activity Logs still lists recent actions. First real deletes after 16 Sep 2026. |

### 2026-09-07 - Deploy ServerOpsLog SHA 6648d95

| | |
|---|---|
| Intent | Align live tree with GitHub `main` after ops-log commit |
| Operator | agent |
| SHA before -> after | `a468ca9` -> `6648d95` |
| Steps | `git fetch` on bare mirror; `git archive` into `/var/www/vhosts/onit.ltd/app.onit.ltd`; composer install --no-dev; artisan migrate (none), route/config/view clear, PortalLinkSeeder, optimize; chown storage. Removed `/tmp/deploy-prod.sh` after. |
| Result | Success. Live `.deployed-commit` = `6648d95`. Docs-only vs previous live SHA (activity-log prune already live at `a468ca9`). |
| Rollback / watch | Redeploy `a468ca9`. App behaviour unchanged. |

### 2026-09-07 - Deploy activity log 90-day prune (a468ca9)

| | |
|---|---|
| Intent | Stop unbounded activity_logs growth; keep real client IPs (do not drop 127.0.0.1) |
| Operator | agent |
| SHA before -> after | `66b0942` -> `a468ca9` |
| Steps | `git fetch` on bare mirror; `git archive` into `/var/www/vhosts/onit.ltd/app.onit.ltd`; composer install --no-dev; artisan migrate (none), route/config/view clear, PortalLinkSeeder, optimize; chown storage. Confirmed crontab already runs `schedule:run` every minute. Nightly `model:prune` ActivityLog at 03:20. Removed `/tmp/deploy-prod.sh` after. |
| Result | Success. Live `.deployed-commit` = `a468ca9`. Nothing to migrate. Schedule line present in `routes/console.php`. Existing ~6k rows stay until they age past 90 days (oldest currently 2026-06-16). |
| Rollback / watch | Redeploy `66b0942`. Check Admin Activity Logs still lists recent logins. After 03:20, `storage/logs/scheduler.log` should mention prune when due. Table was ~2.2 MB; watch if it climbs into tens of MB. |

### 2026-09-07 - Check activity_logs size (retention, not skip localhost)

| | |
|---|---|
| Intent | See if Admin Activity Logs is filling disk; whether localhost rows are junk |
| Operator | agent |
| SHA before -> after | n/a (read-only probe) |
| Steps | SSH: one-off PHP under `/tmp` - `SHOW TABLE STATUS` + count localhost IPs; deleted probe after |
| Result | ~6029 rows, **~2.2 MB** data+index. Oldest 2026-06-16. **5767 rows IP 127.0.0.1 / ::1** (real user actions behind nginx, not local junk). Skipping localhost would drop most of the audit trail. |
| Rollback / watch | None |

### 2026-09-04 - One-off 3R SAM discovery export (not a portal feature)

| | |
|---|---|
| Intent | Gather SuperOps per-device software inventory + M365 licences + Huntress agents for 3R Systems SAM research; deliver under local `3R task/` folder |
| Operator | agent |
| SHA before -> after | n/a (no app deploy) |
| Steps | SSH: run throwaway PHP under `/tmp` against live Laravel (list assets, `getAssetSoftwareList` per asset, M365 directory/insights, Huntress agents); tar to `/tmp/3r-sam-export.tgz`; scp to laptop; delete `/tmp` probes and server export; build markdown locally |
| Result | Success. 23 devices, ~6949 software rows, 57 M365 people, 22 Huntress agents. Output only on laptop in `3R task/` (gitignored). |
| Rollback / watch | None. Do not leave probes on production. Client data must not be committed. |

### 2026-08-24 - SuperOps ticket body HTML formatting

| | |
|---|---|
| Intent | MSP-wide: SuperOps collapses plain newlines in ticket HTML; new starter looked like one blob. Send HTML lists / br; never Name <email>. |
| Operator | agent |
| SHA before -> after | `2f8cc03` -> `9586fe0` |
| Steps | NewStarterTicketService HTML body; createTicket nl2br for plain tickets; portal show sanitizes HTML; tests; Brain; `git fetch` + `git archive main`; artisan migrate/route/config/view clear, PortalLinkSeeder, optimize. No live ticket probes. |
| Result | Success. Live `.deployed-commit` = `9586fe0`. Existing SuperOps conversations unchanged. |
| Rollback / watch | Redeploy `2f8cc03`; submit a new starter to see the list layout |

### 2026-08-24 - Fix getTicket show (Ticket has no description)

| | |
|---|---|
| Intent | MSP-wide: create succeeds then `/support/{id}` flashes Ticket not found because getTicket selected a non-existent `description` field |
| Operator | agent |
| SHA before -> after | `12826b0` -> `cc77355` |
| Steps | Stop selecting `description` on getTicket; load opening text from getTicketConversationList; log show failures; Http::fake tests; Brain; `git fetch` + `git archive main`; artisan migrate/route/config/view clear, PortalLinkSeeder, optimize. No live named-client probes. |
| Result | Success. Live `.deployed-commit` = `cc77355`. |
| Rollback / watch | Redeploy `12826b0`; open any ticket from Support list or after New starter |

### 2026-08-24 - Document MSP-wide createTicket + GraphQL clientError handling

| | |
|---|---|
| Intent | Treat portal ticket create as one MSP contract for every client (not a named-customer fix); document the SuperOps validation failures; surface `extensions.clientError` in the GraphQL client |
| Operator | agent |
| SHA before -> after | `e03e4c4` -> `cda3ec1` |
| Steps | Http::fake tests only (no live ticket create); SuperOpsApiClient treats `extensions.clientError` as failure; createTicket throws if no ticketId; Brain createTicket contract; `git fetch` + `git archive main` into live path; artisan migrate/route/config/view clear, PortalLinkSeeder, optimize |
| Result | Success. Live `.deployed-commit` = `cda3ec1`. Verified live files contain `requestType` + `collectClientErrors`. |
| Rollback / watch | Redeploy `e03e4c4`; any client Log a ticket / New starter; Laravel log should include SuperOps `clientError` if SuperOps rejects a field |

### 2026-08-24 - Fix SuperOps createTicket requestType (new starter)

| | |
|---|---|
| Intent | Unblock portal createTicket for **all** SuperOps-linked clients (`requestType` mandatory on this MSP) |
| Operator | agent |
| SHA before -> after | `9ce9a4c` -> `45bcfe7` (docs SHA `e03e4c4`) |
| Steps | Diagnostic GraphQL probe (one linked account, then deleted from `/tmp`); add `requestType` to shared `createTicket`; `SUPEROPS_DEFAULT_REQUEST_TYPE`; Brain; push + archive deploy. Do **not** keep customer-specific payload. |
| Result | Success. Live `.deployed-commit` reached `e03e4c4`. Probe tickets 13757/13758 were API checks only - close in SuperOps if unwanted. |
| Rollback / watch | Any client New starter / Log a ticket; see createTicket contract in SuperOpsIntegration.md |

### 2026-08-24 - Fix SuperOps ticket create source for new starter

| | |
|---|---|
| Intent | Unblock New starter / Log a ticket - SuperOps rejected source PORTAL |
| Operator | agent |
| SHA before -> after | `82c926a` -> `9ce9a4c` |
| Steps | Change createTicket source to INTEGRATION + subSource On IT Portal; log failures; push + deploy; live probe |
| Result | Partial: PORTAL fixed, but create still failed - MSP requires requestType (see next entry) |
| Rollback / watch | See requestType fix entry |

### 2026-08-24 - Widen Contact Support on desktop

| | |
|---|---|
| Intent | Use the extra browser width so Contact Support is not a narrow 64rem column |
| Operator | agent |
| SHA before -> after | `4f78627` -> `0cb5641` |
| Steps | Hub/new-starter/ticket pages + header/footer to `max-w-[96rem]`; push + archive deploy |
| Result | Success. Live `.deployed-commit` = `0cb5641`. Contact Support uses same wide width as M365. |
| Rollback / watch | Redeploy `4f78627`; hard-refresh `/contact-support` |

### 2026-08-24 - Beta banner above nav (centered)

| | |
|---|---|
| Intent | Move Beta notice above the header and center the copy |
| Operator | agent |
| SHA before -> after | `d2b3106` -> `7b19095` |
| Steps | Move banner out of main into strip above header; center text; push + archive deploy |
| Result | Success. Live `.deployed-commit` = `7b19095`. Banner markup sits above header. |
| Rollback / watch | Redeploy `d2b3106`; hard-refresh |

### 2026-08-24 - Deploy Contact Support hub + new starter form

| | |
|---|---|
| Intent | Client Contact Support nav/hub (ticket, phone/hours, new starter → SuperOps); exclude technicians |
| Operator | agent |
| SHA before -> after | `0635f34` -> `6c87fad` |
| Steps | Push `main`; bare fetch + archive; post-deploy artisan; route:list contact-support; config phone/email check; curl `/contact-support` → 302 (auth) |
| Result | Success. Live `.deployed-commit` = `6c87fad`. Routes registered; nav markup present; config defaults live. |
| Rollback / watch | Redeploy `0635f34`; hard-refresh client portal; Contact Support next to Services |

### 2026-08-24 - Deploy Beta banner + M365 Excel/CSV export

| | |
|---|---|
| Intent | Ship portal-wide Beta notice and M365 licences/users download for client demo |
| Operator | agent |
| SHA before -> after | `f4ab2dc` -> `fa9fd28` |
| Steps | Push `main`; bare fetch + `git archive` to live; composer + migrate + route/config/view clear + PortalLinkSeeder + optimize; chown storage; live probe of `M365DirectoryExportService` for client 5 (Ductec); confirmed export route 302 when unauthenticated |
| Result | Success. Live `.deployed-commit` = `fa9fd28`. Probe: 4 licences, 22 users, CSV sections ok, XLSX starts with `PK`. PHP zip extension present. |
| Rollback / watch | Redeploy `f4ab2dc`; hard-refresh Dashboard (Beta banner) and Services → Microsoft 365 (Download Excel/CSV) |

### 2026-08-24 ~11:12 UK - Sync check before feature work

| | |
|---|---|
| Intent | Confirm laptop / GitHub / live match before implementing features |
| Operator | agent |
| SHA before -> after | n/a (read-only check; tip remains `b40dcef`) |
| Steps | `git fetch origin`; compare local `main`, `origin/main`, live `.deployed-commit`, bare `main` |
| Result | Check: all three at `b40dcef`. Then shipped this diary row: live `.deployed-commit` = `0d3a017` |
| Rollback / watch | Redeploy `b40dcef` if needed; this change is docs only |

### 2026-08-21 - Deploy ServerOpsLog + Cursor rule to GitHub and live

| | |
|---|---|
| Intent | Put the ops diary and always-on Cursor rule on `main` and production |
| Operator | agent |
| SHA before -> after | `987a8c7` -> `376ff6b` |
| Steps | Commits `f69dd6f` (log+rule) + `376ff6b` (SHA note); `git push origin main`; fetch bare mirror; `git archive main \| tar -x` into live; post-deploy artisan block; chown storage |
| Result | Success. Live `.deployed-commit` = `376ff6b`; `Brain/ServerOpsLog.md` and `.cursor/rules/server-ops-log.mdc` present on server |
| Rollback / watch | Redeploy `987a8c7` from bare mirror if this release misbehaves; confirm `Brain/ServerOpsLog.md` exists on live |

### 2026-08-21 - Server ops log + Cursor rule introduced (local)

| | |
|---|---|
| Intent | Ensure every future production SSH/deploy session leaves a recovery trail |
| Operator | agent |
| SHA before -> after | n/a (docs + rule only until shipped above) |
| Steps | Added `.cursor/rules/server-ops-log.mdc` (alwaysApply); created this file; indexed in README + Deployment |
| Result | Rule active locally; not on live until deploy entry above |
| Rollback / watch | Remove rule/file only if deliberately retiring the practice |

### 2026-08-19 - Deploy equal-height Dashboard cards `987a8c7`

| | |
|---|---|
| Intent | Ship Dashboard service card equal-height layout for demo |
| Operator | agent (prior session) |
| SHA before -> after | `9458ac3` -> `987a8c7` |
| Steps | `git push origin main`; fetch bare mirror; `git archive main \| tar -x` into live path; composer + migrate + route/config/view clear + PortalLinkSeeder + optimize; chown storage |
| Result | Live `.deployed-commit` = `987a8c7`; glance partial contains `glance-card-service` |
| Rollback / watch | Redeploy prior SHA from bare mirror if cards regress; hard-refresh `/dashboard` |

### 2026-08-19 - Deploy Support and Devices restart pager fix `9458ac3` (backfill)

| | |
|---|---|
| Intent | Keep restart-needed device name pager inside the same card chrome |
| Operator | agent (prior session) |
| SHA before -> after | `c727d08` -> `9458ac3` |
| Steps | Push `main`; Plesk bare fetch + archive deploy; post-deploy artisan (no `cache:clear`) |
| Result | Shipped on production in same demo day (confirmed via later live SHA progression) |
| Rollback / watch | Redeploy `c727d08` if pager layout regresses |

### 2026-08-19 - Deploy restart threshold + name pagination `c727d08` (backfill)

| | |
|---|---|
| Intent | Restart-needed from 2+ days uptime; paginate device names; remove RAM/disk placeholder card |
| Operator | agent (prior session) |
| SHA before -> after | `62dfbcc` -> `c727d08` |
| Steps | Push `main`; bare fetch + archive; post-deploy artisan |
| Result | Shipped; SuperOps dashboard cache key `superops-dashboard:v5` (clients may need Refresh/prewarm) |
| Rollback / watch | Redeploy `62dfbcc`; clear SuperOps dashboard cache if metrics look stale |

### 2026-08-19 - Deploy Services nav + Support and Devices `62dfbcc` (backfill)

| | |
|---|---|
| Intent | Replace Organisation with Services dropdown; SuperOps on Support and Devices; M365 licences on Microsoft 365; Huntress titled Security |
| Operator | agent (prior session) |
| SHA before -> after | prior `main` -> `62dfbcc` |
| Steps | Push `main`; bare fetch + archive; post-deploy artisan; may need `rm` of leftover deleted blades if archive left orphans |
| Result | Shipped; Support and Devices at `/services/support-devices` |
| Rollback / watch | Redeploy prior SHA; check nav + routes after rollback |

---

## Change log (this file)

| Date | Note |
|------|------|
| 2026-08-24 | Sync check: local = GitHub = live at `b40dcef` |
| 2026-08-21 | File created; Cursor rule `server-ops-log.mdc`; backfilled 19 Aug deploys; shipped to GitHub + live |
| 2026-08-19 | Deploy of `987a8c7` (logged retrospectively) |
