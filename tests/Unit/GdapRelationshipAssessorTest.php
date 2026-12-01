<?php

namespace Tests\Unit;

use App\Services\Gdap\GdapRelationshipAssessor;
use App\Services\Gdap\GdapRoleSet;
use Carbon\Carbon;
use Tests\TestCase;

class GdapRelationshipAssessorTest extends TestCase
{
    private GdapRelationshipAssessor $assessor;

    private string $groupId = '8c823fa5-37c0-41a6-b488-b83f6b3c568f';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assessor = new GdapRelationshipAssessor;
    }

    public function test_no_relationship_flags_reseller_only(): void
    {
        $result = $this->assess([]);

        $this->assertSame('missing', $result['status']);
        $this->assertContains('no_relationship', $result['flags']);
        $this->assertSame(0, $result['relationship_count']);
        $this->assertCount(11, $result['missing_roles']);
    }

    public function test_active_relationship_past_end_date_is_flagged_as_expired(): void
    {
        $result = $this->assess([
            $this->relationship([
                'id' => 'rel-stale-active',
                'status' => 'active',
                'end_at' => '2026-11-20T00:00:00Z',
            ]),
        ], [
            'rel-stale-active' => [$this->assignment($this->groupId, GdapRoleSet::ids())],
        ]);

        $this->assertSame('expired', $result['status']);
        $this->assertContains('expired', $result['flags']);
        $this->assertSame('expired', $result['relationships'][0]['effective_status']);
        $this->assertSame('expired', $result['relationships'][0]['expiry_severity']);
        $this->assertLessThan(0, $result['relationships'][0]['days_until_expiry']);
    }

    public function test_expiring_under_14_days_is_red_and_under_60_days_is_amber(): void
    {
        $red = $this->assess([
            $this->relationship([
                'id' => 'rel-red',
                'status' => 'active',
                'end_at' => '2026-12-10T00:00:00Z', // 10 days from 2026-11-30
            ]),
        ], [
            'rel-red' => [$this->assignment($this->groupId, GdapRoleSet::ids())],
        ]);

        $this->assertSame('expiring_red', $red['status']);
        $this->assertContains('expiring_14', $red['flags']);
        $this->assertSame('red', $red['expiry_severity']);
        $this->assertSame(10, $red['days_until_expiry']);

        $amber = $this->assess([
            $this->relationship([
                'id' => 'rel-amber',
                'status' => 'active',
                'end_at' => '2027-01-14T00:00:00Z', // 45 days from 2026-11-30
            ]),
        ], [
            'rel-amber' => [$this->assignment($this->groupId, GdapRoleSet::ids())],
        ]);

        $this->assertSame('expiring_amber', $amber['status']);
        $this->assertContains('expiring_60', $amber['flags']);
        $this->assertSame('amber', $amber['expiry_severity']);
        $this->assertSame(45, $amber['days_until_expiry']);
    }

    public function test_active_with_zero_security_groups_is_flagged_and_assignable(): void
    {
        $result = $this->assess([
            $this->relationship(['id' => 'rel-no-groups']),
        ], [
            'rel-no-groups' => [],
        ]);

        $this->assertSame('unassigned', $result['status']);
        $this->assertContains('no_groups', $result['flags']);
        $this->assertFalse($result['relationships'][0]['has_active_groups']);
        $this->assertTrue($result['relationships'][0]['can_assign_standard_groups']);
    }

    public function test_pending_approval_over_80_days_reports_age_and_warning(): void
    {
        $result = $this->assess([
            $this->relationship([
                'id' => 'rel-pending-82',
                'status' => 'approvalPending',
                'created_at' => '2026-09-09T00:00:00Z', // 82 days before 2026-11-30
                'activated_at' => null,
                'end_at' => null,
            ]),
        ]);

        $this->assertSame('approval_pending', $result['status']);
        $this->assertContains('pending', $result['flags']);
        $this->assertSame(82, $result['pending_days']);
        $this->assertSame(8, $result['relationships'][0]['pending_days_remaining']);
        $this->assertTrue($result['relationships'][0]['pending_expiring_soon']);
        $this->assertStringContainsString('rel-pending-82', (string) $result['approval_url']);
    }

    public function test_missing_standard_roles_are_listed_and_assignable_set_is_intersected(): void
    {
        $subset = array_slice(GdapRoleSet::ids(), 0, 8);

        $result = $this->assess([
            $this->relationship([
                'id' => 'rel-partial-roles',
                'role_ids' => $subset,
            ]),
        ], [
            'rel-partial-roles' => [$this->assignment($this->groupId, $subset)],
        ]);

        $this->assertSame('incomplete', $result['status']);
        $this->assertContains('missing_roles', $result['flags']);
        $this->assertFalse($result['is_standard_role_set']);
        $this->assertCount(3, $result['missing_roles']);
        $this->assertCount(8, $result['relationships'][0]['assignable_standard_role_ids']);
    }

    public function test_multiple_relationships_uses_newest_active_and_returns_all(): void
    {
        $oldExpired = $this->relationship([
            'id' => 'rel-old-expired',
            'display_name' => 'Old Expired',
            'status' => 'expired',
            'activated_at' => '2024-01-01T00:00:00Z',
            'end_at' => '2026-01-01T00:00:00Z',
            'role_ids' => array_slice(GdapRoleSet::ids(), 0, 4),
        ]);
        $olderActive = $this->relationship([
            'id' => 'rel-older-active',
            'display_name' => 'Older Active',
            'status' => 'active',
            'activated_at' => '2025-02-01T00:00:00Z',
            'end_at' => '2026-12-10T00:00:00Z', // red
            'role_ids' => array_slice(GdapRoleSet::ids(), 0, 5),
        ]);
        $newestActive = $this->relationship([
            'id' => 'rel-newest-active',
            'display_name' => 'OnIT-Std-acme-20261101',
            'status' => 'active',
            'activated_at' => '2026-11-01T00:00:00Z',
            'end_at' => '2028-11-01T00:00:00Z',
            'auto_extend' => 'P180D',
            'role_ids' => GdapRoleSet::ids(),
        ]);

        $result = $this->assess(
            [$oldExpired, $olderActive, $newestActive],
            [
                'rel-older-active' => [],
                'rel-newest-active' => [$this->assignment($this->groupId, GdapRoleSet::ids())],
            ],
        );

        $this->assertSame('ready', $result['status']);
        $this->assertSame(['healthy'], $result['flags']);
        $this->assertSame('rel-newest-active', $result['relationship_id']);
        $this->assertSame(3, $result['relationship_count']);
        $this->assertCount(3, $result['relationships']);
    }

    public function test_healthy_active_relationship_with_extra_pending_keeps_healthy_flag(): void
    {
        $active = $this->relationship([
            'id' => 'rel-active',
            'display_name' => 'LHSetup:abc',
            'status' => 'active',
            'activated_at' => '2026-11-29T00:00:00Z',
            'end_at' => '2028-11-29T00:00:00Z',
            'role_ids' => GdapRoleSet::ids(),
        ]);
        $extraPending = $this->relationship([
            'id' => 'rel-pending',
            'display_name' => 'On IT 9 261116',
            'status' => 'approvalPending',
            'created_at' => '2026-11-16T00:00:00Z',
            'activated_at' => null,
            'end_at' => null,
            'role_ids' => array_slice(GdapRoleSet::ids(), 0, 8),
        ]);

        $result = $this->assess(
            [$active, $extraPending],
            ['rel-active' => [$this->assignment($this->groupId, GdapRoleSet::ids())]],
        );

        $this->assertSame('ready', $result['status']);
        $this->assertSame(['healthy', 'pending'], $result['flags']);
    }

    /**
     * @param  list<array<string, mixed>>  $relationships
     * @param  array<string, list<array<string, mixed>>>  $assignments
     * @return array<string, mixed>
     */
    private function assess(array $relationships, array $assignments = []): array
    {
        return $this->assessor->assessTenant(
            $relationships,
            $assignments,
            $this->groupId,
            GdapRoleSet::ids(),
            Carbon::parse('2026-11-30T00:00:00Z'),
        );
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function relationship(array $overrides = []): array
    {
        return array_merge([
            'id' => 'rel-1',
            'etag' => 'W/"e1"',
            'display_name' => 'OnIT-Std-acme-20261130',
            'status' => 'active',
            'role_ids' => GdapRoleSet::ids(),
            'auto_extend' => 'P180D',
            'created_at' => '2026-10-01T00:00:00Z',
            'activated_at' => '2026-10-02T00:00:00Z',
            'end_at' => '2028-10-02T00:00:00Z',
        ], $overrides);
    }

    /**
     * @param  list<string>  $roleIds
     * @return array<string, mixed>
     */
    private function assignment(string $groupId, array $roleIds, string $status = 'active'): array
    {
        return [
            'id' => 'assign-1',
            'etag' => 'W/"a1"',
            'status' => $status,
            'group_id' => $groupId,
            'group_name' => 'GDAPEngineers',
            'role_ids' => $roleIds,
        ];
    }
}
