# MSP technician onboarding (zero training)

**This is the only technician-facing guide.** Open the live checklist and follow each numbered step. Requester Client SSO is configured in step 08.

Every step in the app shows **Where** (exact product + menu path) then numbered clicks. This page mirrors that so you know the map before you start.

**MSP ownership:** On IT technicians perform every setup and acceptance action on the customer’s behalf using delegated / GDAP access. The customer does not receive setup links, sign in, or complete checklist tasks.

**Split:** **M365/Entra = portal** (Connect, Retry Graph setup, Apply SCIM, Wire SSO, Sync). **SuperOps = MSP console** (SCIM tokens, Client SSO Entity ID/ACS in, Login URL + cert out). Do not open Azure to create/delete SCIM apps or provisioning - **Retry Graph setup** handles broken SCIM Entra shells automatically.

## Start here

1. Create the customer in **SuperOps** first. **Clients** → **Add client** if the company is not already there. Open it and copy the number after `/client/`.
2. Sign in to https://app.onit.ltd as an On IT technician.
3. Go to **Admin → Clients → Add Client**.
4. Enter the **company name** (same as SuperOps) and the **main domain** (both required). Paste the **SuperOps Account ID**. Pax8 can wait.
5. Click **Create client**.
6. The **Edit Client** page opens. Work the **Client setup Guide** on the **right** (includes mail domain DNS health - [MailDomainDns.md](MailDomainDns.md)). After Sync now, set the customer IT lead to **Client Admin**.

| Button | Where | What it saves |
|---|---|---|
| **Save client** | Left (orange) | IDs, licence tier, sync settings |
| **Save checklist** / tick | Right | Step ticks - ticking **Mark this step complete** auto-saves (Save checklist still works too) |

| Tool allowed | Not needed |
|---|---|
| This portal page | Server / SSH / Plesk |
| SuperOps MSP console | Platform SAML rebuild |
| Customer Microsoft Entra / M365 tenant through On IT GDAP | SuperOps Client SSO |

## Live checklist (Edit page)

**Automation-first:** each step shows what Connect / portal already did (**Already done automatically**). Remaining work stays short. Long Azure click-paths sit under **Only if something failed** (opens when Apply/Wire fails). Status turns Done from saved IDs, successful Apply/Wire, or manual tick where still required.

**GDAP strip (not a numbered step).** Production has the flag on (2026-11-13). The top of this guide shows GDAP status and **Check GDAP now**. Connect Microsoft and Re-consent stay blocked until the relationship is active and the technician security group is assigned. Steps 04 and 08 do not move. The group object id is still empty on the server, so assignment cannot finish. Detail: [Gdap.md](Gdap.md).

**Before steps 03-04 - Connect Microsoft (preferred):**

1. **Private/incognito browser**.
2. Edit Client checklist → orange **Connect Microsoft tenant** at the **top of the guide** (Accept Portal Graph). Steps 03/04 point at that single button (no second Connect in the step body).
3. Sign in with On IT **GDAP** so you land in the **customer** tenant (do **not** open On IT then switch).
4. **Accept** permissions. Portal **waits/retries Graph**, then writes tenant ID, Free/P1 licence, portal group Object ID, SuperOps SCIM app ID, Client SSO app ID.
5. If group or app IDs still empty **or** SCIM export is Failed / Integration Health SuperOps SCIM red: **Retry Graph setup** at the top of the guide (not a second Accept). That recreates a broken SCIM Entra shell automatically when Graph reports 0 provisioning templates. Then **Apply SCIM** again with SuperOps tokens. Re-consent only if platform permissions changed.
6. **Platform permission adds** (On IT tenant Step 0 - e.g. Secure Score / MFA): after Grant consent in On IT, **re-Accept once per customer**. Do **not** delete the client or redo SuperOps SCIM/SSO from scratch - [CustomerEntraSyncRunbook.md §0.3a](CustomerEntraSyncRunbook.md#step-0--graph-permissions-on-it-tenant-one-time).

**Do not** open Azure to delete/recreate SuperOps SCIM apps for “0 templates” - portal **Retry Graph setup** owns that. Do **not** spam **Retry SCIM export** when health says templates are missing.

Manual Azure Overview → Licence paste is legacy fallback only if Graph permissions are missing.

| # | Step | Remaining for you (if not auto-Done) | Done when |
|---|---|---|---|
| 00 | Confirm mail domain + DNS | Main domain on create; Check DNS; for M365 use **Refresh DKIM from Microsoft** (all accepted domains) plus one send test | No red **core** DNS + (M365) signing Valid + test pass - or tick with note to defer |
| 01 | Link SuperOps client | SuperOps client must already exist. Account ID (number after `/client/`) → portal left → Save | Account ID saved (auto) |
| 02 | Link Pax8 (or skip) | Skip, or Pax8 UUID + access → Save | Pax8 off or UUID saved (auto) |
| 03 | Connect Microsoft tenant | **Connect Microsoft tenant** once | Tenant ID + group ID saved |
| 04 | Accept Portal Graph | Same Connect button (GDAP Accept) | Consent + bootstrap, or first sync later |
| 05 | Get SuperOps SCIM tokens | SuperOps **Generate Tokens** (manual) | Tick after tokens copied |
| 06 | SuperOps SCIM app | Usually auto after Connect | App ID on portal |
| 07 | Apply SCIM tokens + start | Paste tokens on step form → Apply | **Done only** when name.familyName←extensionAttribute1 **and** portal Sync was queued (group ID required). Credentials-only = still Pending |
| 08 | SuperOps Microsoft login (Client SSO) | SuperOps 2 URLs → Wire → SuperOps Step 3 | Client SSO enabled |
| 09 | Turn on portal sync | Tick Entra sync enabled → Save client | Dry run / Sync now buttons |
| 10 | Run Dry run then Sync now | Dry run → Sync now → Last synced. Then **Admin → Portal Users** → Edit the IT lead → **Role** = **Client Admin**. Sync creates everyone as Client Requester. | Last synced / tick if lagging, and the IT lead is Client Admin |
| 11 | Test as a customer user | Private window customer login + SuperOps tile | Smoke test tick |
| 12 | Hand off to the customer | Sign-in URL message only | Hand-off tick |

Steps 05-07 are one SCIM job split so a new technician can finish each screen without guessing. Older clients that already had SCIM marked complete stay complete.

### Where each product lives

| Product | Open this |
|---|---|
| On IT Portal | https://app.onit.ltd → **Admin → Clients → Edit {Company}** |
| SuperOps MSP | SuperOps portal URL from config (technician console) → **Clients** / **Integrations** |
| Pax8 | https://app.pax8.com → **Companies** |
| Customer Azure | **Private/incognito browser** → https://portal.azure.com → sign in with GDAP into the **customer** tenant directly (never open On IT first then switch). Entra left **Manage** → Groups / Enterprise applications / App registrations |

### Step 07 Free vs P1 (do not mix)

| Licence tier | After mappings + App role Value **User** |
|---|---|
| **Entra ID Free** | App registrations → Overview → copy **Application (client) ID** (not Object ID) → portal left **SuperOps Application (client) ID** → Save client → Start provisioning |
| **Entra ID P1** | Enterprise app → **Users and groups** → assign `On IT Portal - {Company}` → Start provisioning |

## Rules that never change

- Work email must match in M365, SuperOps, and the portal.
- Group name is always `On IT Portal - {Company}` and starts empty.
- Customer SCIM app is `SuperOps - {Company}` (SCIM only - not SAML).
- SuperOps requester login uses **Client SSO** (step 08). Global SSO + customer Accept is retired.
- Portal Graph Accept (04) remains; step 08 is SAML setup, not a Microsoft Accept page.
- Entra ID Free: never add SSO users one-by-one. Save the customer Client SSO Application ID; step 10 **Sync now** assigns active licensed users.
- Customers do no onboarding work. If GDAP permissions are insufficient, escalate internally; never send them checklist actions or Accept URLs.
- Never reuse another customer's Entity ID, Consumer Service URL, Login URL or certificate. Details: [SuperOpsRequesterSsoSetup.md](SuperOpsRequesterSsoSetup.md).
- Confirm customer **Entra ID Overview → License** before setting portal licence tier (P1 vs Free).
- Test login with a **customer** work email, never an On IT staff account.

## If you get stuck

Use these only when the live step is blocked or broken:

| Problem | Open |
|---|---|
| Full Entra / SCIM re-do | [CustomerEntraSyncRunbook.md](CustomerEntraSyncRunbook.md) |
| SCIM mapping detail | [SuperOpsEntraSync.md](SuperOpsEntraSync.md) |
| Client SSO / Entity ID / certificate | [SuperOpsRequesterSsoSetup.md](SuperOpsRequesterSsoSetup.md) |
| Why two syncs exist | [AccessAndSync.md](AccessAndSync.md) |
| Platform values / verification | [ClientOnboarding.md](ClientOnboarding.md) |

---

## Change log

| Date | Change |
|------|--------|
| 2026-11-13 | Start in SuperOps. Step 01 requires that client. Step 10 sets the IT lead to Client Admin after Sync now. Huntress id is the `/org/` number, not the installer key. |
| 2026-11-13 | Production GDAP flag is on. Group object id still empty. - [Gdap.md](Gdap.md) |
| 2026-11-12 | GDAP strip above the guide (not a new step number). Connect blocked only when GDAP_ENABLED=true and the relationship is not ready. - [Gdap.md](Gdap.md) |
| 2026-08-13 | Retry Graph setup recreates broken SCIM apps (0 templates); Apply SCIM only remaining SuperOps paste; no Azure UI |
| 2026-08-07 | Step 07 Done only when name mappings + Sync queued; SuperOps bulk outside Entra → Do not ignore warning |
| 2026-08-06 | Guide UX: all 12 steps use automation-first (Already automatic / remaining / recovery only on failure) |
| 2026-08-06 | Guide UX: automation-first (**Already done automatically** + short remaining work; Azure/SuperOps recovery only under failure) - steps 03-08 + SSO form |
| 2026-08-04 | SuperOps last names after Apply SCIM / Sync now: expect minutes (background Sync + SCIM); no real customer names in steps - use `{Company}` / this client only |
| 2026-08-06 | Step 08 wording: plain SuperOps ↔ Entra flow (wire button, SuperOps Step 1/2/3 labels) |
| 2026-08-04 | Connect Microsoft tenant: Accept + Graph bootstrap fills tenant/licence/group/app IDs (steps 03-04/06-08 Entra side) |
| 2026-08-04 | Customer Azure steps: private browser + log straight into customer tenant (no On IT→switch); Entra left **Manage** before Groups / Enterprise apps |
| 2026-07-14 | Replaced requester Global SSO Accept with customer-owned Client SSO in step 08 |
| 2026-07-14 | Licence check from Entra Overview before step 03 |
| 2026-07-14 | MSP ownership explicit: On IT technicians perform all setup via GDAP; customers receive no setup tasks or Accept links |
| 2026-07-14 | Entra ID Free: Client SSO Application ID lets Sync now assign active licensed users after step 08 |
| 2026-07-14 | Every live step now has separate **Where** blocks per app (Portal / SuperOps / Azure); Brain map lists product + menu path per step |
| 2026-07-14 | Restored full Entra click paths (create app, Admin Credentials, App roles, Application client ID, Users and groups) - simple words, complete how-to |
| 2026-07-14 | Free Application (client) ID path made explicit in step 07 (App registrations Overview, not Object ID); Azure work called out in guide header |
| 2026-07-14 | Canonical zero-training technician guide; mirrors live 12-step checklist |
| 2026-06-25 | SuperOps requester naming + Free app ID notes |
| 2026-06-16 | Initial guide |
