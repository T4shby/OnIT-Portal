<?php

namespace App\Services\Gdap;

use App\Models\Client;
use App\Models\GdapAuditLog;
use App\Models\GdapRelationship;
use App\Models\User;
use App\Services\ActivityLogService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Staff-triggered GDAP write actions and pending-approval polling.
 *
 * All write methods:
 * - Never include Global Administrator (enforced by GdapRoleSet).
 * - Never terminate or alter existing relationships on create/renew.
 * - Record every write and status change in gdap_audit_logs + activity_logs
 *   with zero tokens or secrets.
 */
class GdapManagementService
{
    public function __construct(
        private GdapGraphClient $graph,
        private GdapRelationshipAssessor $assessor,
        private GdapReconcileService $reconcile,
        private ActivityLogService $activityLog,
    ) {}

    /**
     * Create a new "OnIT - Standard GDAP" relationship (730 days), lock it for
     * approval, store it locally, and return the saved model with approval URL.
     */
    public function createStandardRelationship(Client $client, User $actor): GdapRelationship
    {
        if (! config('services.gdap.enabled') || ! $this->graph->isConfigured()) {
            throw new GdapGraphException('GDAP is not enabled or partner credentials are not configured.');
        }

        $tenantId = $this->reconcile->tenantIdFor($client);
        if ($tenantId === null) {
            throw new GdapGraphException('Cannot create GDAP relationship: client has no Entra tenant ID and primary domain did not resolve to a Microsoft tenant.');
        }

        $roleIds = GdapRoleSet::ids();
        GdapRoleSet::assertNoGlobalAdministrator($roleIds);

        $existingNames = $client->gdapRelationships()
            ->pluck('display_name')
            ->filter()
            ->values()
            ->all();

        $displayName = $this->buildDisplayName($client, $existingNames);
        $autoExtend = GdapRoleSet::autoExtendDuration();

        try {
            $created = $this->graph->createRelationship(
                $displayName,
                $tenantId,
                $client->name,
                $roleIds,
                $autoExtend,
            );
        } catch (GdapGraphException $e) {
            if (! in_array($e->statusCode, [400, 409], true)) {
                throw $e;
            }
            $displayName = $this->appendTimestampSuffix($displayName);
            $created = $this->graph->createRelationship(
                $displayName,
                $tenantId,
                $client->name,
                $roleIds,
                $autoExtend,
            );
        }

        $relId = (string) ($created['id'] ?? '');
        if ($relId === '') {
            throw new GdapGraphException('Microsoft Graph did not return a relationship ID when creating the GDAP relationship.');
        }

        $lockResponse = $this->graph->lockForApproval($relId);
        $approvalUrl = $this->graph->approvalUrl($relId);
        $now = Carbon::now();

        $model = GdapRelationship::query()->updateOrCreate(
            ['relationship_id' => $relId],
            [
                'client_id' => $client->id,
                'customer_tenant_id' => $tenantId,
                'display_name' => (string) ($created['display_name'] ?: $displayName),
                'status' => 'approvalPending',
                'duration' => (string) ($created['duration'] ?? config('gdap.duration', 'P730D')),
                'auto_extend_duration' => (string) ($created['auto_extend'] ?? $autoExtend),
                'created_at_graph' => isset($created['created_at']) ? Carbon::parse((string) $created['created_at']) : $now,
                'activated_at_graph' => null,
                'end_at_graph' => null,
                'etag' => $created['etag'] ?? null,
                'roles_json' => $roleIds,
                'access_assignments_json' => [],
                'approval_url' => $approvalUrl,
                'synced_at' => $now,
            ],
        );

        $this->recordAudit(
            client: $client,
            actor: $actor,
            tenantId: $tenantId,
            relationshipId: $relId,
            action: 'create_relationship',
            fromStatus: null,
            toStatus: 'approvalPending',
            requestSummary: [
                'template' => (string) config('gdap.template_name', 'OnIT - Standard GDAP'),
                'display_name' => $model->display_name,
                'duration' => $model->duration,
                'auto_extend_duration' => $model->auto_extend_duration,
                'role_count' => count($roleIds),
            ],
            responseSummary: [
                'relationship_id' => $relId,
                'lock_request_id' => $lockResponse['id'] ?? null,
                'status' => 'approvalPending',
            ],
        );

        $this->activityLog->log('client.gdap_created', $client, [
            'relationship_id' => $relId,
            'display_name' => $model->display_name,
            'status' => 'approvalPending',
        ], $client->id);

        $this->refreshClientSnapshotFromDb($client, $tenantId);

        return $model;
    }

    /**
     * Assign the standard security group(s) (GDAPEngineers) to an existing
     * active relationship, using ONLY roles that actually exist in that
     * relationship.
     *
     * @return array{assigned_role_ids: list<string>, missing_standard_roles: list<string>, assignments_updated: int}
     */
    public function assignStandardGroups(Client $client, GdapRelationship $relationship, ?User $actor = null): array
    {
        if ($relationship->client_id !== $client->id) {
            throw new \InvalidArgumentException('GDAP relationship does not belong to this client.');
        }

        if (! config('services.gdap.enabled') || ! $this->graph->isConfigured()) {
            throw new GdapGraphException('GDAP is not enabled or partner credentials are not configured.');
        }

        $now = Carbon::now();
        $evaluated = $this->assessor->assessRelationship(
            $relationship->toAssessorArray(),
            is_array($relationship->access_assignments_json) ? $relationship->access_assignments_json : [],
            GdapRoleSet::primaryGroupId(),
            GdapRoleSet::ids(),
            $now,
            (int) config('gdap.expiring_amber_days', 60),
            (int) config('gdap.expiring_red_days', 14),
            (int) config('gdap.pending_expiry_days', 90),
        );

        if ($evaluated['effective_status'] !== 'active') {
            throw new GdapGraphException(
                "Cannot assign security groups: relationship status is '{$evaluated['effective_status']}' (must be active and not expired)."
            );
        }

        $assignableRoleIds = GdapRoleSet::intersectStandard($evaluated['role_ids']);
        GdapRoleSet::assertNoGlobalAdministrator($assignableRoleIds);

        if ($assignableRoleIds === []) {
            throw new GdapGraphException(
                'None of the standard GDAP roles exist in this relationship. Create a new standard GDAP relationship instead.'
            );
        }

        $groups = GdapRoleSet::standardGroups();
        if ($groups === []) {
            throw new GdapGraphException('No standard GDAP security group is configured (set GDAP_TECHNICIAN_GROUP_ID).');
        }

        $liveAssignments = $this->graph->listAccessAssignments($relationship->relationship_id);
        $updatedCount = 0;
        $results = [];

        foreach ($groups as $group) {
            $groupId = $group['object_id'];
            $existingActive = null;

            foreach ($liveAssignments as $row) {
                if (
                    strtolower((string) ($row['group_id'] ?? '')) === $groupId
                    && strtolower((string) ($row['status'] ?? '')) === 'active'
                ) {
                    $existingActive = $row;
                    break;
                }
            }

            if ($existingActive !== null) {
                $res = $this->graph->updateAccessAssignment(
                    $relationship->relationship_id,
                    (string) $existingActive['id'],
                    $assignableRoleIds,
                    $existingActive['etag'] ?? null,
                );
                $results[] = ['group' => $group['name'], 'mode' => 'updated', 'status' => $res['status'] ?? 'updating'];
            } else {
                $res = $this->graph->createAccessAssignment(
                    $relationship->relationship_id,
                    $groupId,
                    $assignableRoleIds,
                );
                $results[] = ['group' => $group['name'], 'mode' => 'created', 'status' => $res['status'] ?? 'pending'];
            }
            $updatedCount++;
        }

        // Refresh assignments from Graph so local cache is current.
        $refreshedAssignments = $this->graph->listAccessAssignments($relationship->relationship_id);
        foreach ($refreshedAssignments as &$row) {
            $gid = (string) ($row['group_id'] ?? '');
            if ($gid !== '' && ($row['group_name'] ?? '') === '') {
                $row['group_name'] = $this->graph->resolveGroupDisplayName($gid);
            }
        }
        unset($row);

        $relationship->update([
            'access_assignments_json' => $refreshedAssignments,
            'synced_at' => Carbon::now(),
        ]);

        $missingNames = GdapRoleSet::missingNames($evaluated['role_ids']);

        $this->recordAudit(
            client: $client,
            actor: $actor,
            tenantId: $relationship->customer_tenant_id,
            relationshipId: $relationship->relationship_id,
            action: 'assign_groups',
            fromStatus: $relationship->status,
            toStatus: $relationship->status,
            requestSummary: [
                'groups' => array_column($groups, 'name'),
                'assigned_role_count' => count($assignableRoleIds),
                'missing_standard_role_count' => count($missingNames),
            ],
            responseSummary: [
                'results' => $results,
            ],
        );

        $this->activityLog->log('client.gdap_groups_assigned', $client, [
            'relationship_id' => $relationship->relationship_id,
            'assigned_role_count' => count($assignableRoleIds),
        ], $client->id);

        $this->refreshClientSnapshotFromDb($client, $relationship->customer_tenant_id);

        return [
            'assigned_role_ids' => $assignableRoleIds,
            'missing_standard_roles' => $missingNames,
            'assignments_updated' => $updatedCount,
        ];
    }

    /**
     * Email the customer approval link for a pending GDAP relationship to a
     * client admin contact and record the send in the audit log.
     */
    public function emailApprovalLink(Client $client, GdapRelationship $relationship, string $recipientEmail, User $actor): void
    {
        if ($relationship->client_id !== $client->id) {
            throw new \InvalidArgumentException('GDAP relationship does not belong to this client.');
        }

        $url = $relationship->approval_url;
        if (! is_string($url) || ! str_starts_with($url, 'https://admin.microsoft.com/')) {
            throw new GdapGraphException('This GDAP relationship does not have an active approval link.');
        }

        if (strtolower($relationship->status) !== 'approvalpending') {
            throw new GdapGraphException('Approval links can only be emailed while the relationship is pending approval.');
        }

        $orgName = (string) config('services.portal.organisation_name', 'On IT Technology Partners');
        $templateName = (string) config('gdap.template_name', 'OnIT - Standard GDAP');
        $roleList = implode("\n", array_map(
            static fn (string $id): string => '- '.GdapRoleSet::name($id),
            is_array($relationship->roles_json) ? $relationship->roles_json : GdapRoleSet::ids(),
        ));

        $body = implode("\n\n", [
            "Hello,",
            "{$orgName} has created a Granular Delegated Admin Privileges (GDAP) request ({$templateName}) for {$client->name} so our engineers can support your Microsoft 365 tenant.",
            "Please sign in as a Global Administrator for {$client->name} and approve the request using the Microsoft link below:",
            $url,
            "Relationship name: {$relationship->display_name}\nDuration: {$relationship->duration} (2 years)\nRoles requested:\n{$roleList}",
            "Note: This approval link expires 90 days after creation. If you were not expecting this request, please contact {$orgName} before approving.",
        ]);

        Mail::raw($body, function ($message) use ($recipientEmail, $client, $orgName): void {
            $message->to($recipientEmail)
                ->subject("{$orgName} - Microsoft 365 GDAP approval request for {$client->name}");
        });

        $this->recordAudit(
            client: $client,
            actor: $actor,
            tenantId: $relationship->customer_tenant_id,
            relationshipId: $relationship->relationship_id,
            action: 'email_approval_link',
            fromStatus: $relationship->status,
            toStatus: $relationship->status,
            requestSummary: [
                'recipient_email' => $recipientEmail,
                'display_name' => $relationship->display_name,
            ],
            responseSummary: ['sent' => true],
        );

        $this->activityLog->log('client.gdap_approval_emailed', $client, [
            'relationship_id' => $relationship->relationship_id,
            'recipient_email' => $recipientEmail,
        ], $client->id);
    }

    /**
     * Poll all pending GDAP relationships. Records every status transition and
     * automatically assigns standard security groups once a relationship becomes
     * active.
     *
     * @return array{polled: int, transitioned: int, assigned: int, failed: int}
     */
    public function pollPendingApprovals(): array
    {
        if (! config('services.gdap.enabled') || ! $this->graph->isConfigured()) {
            return ['polled' => 0, 'transitioned' => 0, 'assigned' => 0, 'failed' => 0];
        }

        $pending = GdapRelationship::query()
            ->with('client')
            ->whereIn('status', ['created', 'approvalPending', 'approved', 'activating'])
            ->get();

        $polled = 0;
        $transitioned = 0;
        $assigned = 0;
        $failed = 0;

        foreach ($pending as $relationship) {
            $polled++;
            $client = $relationship->client;
            if ($client === null) {
                continue;
            }

            try {
                $live = $this->graph->getRelationship($relationship->relationship_id);
                $previousStatus = $relationship->status;
                $newStatus = (string) ($live['status'] ?? $previousStatus);

                $relationship->update([
                    'status' => $newStatus,
                    'etag' => $live['etag'] ?? $relationship->etag,
                    'activated_at_graph' => isset($live['activated_at']) ? Carbon::parse((string) $live['activated_at']) : $relationship->activated_at_graph,
                    'end_at_graph' => isset($live['end_at']) ? Carbon::parse((string) $live['end_at']) : $relationship->end_at_graph,
                    'auto_extend_duration' => $live['auto_extend'] ?? $relationship->auto_extend_duration,
                    'approval_url' => strtolower($newStatus) === 'approvalpending'
                        ? $this->graph->approvalUrl($relationship->relationship_id)
                        : null,
                    'synced_at' => Carbon::now(),
                ]);

                if ($previousStatus !== $newStatus) {
                    $transitioned++;
                    $this->recordAudit(
                        client: $client,
                        actor: null,
                        tenantId: $relationship->customer_tenant_id,
                        relationshipId: $relationship->relationship_id,
                        action: 'status_changed',
                        fromStatus: $previousStatus,
                        toStatus: $newStatus,
                        requestSummary: ['source' => 'approval_poller'],
                        responseSummary: ['display_name' => $relationship->display_name],
                    );
                }

                if (strtolower($newStatus) === 'active') {
                    $this->assignStandardGroups($client, $relationship->fresh(), null);
                    $assigned++;
                } else {
                    $this->refreshClientSnapshotFromDb($client, $relationship->customer_tenant_id);
                }
            } catch (\Throwable $e) {
                $failed++;
                Log::warning('GDAP pending approval poll failed', [
                    'client_id' => $client->id,
                    'relationship_id' => $relationship->relationship_id,
                    'error' => mb_substr($e->getMessage(), 0, 300),
                ]);
            }
        }

        return [
            'polled' => $polled,
            'transitioned' => $transitioned,
            'assigned' => $assigned,
            'failed' => $failed,
        ];
    }

    /**
     * Generate a unique relationship display name: OnIT-Std-{shortname}-{yyyymmdd}
     * (max 50 characters per Microsoft Graph API docs).
     *
     * @param  list<string>  $existingNames
     */
    public function buildDisplayName(Client $client, array $existingNames = []): string
    {
        $date = Carbon::now()->format('Ymd');
        $prefix = 'OnIT-Std-';
        $suffix = '-'.$date;
        // Reserve 3 chars for collision suffix (-2, -9) within the 50-char limit.
        $maxShort = 50 - strlen($prefix) - strlen($suffix) - 3;

        $raw = (string) ($client->slug ?: $client->name ?: 'client'.$client->id);
        $short = Str::slug($raw, '');
        $short = preg_replace('/[^a-zA-Z0-9]/', '', $short) ?? '';
        if ($short === '') {
            $short = 'client'.$client->id;
        }
        $short = substr($short, 0, max(1, $maxShort));

        $base = $prefix.$short.$suffix;
        $taken = array_map('strtolower', $existingNames);

        $candidate = $base;
        $n = 2;
        while (in_array(strtolower($candidate), $taken, true) && $n < 10) {
            $candidate = $base.'-'.$n;
            $n++;
        }

        return mb_substr($candidate, 0, 50);
    }

    private function appendTimestampSuffix(string $name): string
    {
        $stamp = '-'.Carbon::now()->format('His');
        $maxBase = 50 - strlen($stamp);

        return mb_substr($name, 0, $maxBase).$stamp;
    }

    private function refreshClientSnapshotFromDb(Client $client, ?string $tenantId): void
    {
        $rows = $client->gdapRelationships()->get();
        $relationships = [];
        $assignmentsByRel = [];

        foreach ($rows as $row) {
            $relationships[] = $row->toAssessorArray();
            $assignmentsByRel[$row->relationship_id] = is_array($row->access_assignments_json)
                ? $row->access_assignments_json
                : [];
        }

        $assessment = $this->assessor->assessTenant(
            $relationships,
            $assignmentsByRel,
            GdapRoleSet::primaryGroupId(),
            GdapRoleSet::ids(),
            Carbon::now(),
        );
        $assessment['customer_tenant_id'] = $tenantId;

        $this->reconcile->persistSnapshot($client, $assessment);
    }

    /**
     * @param  array<string, mixed>  $requestSummary
     * @param  array<string, mixed>  $responseSummary
     */
    private function recordAudit(
        Client $client,
        ?User $actor,
        ?string $tenantId,
        string $relationshipId,
        string $action,
        ?string $fromStatus,
        ?string $toStatus,
        array $requestSummary,
        array $responseSummary,
    ): void {
        GdapAuditLog::query()->create([
            'client_id' => $client->id,
            'user_id' => $actor?->id,
            'customer_tenant_id' => $tenantId,
            'relationship_id' => $relationshipId,
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'request_summary' => $requestSummary,
            'response_summary' => $responseSummary,
            'created_at' => Carbon::now(),
        ]);
    }
}
