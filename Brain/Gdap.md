# GDAP management (partner admin relationships)

On IT engineers administer customer Microsoft 365 tenants through **granular delegated admin privileges (GDAP)** - Partner Center admin relationships between the **On IT partner tenant** and each customer tenant.

Connect Microsoft (checklist steps 03 and 04) is a separate customer-tenant Graph app consent. Steps **04** (Portal Graph Accept) and **08** (SuperOps Client SSO) stay on those numbers. GDAP is managed from **Admin -> GDAP** (`/admin/gdap`), per-client **GDAP details** (`/admin/clients/{client}/gdap`), and the summary strip on Edit Client.

## Standard role set ("OnIT - Standard GDAP")

Defined in `config/gdap.php` and enforced by `App\Services\Gdap\GdapRoleSet`. Mirrors the On IT Lighthouse template (Lighthouse GDAP templates are not exposed via Graph API).

- **Template name:** `OnIT - Standard GDAP`
- **Duration:** `P730D` (730 days)
- **Auto-extend:** configurable via `GDAP_AUTO_EXTEND_DURATION` (`P180D` by default, or `PT0S` / `off`)
- **Security group:** `GDAPEngineers` (`8c823fa5-37c0-41a6-b488-b83f6b3c568f` in the On IT partner tenant, configurable via `GDAP_TECHNICIAN_GROUP_ID`)
- **Global Administrator (`62e90394-69f5-4237-9190-012177145e10`) is strictly forbidden.** `GdapRoleSet::assertNoGlobalAdministrator()` rejects any config or write call that includes it.

| Entra role | Role definition ID |
|---|---|
| Authentication Administrator | `c4e39bd9-1100-46d3-8c65-fb160da0071f` |
| Cloud Application Administrator | `158c047a-c907-4556-b7ef-446551a6b5f7` |
| Exchange Administrator | `29232cdf-9323-42fd-ade2-1d097af3e4de` |
| Helpdesk Administrator | `729827e3-9c14-49f7-bb1b-9608f156bbb8` |
| Intune Administrator | `3a2c62db-5318-420d-8d74-23affee5d9d5` |
| License Administrator | `4d6ac14f-3453-41d0-bef9-a3e0c569773a` |
| Security Administrator | `194ae4cb-b126-40b2-bd5b-6091b380977d` |
| Service Support Administrator | `f023fd81-a637-4b56-95fd-791ac0226033` |
| SharePoint Administrator | `f28a1f50-f6e7-4571-818b-6a12f2af6b6c` |
| Teams Administrator | `69091246-20e8-4a56-aa4d-066075b2a7a8` |
| User Administrator | `fe930be7-5e62-47db-91af-98c3a49a38b1` |

## Status flags & rules

Evaluated by `App\Services\Gdap\GdapRelationshipAssessor`:

- **Expired / expiring:** past `endDateTime` is always shown as **Expired** even if Graph still returns `status: active`. Under **14 days** = red; under **60 days** = amber.
- **No / partial security groups:** active relationship with 0 active group assignments (no technician can use it), or `GDAPEngineers` missing assignable roles.
- **Missing standard roles:** active relationship missing any of the 11 standard roles (lists exact missing names).
- **Pending approval:** shows age in days against the 90-day Microsoft expiry limit (warns at 75+ days).
- **No relationship:** tenant has no GDAP relationship at all (reseller relationship only).
- **Multiple relationships:** every relationship is stored in `gdap_relationships` and shown on the client detail page; tenant-level status comes from the newest effectively-active relationship.

## Permissions & security

- **Internal staff only (`view-gdap` Gate):** `SuperAdmin` sees all active clients; `AccountManager` sees assigned clients only (`User::accessibleClientIds()`). Client users (`ClientAdmin`, `ClientBillingAdmin`, `ClientRequester`) receive **403** on every GDAP endpoint.
- **Write actions (`manage-gdap` Gate):** `SuperAdmin` only. Covers:
  - **Create standard GDAP relationship** (`POST /admin/clients/{client}/gdap/create`): creates a 730-day relationship named `OnIT-Std-{shortname}-{yyyymmdd}` (<=50 chars), calls `lockForApproval`, never modifies or terminates existing relationships, and shows the copyable approval URL (`https://admin.microsoft.com/AdminPortal/Home#/partners/invitation/granularAdminRelationships/{id}`).
  - **Email approval link** (`POST /admin/clients/{client}/gdap/{relationship}/email-approval`): sends the approval link via Laravel Mail to a client admin contact and logs the send.
  - **Assign standard security groups** (`POST /admin/clients/{client}/gdap/{relationship}/assign-groups`): assigns `GDAPEngineers` to ONLY the standard roles that exist in that relationship (`POST` or `PATCH` with `If-Match`). If standard roles are missing, warns and points to Create/Renew.
  - **Refresh all GDAP** (`POST /admin/gdap/refresh`).
- **Audit trail:** every write action and status transition is recorded in `gdap_audit_logs` (user, timestamp, tenant, relationship ID, request/response summary - never tokens or secrets) and mirrored to `activity_logs`.

## Partner Graph authentication (certificate preferred)

Tokens are acquired in `GDAP_PARTNER_TENANT_ID` (On IT partner tenant) using Graph v1.0 `/tenantRelationships/delegatedAdminRelationships`.

- **Preferred:** X.509 certificate credentials (`GDAP_CERT_PATH`, `GDAP_PRIVATE_KEY_PATH`, optional `GDAP_PRIVATE_KEY_PASSPHRASE`), signed as an RS256 JWT `client_assertion` with `x5t` thumbprint. Store PEM files outside the webroot.
- **Temporary fallback:** `GDAP_CLIENT_SECRET` is still supported while migrating the Azure app registration to a certificate.
- Requires application permission `DelegatedAdminRelationship.ReadWrite.All` consented in the On IT partner tenant AND the Microsoft service principal `2832473f-ec63-45fb-976f-5d45a7d4bb91` (*Partner Customer Delegated Administration*) provisioned in the partner tenant (done in production on 2026-11-16).

```
GDAP_ENABLED=false
GDAP_PARTNER_TENANT_ID=
GDAP_CLIENT_ID=
GDAP_CERT_PATH=
GDAP_PRIVATE_KEY_PATH=
# GDAP_PRIVATE_KEY_PASSPHRASE=
# Temporary fallback while migrating to cert:
# GDAP_CLIENT_SECRET=
GDAP_TECHNICIAN_GROUP_ID=8c823fa5-37c0-41a6-b488-b83f6b3c568f
GDAP_STANDARD_GROUP_NAME=GDAPEngineers
GDAP_AUTO_EXTEND_DURATION=P180D
```

## Schedules & jobs

- `portal:audit-gdap` daily at **04:40** (`AuditGdapRelationshipsJob`): **read-only** sync of all relationships and access assignments into `gdap_relationships` and `clients.gdap_snapshot`, logging status transitions in `gdap_audit_logs`. Never creates relationships automatically.
- `portal:poll-gdap-approvals` every **3 hours** (`PollPendingGdapApprovalsJob`): checks relationships in `created`, `approvalPending`, `approved`, or `activating`, logs status transitions, and automatically assigns `GDAPEngineers` once a relationship transitions to `active`.

## Code

| Piece | Where |
|---|---|
| Standard template config | `config/gdap.php` |
| Role set & Global Admin guard | `app/Services/Gdap/GdapRoleSet.php` |
| Partner Graph client (cert + secret) | `app/Services/Gdap/GdapGraphClient.php` |
| Status & flag evaluator | `app/Services/Gdap/GdapRelationshipAssessor.php` |
| Read-only sync | `app/Services/Gdap/GdapReconcileService.php` |
| Write actions & approval poller | `app/Services/Gdap/GdapManagementService.php` |
| Models | `app/Models/GdapRelationship.php`, `app/Models/GdapAuditLog.php` |
| Controller & views | `app/Http/Controllers/Admin/GdapController.php`, `resources/views/admin/gdap/` |
| Jobs & commands | `AuditGdapRelationshipsJob`, `PollPendingGdapApprovalsJob`, `portal:audit-gdap`, `portal:poll-gdap-approvals` |

## Change log

| Date | Change |
|---|---|
| 2026-11-30 | Replaced 8-role auto-creating audit with "OnIT - Standard GDAP" (11 verified roles, GDAPEngineers), read-only sync, `gdap_relationships` + `gdap_audit_logs` tables, cross-client `/admin/gdap` overview + per-client `/admin/clients/{client}/gdap` detail, explicit `manage-gdap` (SuperAdmin) actions (assign groups, create/renew, email approval link), 3-hourly approval poller with auto-assignment, X.509 certificate auth support, and strict Global Administrator rejection. |
| 2026-11-16 | Dropped Privileged Authentication Administrator. Technician group id set in production. |
| 2026-11-13 | Production flag on. Partner tenant set from the onit.ltd directory. |
| 2026-11-12 | Initial GDAP lifecycle added. |
