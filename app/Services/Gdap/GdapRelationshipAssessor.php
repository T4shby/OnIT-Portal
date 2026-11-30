<?php

namespace App\Services\Gdap;

use Carbon\Carbon;

/**
 * Pure read-only evaluator for GDAP relationships of a customer tenant.
 *
 * Rules:
 * - Past endDateTime is always shown as expired even if Graph still returns status=active.
 * - Expiring under 14 days = red; under 60 days = amber.
 * - Pending approval requests expire after 90 days (warning at 75+ days).
 * - Multiple relationships: tenant status comes from the newest effectively-active
 *   relationship, while every relationship is returned for display.
 */
class GdapRelationshipAssessor
{
    public const AMBER_DAYS = 60;

    public const RED_DAYS = 14;

    public const PENDING_EXPIRY_DAYS = 90;

    public const PENDING_WARNING_DAYS = 75;

    /**
     * Evaluate all relationships for one customer tenant.
     *
     * @param  list<array<string, mixed>>  $relationships
     * @param  array<string, list<array<string, mixed>>>  $assignmentsByRelationshipId
     * @param  list<string>|null  $standardRoleIds
     * @return array<string, mixed>
     */
    public function assessTenant(
        array $relationships,
        array $assignmentsByRelationshipId,
        string $standardGroupId,
        ?array $standardRoleIds = null,
        ?\DateTimeInterface $now = null,
        ?int $amberDays = null,
        ?int $redDays = null,
        ?int $pendingExpiryDays = null,
    ): array {
        $nowCarbon = $now !== null
            ? Carbon::instance(\DateTimeImmutable::createFromInterface($now))
            : Carbon::now();
        $standardRoleIds = $standardRoleIds ?? GdapRoleSet::ids();
        $amberDays = $amberDays ?? (int) config('gdap.expiring_amber_days', self::AMBER_DAYS);
        $redDays = $redDays ?? (int) config('gdap.expiring_red_days', self::RED_DAYS);
        $pendingExpiryDays = $pendingExpiryDays ?? (int) config('gdap.pending_expiry_days', self::PENDING_EXPIRY_DAYS);
        $standardGroupId = strtolower(trim($standardGroupId));

        $evaluated = [];
        foreach ($relationships as $rel) {
            $relId = (string) ($rel['id'] ?? '');
            $assignments = $assignmentsByRelationshipId[$relId] ?? ($rel['assignments'] ?? []);
            $evaluated[] = $this->assessRelationship(
                $rel,
                is_array($assignments) ? $assignments : [],
                $standardGroupId,
                $standardRoleIds,
                $nowCarbon,
                $amberDays,
                $redDays,
                $pendingExpiryDays,
            );
        }

        // Sort: effectively active (newest first), then in-flight pending, then expired/terminated.
        usort($evaluated, function (array $a, array $b): int {
            $rank = static function (array $item): int {
                return match ($item['effective_status']) {
                    'active' => 0,
                    'approval_pending', 'created', 'approved', 'activating' => 1,
                    'expired' => 2,
                    default => 3,
                };
            };

            $ra = $rank($a);
            $rb = $rank($b);
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }

            $keyA = (string) ($a['activated_at'] ?? $a['created_at'] ?? $a['end_at'] ?? '');
            $keyB = (string) ($b['activated_at'] ?? $b['created_at'] ?? $b['end_at'] ?? '');

            return strcmp($keyB, $keyA);
        });

        $activeList = array_values(array_filter(
            $evaluated,
            static fn (array $r): bool => $r['effective_status'] === 'active',
        ));
        $pendingList = array_values(array_filter(
            $evaluated,
            static fn (array $r): bool => in_array($r['effective_status'], ['created', 'approval_pending', 'approved', 'activating'], true),
        ));
        $expiredList = array_values(array_filter(
            $evaluated,
            static fn (array $r): bool => $r['effective_status'] === 'expired',
        ));

        $flags = [];

        if ($evaluated === []) {
            return [
                'status' => 'missing',
                'flags' => ['no_relationship'],
                'blocks_connect' => false,
                'primary' => null,
                'relationships' => [],
                'relationship_count' => 0,
                'relationship_id' => null,
                'display_name' => null,
                'relationship_status' => null,
                'end_at' => null,
                'days_until_expiry' => null,
                'expiry_severity' => null,
                'auto_extend' => false,
                'access_assigned' => false,
                'is_standard_role_set' => false,
                'approval_url' => null,
                'pending_days' => null,
                'missing_roles' => GdapRoleSet::missingNames([]),
                'summary' => 'No GDAP relationship found (reseller relationship only).',
            ];
        }

        if ($activeList !== []) {
            // Newest active relationship drives tenant status.
            $primary = $activeList[0];

            if ($primary['expiry_severity'] === 'red') {
                $flags[] = 'expiring_14';
            } elseif ($primary['expiry_severity'] === 'amber') {
                $flags[] = 'expiring_60';
            }

            if (! $primary['has_active_groups']) {
                $flags[] = 'no_groups';
            } elseif (! $primary['standard_group_fully_assigned']) {
                $flags[] = 'partial_groups';
            }

            if (! $primary['is_standard_role_set']) {
                $flags[] = 'missing_roles';
            }

            if ($pendingList !== []) {
                $flags[] = 'pending';
            }

            if ($flags === []) {
                $flags[] = 'healthy';
            }

            // Primary status priority: no_groups -> missing_roles -> expiring_red -> expiring_amber -> ready
            if (! $primary['has_active_groups'] || ! $primary['standard_group_fully_assigned']) {
                $status = 'unassigned';
            } elseif (! $primary['is_standard_role_set']) {
                $status = 'incomplete';
            } elseif ($primary['expiry_severity'] === 'red') {
                $status = 'expiring_red';
            } elseif ($primary['expiry_severity'] === 'amber') {
                $status = 'expiring_amber';
            } else {
                $status = 'ready';
            }

            $summaryParts = [];
            if (! $primary['has_active_groups']) {
                $summaryParts[] = 'Active relationship has no security groups assigned (no technician can use it).';
            } elseif (! $primary['standard_group_fully_assigned']) {
                $summaryParts[] = 'Standard security group is missing some roles in this relationship.';
            }
            if (! $primary['is_standard_role_set']) {
                $summaryParts[] = 'Missing '.count($primary['missing_standard_roles']).' standard role(s): '.implode(', ', $primary['missing_standard_roles']).'.';
            }
            if ($primary['expiry_severity'] === 'red') {
                $summaryParts[] = 'Expires in '.$primary['days_until_expiry'].' day(s).';
            } elseif ($primary['expiry_severity'] === 'amber') {
                $summaryParts[] = 'Expires in '.$primary['days_until_expiry'].' day(s).';
            }
            if ($summaryParts === []) {
                $summaryParts[] = $primary['auto_extend_enabled']
                    ? 'On standard GDAP role set, security group assigned, auto-extend on (P180D).'
                    : 'On standard GDAP role set and security group assigned.';
            }

            $pendingPrimary = $pendingList[0] ?? null;

            return [
                'status' => $status,
                'flags' => array_values(array_unique($flags)),
                'blocks_connect' => false,
                'primary' => $primary,
                'relationships' => $evaluated,
                'relationship_count' => count($evaluated),
                'relationship_id' => $primary['id'],
                'display_name' => $primary['display_name'],
                'relationship_status' => $primary['effective_status'],
                'end_at' => $primary['end_at'],
                'days_until_expiry' => $primary['days_until_expiry'],
                'expiry_severity' => $primary['expiry_severity'],
                'auto_extend' => $primary['auto_extend_enabled'],
                'access_assigned' => $primary['standard_group_fully_assigned'],
                'is_standard_role_set' => $primary['is_standard_role_set'],
                'approval_url' => $pendingPrimary['approval_url'] ?? null,
                'pending_days' => $pendingPrimary['pending_days'] ?? null,
                'missing_roles' => $primary['missing_standard_roles'],
                'summary' => implode(' ', $summaryParts),
            ];
        }

        if ($pendingList !== []) {
            $primary = $pendingList[0];
            $flags[] = 'pending';
            if ($expiredList !== []) {
                $flags[] = 'expired';
            }

            $pendingDays = $primary['pending_days'];
            $summary = $pendingDays !== null
                ? "Pending customer approval for {$pendingDays} day(s) (requests expire after {$pendingExpiryDays} days)."
                : 'Waiting for customer Global Admin approval.';

            return [
                'status' => 'approval_pending',
                'flags' => array_values(array_unique($flags)),
                'blocks_connect' => false,
                'primary' => $primary,
                'relationships' => $evaluated,
                'relationship_count' => count($evaluated),
                'relationship_id' => $primary['id'],
                'display_name' => $primary['display_name'],
                'relationship_status' => $primary['effective_status'],
                'end_at' => $primary['end_at'],
                'days_until_expiry' => null,
                'expiry_severity' => null,
                'auto_extend' => $primary['auto_extend_enabled'],
                'access_assigned' => false,
                'is_standard_role_set' => $primary['is_standard_role_set'],
                'approval_url' => $primary['approval_url'],
                'pending_days' => $pendingDays,
                'missing_roles' => $primary['missing_standard_roles'],
                'summary' => $summary,
            ];
        }

        // Only expired or terminated relationships remain.
        $primary = $evaluated[0];
        $flags[] = 'expired';

        return [
            'status' => 'expired',
            'flags' => $flags,
            'blocks_connect' => false,
            'primary' => $primary,
            'relationships' => $evaluated,
            'relationship_count' => count($evaluated),
            'relationship_id' => $primary['id'],
            'display_name' => $primary['display_name'],
            'relationship_status' => 'expired',
            'end_at' => $primary['end_at'],
            'days_until_expiry' => $primary['days_until_expiry'],
            'expiry_severity' => 'expired',
            'auto_extend' => false,
            'access_assigned' => false,
            'is_standard_role_set' => $primary['is_standard_role_set'],
            'approval_url' => null,
            'pending_days' => null,
            'missing_roles' => $primary['missing_standard_roles'],
            'summary' => 'GDAP relationship has expired. Create a new standard GDAP relationship to restore access.',
        ];
    }

    /**
     * Evaluate a single GDAP relationship and its access assignments.
     *
     * @param  array<string, mixed>  $rel
     * @param  list<array<string, mixed>>  $assignments
     * @param  list<string>  $standardRoleIds
     * @return array<string, mixed>
     */
    public function assessRelationship(
        array $rel,
        array $assignments,
        string $standardGroupId,
        array $standardRoleIds,
        Carbon $now,
        int $amberDays,
        int $redDays,
        int $pendingExpiryDays,
    ): array {
        $rawStatus = strtolower(trim((string) ($rel['status'] ?? '')));
        $endAt = isset($rel['end_at']) && is_string($rel['end_at']) && $rel['end_at'] !== '' ? $rel['end_at'] : null;
        $createdAt = isset($rel['created_at']) && is_string($rel['created_at']) && $rel['created_at'] !== '' ? $rel['created_at'] : null;
        $activatedAt = isset($rel['activated_at']) && is_string($rel['activated_at']) && $rel['activated_at'] !== '' ? $rel['activated_at'] : null;

        $endCarbon = $this->parseDate($endAt, 'endDateTime');
        $createdCarbon = $this->parseDate($createdAt, 'createdDateTime');

        $daysUntilExpiry = $endCarbon !== null ? (int) floor($now->diffInSeconds($endCarbon, false) / 86400) : null;
        $isPastEnd = $endCarbon !== null && $endCarbon->lessThanOrEqualTo($now);

        // Past expiry is ALWAYS shown as expired even if Graph still returns active.
        if (in_array($rawStatus, ['expired', 'expiring'], true) || ($rawStatus === 'active' && $isPastEnd)) {
            $effectiveStatus = 'expired';
        } elseif ($rawStatus === 'approvalpending') {
            $effectiveStatus = 'approval_pending';
        } elseif (in_array($rawStatus, ['terminationrequested', 'terminating', 'terminated'], true)) {
            $effectiveStatus = 'terminated';
        } else {
            $effectiveStatus = $rawStatus !== '' ? $rawStatus : 'unknown';
        }

        $expirySeverity = null;
        if ($effectiveStatus === 'expired') {
            $expirySeverity = 'expired';
        } elseif ($effectiveStatus === 'active' && $daysUntilExpiry !== null) {
            if ($daysUntilExpiry < $redDays) {
                $expirySeverity = 'red';
            } elseif ($daysUntilExpiry < $amberDays) {
                $expirySeverity = 'amber';
            } else {
                $expirySeverity = 'ok';
            }
        }

        $pendingDays = null;
        $pendingDaysRemaining = null;
        $pendingExpiringSoon = false;
        if (in_array($effectiveStatus, ['created', 'approval_pending', 'approved', 'activating'], true) && $createdCarbon !== null) {
            $pendingDays = max(0, (int) floor($createdCarbon->diffInSeconds($now, false) / 86400));
            $pendingDaysRemaining = max(0, $pendingExpiryDays - $pendingDays);
            $pendingExpiringSoon = $pendingDays >= (int) config('gdap.pending_warning_days', self::PENDING_WARNING_DAYS);
        }

        $roleIds = array_values(array_unique(array_map(
            static fn (string $id): string => strtolower(trim($id)),
            array_filter($rel['role_ids'] ?? [], 'is_string'),
        )));

        $roleNames = array_map(static fn (string $id): string => GdapRoleSet::name($id), $roleIds);
        $missingRoleIds = array_values(array_filter(
            array_map('strtolower', $standardRoleIds),
            static fn (string $id): bool => ! in_array($id, $roleIds, true),
        ));
        $missingRoleNames = array_map(static fn (string $id): string => GdapRoleSet::name($id), $missingRoleIds);
        $assignableStandardRoleIds = array_values(array_filter(
            array_map('strtolower', $standardRoleIds),
            static fn (string $id): bool => in_array($id, $roleIds, true),
        ));
        $isStandardRoleSet = $missingRoleIds === [];
        $hasGlobalAdmin = GdapRoleSet::containsGlobalAdmin($roleIds);
        $autoExtendEnabled = strtoupper((string) ($rel['auto_extend'] ?? '')) === 'P180D';

        $normalizedAssignments = [];
        $activeAssignments = [];
        $ourActiveAssignment = null;
        $ourPendingAssignment = null;

        foreach ($assignments as $row) {
            if (! is_array($row)) {
                continue;
            }
            $aGroupId = strtolower(trim((string) ($row['group_id'] ?? '')));
            $aStatus = strtolower(trim((string) ($row['status'] ?? '')));
            $aRoleIds = array_values(array_unique(array_map(
                static fn (string $id): string => strtolower(trim($id)),
                array_filter($row['role_ids'] ?? [], 'is_string'),
            )));
            $item = [
                'id' => (string) ($row['id'] ?? ''),
                'etag' => $row['etag'] ?? null,
                'status' => $aStatus,
                'group_id' => $aGroupId,
                'group_name' => trim((string) ($row['group_name'] ?? '')) ?: $aGroupId,
                'role_ids' => $aRoleIds,
                'role_names' => array_map(static fn (string $id): string => GdapRoleSet::name($id), $aRoleIds),
            ];
            $normalizedAssignments[] = $item;

            if ($aStatus === 'active') {
                $activeAssignments[] = $item;
                if ($standardGroupId !== '' && $aGroupId === $standardGroupId) {
                    $ourActiveAssignment = $item;
                }
            } elseif ($aStatus === 'pending' && $standardGroupId !== '' && $aGroupId === $standardGroupId) {
                $ourPendingAssignment = $item;
            }
        }

        $hasActiveGroups = $activeAssignments !== [];
        $standardGroupFullyAssigned = $ourActiveAssignment !== null
            && $assignableStandardRoleIds !== []
            && GdapRoleSet::covers($ourActiveAssignment['role_ids'], $assignableStandardRoleIds);

        $standardGroupMissingRoleIds = [];
        if ($ourActiveAssignment !== null) {
            $standardGroupMissingRoleIds = array_values(array_filter(
                $assignableStandardRoleIds,
                static fn (string $id): bool => ! in_array($id, $ourActiveAssignment['role_ids'], true),
            ));
        } else {
            $standardGroupMissingRoleIds = $assignableStandardRoleIds;
        }

        $canAssignStandardGroups = $effectiveStatus === 'active'
            && $assignableStandardRoleIds !== []
            && ! $standardGroupFullyAssigned
            && $ourPendingAssignment === null;

        $relId = (string) ($rel['id'] ?? '');
        $approvalUrl = $effectiveStatus === 'approval_pending' && $relId !== ''
            ? 'https://admin.microsoft.com/AdminPortal/Home#/partners/invitation/granularAdminRelationships/'.$relId
            : null;

        return [
            'id' => $relId,
            'etag' => $rel['etag'] ?? null,
            'display_name' => (string) ($rel['display_name'] ?? ''),
            'raw_status' => (string) ($rel['status'] ?? ''),
            'effective_status' => $effectiveStatus,
            'created_at' => $createdAt,
            'activated_at' => $activatedAt,
            'end_at' => $endAt,
            'duration' => $rel['duration'] ?? null,
            'auto_extend' => (string) ($rel['auto_extend'] ?? ''),
            'auto_extend_enabled' => $autoExtendEnabled,
            'days_until_expiry' => $daysUntilExpiry,
            'expiry_severity' => $expirySeverity,
            'pending_days' => $pendingDays,
            'pending_days_remaining' => $pendingDaysRemaining,
            'pending_expiring_soon' => $pendingExpiringSoon,
            'role_ids' => $roleIds,
            'role_names' => $roleNames,
            'missing_standard_role_ids' => $missingRoleIds,
            'missing_standard_roles' => $missingRoleNames,
            'assignable_standard_role_ids' => $assignableStandardRoleIds,
            'is_standard_role_set' => $isStandardRoleSet,
            'has_global_admin' => $hasGlobalAdmin,
            'assignments' => $normalizedAssignments,
            'has_active_groups' => $hasActiveGroups,
            'standard_group_assigned' => $ourActiveAssignment !== null,
            'standard_group_fully_assigned' => $standardGroupFullyAssigned,
            'standard_group_pending' => $ourPendingAssignment !== null,
            'standard_group_missing_roles' => array_map(static fn (string $id): string => GdapRoleSet::name($id), $standardGroupMissingRoleIds),
            'standard_group_assignment' => $ourActiveAssignment,
            'can_assign_standard_groups' => $canAssignStandardGroups,
            'approval_url' => $approvalUrl,
        ];
    }

    private function parseDate(?string $value, string $field): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable $e) {
            throw new \RuntimeException(
                "Invalid GDAP relationship {$field} value '{$value}': {$e->getMessage()}",
                0,
                $e,
            );
        }
    }
}
