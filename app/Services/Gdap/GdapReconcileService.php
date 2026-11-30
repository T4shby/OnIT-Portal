<?php

namespace App\Services\Gdap;

use App\Models\Client;
use App\Models\GdapAuditLog;
use App\Models\GdapRelationship;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only partner-tenant GDAP sync.
 *
 * Fetches all delegatedAdminRelationships and their accessAssignments from the
 * On IT partner tenant, persists every relationship to gdap_relationships,
 * records status transitions in gdap_audit_logs, and updates clients.gdap_snapshot.
 *
 * Never creates relationships, locks requests, or mutates access assignments
 * automatically; write actions are triggered explicitly by authorized staff
 * (or by PollPendingGdapApprovalsJob once a customer approves a portal request).
 */
class GdapReconcileService
{
    public function __construct(
        private GdapGraphClient $graph,
        private GdapRelationshipAssessor $assessor,
    ) {}

    /**
     * @return array{checked: int, failed: int}
     */
    public function auditAll(?int $clientId = null): array
    {
        if (! config('services.gdap.enabled')) {
            return ['checked' => 0, 'failed' => 0];
        }

        if (! Schema::hasColumn('clients', 'gdap_snapshot')) {
            Log::warning('GDAP sync skipped: clients.gdap_snapshot is missing. Run migrations.');

            return ['checked' => 0, 'failed' => 0];
        }

        $query = Client::query()->where('is_active', true)->orderBy('id');
        if ($clientId !== null) {
            $query->whereKey($clientId);
        }

        $clients = $query->get();
        if ($clients->isEmpty()) {
            return ['checked' => 0, 'failed' => 0];
        }

        if (! $this->graph->isConfigured()) {
            $failed = 0;
            foreach ($clients as $client) {
                $this->persistSnapshot($client, $this->notConfiguredSnapshot($client));
                $failed++;
            }

            return ['checked' => $clients->count(), 'failed' => $failed];
        }

        try {
            $relationships = $this->graph->listRelationships();
        } catch (\Throwable $e) {
            $message = $this->safeMessage($e);
            Log::warning('GDAP relationship list failed', ['error' => $message]);
            foreach ($clients as $client) {
                $this->persistSnapshot($client, [
                    'status' => 'error',
                    'flags' => ['error'],
                    'summary' => 'Could not list GDAP relationships. '.$message,
                    'error' => $message,
                ]);
            }

            return ['checked' => $clients->count(), 'failed' => $clients->count()];
        }

        $assignmentCache = [];
        $checked = 0;
        $failed = 0;

        foreach ($clients as $client) {
            $checked++;
            try {
                $this->syncClient($client, $relationships, $assignmentCache);
            } catch (\Throwable $e) {
                $failed++;
                $message = $this->safeMessage($e);
                Log::warning('GDAP sync failed for client', [
                    'client_id' => $client->id,
                    'error' => $message,
                ]);
                $this->persistSnapshot($client, [
                    'status' => 'error',
                    'flags' => ['error'],
                    'summary' => 'GDAP check failed. '.$message,
                    'error' => $message,
                ]);
            }
        }

        return ['checked' => $checked, 'failed' => $failed];
    }

    /**
     * @param  list<array<string, mixed>>  $relationships
     * @param  array<string, list<array<string, mixed>>>  $assignmentCache
     */
    private function syncClient(Client $client, array $relationships, array &$assignmentCache): void
    {
        $lock = Cache::lock('gdap-client-'.$client->id, 90);
        if (! $lock->get()) {
            return;
        }

        try {
            $tenantId = $this->tenantIdFor($client);
            if ($tenantId === null) {
                $this->persistSnapshot($client, [
                    'status' => 'needs_tenant',
                    'flags' => ['needs_tenant'],
                    'blocks_connect' => false,
                    'summary' => 'No Entra tenant id, and the main domain is not a Microsoft tenant. Paste the tenant id on Edit Client, then Refresh GDAP.',
                ]);

                return;
            }

            $mine = array_values(array_filter(
                $relationships,
                static fn (array $rel): bool => ($rel['customer_tenant_id'] ?? '') === $tenantId,
            ));

            foreach ($mine as $rel) {
                $relId = (string) ($rel['id'] ?? '');
                if ($relId === '') {
                    continue;
                }
                // Fetch access assignments for active relationships (and expiring/expired so staff see what was assigned).
                $rawStatus = strtolower((string) ($rel['status'] ?? ''));
                if (! in_array($rawStatus, ['active', 'expiring', 'expired'], true)) {
                    $assignmentCache[$relId] = [];
                    continue;
                }
                if (! array_key_exists($relId, $assignmentCache)) {
                    $rows = $this->graph->listAccessAssignments($relId);
                    foreach ($rows as &$row) {
                        $gid = (string) ($row['group_id'] ?? '');
                        if ($gid !== '' && ($row['group_name'] ?? '') === '') {
                            $row['group_name'] = $this->graph->resolveGroupDisplayName($gid);
                        }
                    }
                    unset($row);
                    $assignmentCache[$relId] = $rows;
                }
            }

            $this->persistRelationships($client, $tenantId, $mine, $assignmentCache);

            $assessment = $this->assessor->assessTenant(
                $mine,
                $assignmentCache,
                GdapRoleSet::primaryGroupId(),
                GdapRoleSet::ids(),
                now(),
            );
            $assessment['customer_tenant_id'] = $tenantId;

            $this->persistSnapshot($client, $assessment);
        } finally {
            $lock->release();
        }
    }

    /**
     * Upsert every relationship for this client and log any status transitions.
     *
     * @param  list<array<string, mixed>>  $mine
     * @param  array<string, list<array<string, mixed>>>  $assignmentCache
     */
    private function persistRelationships(Client $client, string $tenantId, array $mine, array $assignmentCache): void
    {
        if (! Schema::hasTable('gdap_relationships')) {
            return;
        }

        $now = Carbon::now();
        $seenIds = [];

        foreach ($mine as $rel) {
            $relId = (string) ($rel['id'] ?? '');
            if ($relId === '') {
                continue;
            }
            $seenIds[] = $relId;

            $existing = GdapRelationship::query()->where('relationship_id', $relId)->first();
            $previousStatus = $existing?->status;
            $newStatus = (string) ($rel['status'] ?? '');

            $approvalUrl = strtolower($newStatus) === 'approvalpending'
                ? $this->graph->approvalUrl($relId)
                : null;

            GdapRelationship::query()->updateOrCreate(
                ['relationship_id' => $relId],
                [
                    'client_id' => $client->id,
                    'customer_tenant_id' => $tenantId,
                    'display_name' => (string) ($rel['display_name'] ?? ''),
                    'status' => $newStatus,
                    'duration' => $rel['duration'] ?? null,
                    'auto_extend_duration' => $rel['auto_extend'] ?? null,
                    'created_at_graph' => isset($rel['created_at']) ? Carbon::parse((string) $rel['created_at']) : null,
                    'activated_at_graph' => isset($rel['activated_at']) ? Carbon::parse((string) $rel['activated_at']) : null,
                    'end_at_graph' => isset($rel['end_at']) ? Carbon::parse((string) $rel['end_at']) : null,
                    'etag' => $rel['etag'] ?? null,
                    'roles_json' => array_values($rel['role_ids'] ?? []),
                    'access_assignments_json' => array_values($assignmentCache[$relId] ?? []),
                    'approval_url' => $approvalUrl,
                    'synced_at' => $now,
                ],
            );

            if ($previousStatus !== null && $previousStatus !== $newStatus && Schema::hasTable('gdap_audit_logs')) {
                GdapAuditLog::query()->create([
                    'client_id' => $client->id,
                    'user_id' => null,
                    'customer_tenant_id' => $tenantId,
                    'relationship_id' => $relId,
                    'action' => 'status_changed',
                    'from_status' => $previousStatus,
                    'to_status' => $newStatus,
                    'request_summary' => ['source' => 'sync'],
                    'response_summary' => ['display_name' => (string) ($rel['display_name'] ?? '')],
                    'created_at' => $now,
                ]);
            }
        }

        // Remove stale cached rows for this client that Microsoft no longer returns.
        $prune = GdapRelationship::query()->where('client_id', $client->id);
        if ($seenIds !== []) {
            $prune->whereNotIn('relationship_id', $seenIds);
        }
        $prune->delete();
    }

    public function tenantIdFor(Client $client): ?string
    {
        $saved = $this->normalizeTenantId($client->entra_tenant_id);
        if ($saved !== null) {
            return $saved;
        }

        $snapshot = is_array($client->gdap_snapshot) ? $client->gdap_snapshot : [];
        $cachedDomain = strtolower((string) ($snapshot['resolved_domain'] ?? ''));
        $domain = strtolower(trim((string) $client->primary_domain));
        if ($cachedDomain !== '' && $cachedDomain === $domain) {
            $cached = $this->normalizeTenantId($snapshot['customer_tenant_id'] ?? null);
            if ($cached !== null) {
                return $cached;
            }
        }

        if ($domain === '') {
            return null;
        }

        return $this->graph->resolveTenantIdFromDomain($domain);
    }

    private function normalizeTenantId(mixed $id): ?string
    {
        $id = strtolower(trim((string) $id, " \t\n\r\0\x0B{}"));

        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) === 1
            ? $id
            : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function notConfiguredSnapshot(Client $client): array
    {
        return [
            'status' => 'error',
            'flags' => ['error'],
            'blocks_connect' => false,
            'summary' => 'GDAP is on but the partner app is not configured. Set GDAP_PARTNER_TENANT_ID, GDAP_CLIENT_ID, and certificate paths (or client secret).',
            'error' => 'gdap_not_configured',
            'customer_tenant_id' => $this->normalizeTenantId($client->entra_tenant_id),
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public function persistSnapshot(Client $client, array $fields): void
    {
        $previous = is_array($client->gdap_snapshot) ? $client->gdap_snapshot : [];

        $snapshot = [
            'status' => (string) ($fields['status'] ?? 'error'),
            'flags' => array_values($fields['flags'] ?? []),
            'blocks_connect' => false,
            'customer_tenant_id' => $fields['customer_tenant_id'] ?? ($previous['customer_tenant_id'] ?? null),
            'resolved_domain' => filled($client->primary_domain) ? strtolower(trim((string) $client->primary_domain)) : null,
            'relationship_id' => $fields['relationship_id'] ?? null,
            'display_name' => $fields['display_name'] ?? null,
            'relationship_status' => $fields['relationship_status'] ?? null,
            'relationship_count' => (int) ($fields['relationship_count'] ?? 0),
            'end_at' => $fields['end_at'] ?? null,
            'days_until_expiry' => $fields['days_until_expiry'] ?? null,
            'expiry_severity' => $fields['expiry_severity'] ?? null,
            'auto_extend' => (bool) ($fields['auto_extend'] ?? false),
            'access_assigned' => (bool) ($fields['access_assigned'] ?? false),
            'is_standard_role_set' => (bool) ($fields['is_standard_role_set'] ?? false),
            'approval_url' => $this->safeApprovalUrl($fields['approval_url'] ?? null),
            'pending_days' => $fields['pending_days'] ?? null,
            'missing_roles' => array_values($fields['missing_roles'] ?? []),
            'summary' => (string) ($fields['summary'] ?? ''),
            'error' => $fields['error'] ?? null,
            'checked_at' => Carbon::now()->toIso8601String(),
        ];

        $client->update(['gdap_snapshot' => $snapshot]);
        $client->gdap_snapshot = $snapshot;
    }

    private function safeApprovalUrl(mixed $url): ?string
    {
        if (! is_string($url) || ! str_starts_with($url, 'https://admin.microsoft.com/')) {
            return null;
        }

        return $url;
    }

    private function safeMessage(\Throwable $e): string
    {
        $message = preg_replace('/Bearer\s+\S+/i', 'Bearer [redacted]', $e->getMessage()) ?? $e->getMessage();

        return mb_substr(trim($message), 0, 400);
    }
}
