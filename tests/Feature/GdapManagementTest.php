<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\GdapAuditLog;
use App\Models\GdapRelationship;
use App\Models\User;
use App\Services\Gdap\GdapManagementService;
use App\Services\Gdap\GdapRoleSet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class GdapManagementTest extends TestCase
{
    use RefreshDatabase;

    private string $partnerTenant = '11111111-1111-1111-1111-111111111111';

    private string $customerTenant = '22222222-2222-2222-2222-222222222222';

    private string $groupId = '8c823fa5-37c0-41a6-b488-b83f6b3c568f';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gdap.enabled' => true,
            'services.gdap.partner_tenant_id' => $this->partnerTenant,
            'services.gdap.client_id' => 'partner-app',
            'services.gdap.client_secret' => 'partner-secret',
            'services.gdap.technician_group_id' => $this->groupId,
        ]);
    }

    public function test_super_admin_can_assign_standard_groups_intersecting_existing_roles_only(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $client = Client::factory()->create([
            'name' => 'Acme Ltd',
            'entra_tenant_id' => $this->customerTenant,
        ]);

        // Existing active relationship has only 6 of the 11 standard roles.
        $partialRoles = array_slice(GdapRoleSet::ids(), 0, 6);
        $rel = GdapRelationship::query()->create([
            'client_id' => $client->id,
            'customer_tenant_id' => $this->customerTenant,
            'relationship_id' => 'rel-partial',
            'display_name' => 'Legacy GDAP',
            'status' => 'active',
            'activated_at_graph' => now()->subDays(10),
            'end_at_graph' => now()->addDays(400),
            'roles_json' => $partialRoles,
            'access_assignments_json' => [],
        ]);

        Http::fake([
            'https://login.microsoftonline.com/*/oauth2/v2.0/token' => Http::response(['access_token' => 'tok']),
            'https://graph.microsoft.com/v1.0/tenantRelationships/delegatedAdminRelationships/rel-partial/accessAssignments*' => Http::sequence()
                ->push(['value' => []])
                ->push([
                    'id' => 'assign-new',
                    'status' => 'active',
                    'accessContainer' => ['accessContainerId' => $this->groupId],
                    'accessDetails' => ['unifiedRoles' => array_map(fn ($id) => ['roleDefinitionId' => $id], $partialRoles)],
                ], 201)
                ->push([
                    'value' => [[
                        'id' => 'assign-new',
                        'status' => 'active',
                        'accessContainer' => ['accessContainerId' => $this->groupId],
                        'accessDetails' => ['unifiedRoles' => array_map(fn ($id) => ['roleDefinitionId' => $id], $partialRoles)],
                    ]],
                ]),
        ]);

        $response = $this->actingAs($superAdmin)
            ->post(route('admin.clients.gdap.assign-groups', [$client, $rel]));

        $response->assertRedirect(route('admin.clients.gdap.show', $client));
        $response->assertSessionHas('warning');

        // Verify POST only sent the 6 roles present in the relationship.
        Http::assertSent(function (Request $request) use ($partialRoles): bool {
            if ($request->method() !== 'POST' || ! str_contains($request->url(), '/rel-partial/accessAssignments')) {
                return false;
            }
            $sentRoles = array_column($request->data()['accessDetails']['unifiedRoles'] ?? [], 'roleDefinitionId');

            return count($sentRoles) === 6
                && $sentRoles === $partialRoles
                && ($request->data()['accessContainer']['accessContainerId'] ?? null) === $this->groupId;
        });

        $this->assertDatabaseHas('gdap_audit_logs', [
            'client_id' => $client->id,
            'user_id' => $superAdmin->id,
            'relationship_id' => 'rel-partial',
            'action' => 'assign_groups',
        ]);
    }

    public function test_super_admin_can_create_standard_relationship_and_leave_old_one_untouched(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $client = Client::factory()->create([
            'name' => 'Acme Engineering Ltd',
            'slug' => 'acme-engineering',
            'entra_tenant_id' => $this->customerTenant,
        ]);

        // Existing expiring relationship must NOT be terminated or modified.
        GdapRelationship::query()->create([
            'client_id' => $client->id,
            'customer_tenant_id' => $this->customerTenant,
            'relationship_id' => 'rel-old',
            'display_name' => 'Old Relationship',
            'status' => 'active',
            'end_at_graph' => now()->addDays(10),
            'roles_json' => array_slice(GdapRoleSet::ids(), 0, 5),
        ]);

        Http::fake([
            'https://login.microsoftonline.com/*/oauth2/v2.0/token' => Http::response(['access_token' => 'tok']),
            'https://graph.microsoft.com/v1.0/tenantRelationships/delegatedAdminRelationships' => Http::response([
                'id' => 'rel-new-730',
                'displayName' => 'OnIT-Std-acmeengineering-'.now()->format('Ymd'),
                'status' => 'created',
                'duration' => 'P730D',
                'autoExtendDuration' => 'P180D',
                'createdDateTime' => now()->toIso8601String(),
                'customer' => ['tenantId' => $this->customerTenant],
                'accessDetails' => ['unifiedRoles' => array_map(fn ($id) => ['roleDefinitionId' => $id], GdapRoleSet::ids())],
            ], 201),
            'https://graph.microsoft.com/v1.0/tenantRelationships/delegatedAdminRelationships/rel-new-730/requests' => Http::response([
                'id' => 'req-lock-1',
                'action' => 'lockForApproval',
                'status' => 'created',
            ], 201),
        ]);

        $response = $this->actingAs($superAdmin)
            ->post(route('admin.clients.gdap.create', $client));

        $response->assertRedirect(route('admin.clients.gdap.show', $client));
        $response->assertSessionHas('success');

        // Confirm POST created 730d relationship with all 11 roles and <=50 char display name.
        Http::assertSent(function (Request $request): bool {
            if ($request->method() !== 'POST' || $request->url() !== 'https://graph.microsoft.com/v1.0/tenantRelationships/delegatedAdminRelationships') {
                return false;
            }
            $data = $request->data();
            $roles = array_column($data['accessDetails']['unifiedRoles'] ?? [], 'roleDefinitionId');

            return str_starts_with((string) ($data['displayName'] ?? ''), 'OnIT-Std-')
                && strlen((string) ($data['displayName'] ?? '')) <= 50
                && ($data['duration'] ?? null) === 'P730D'
                && ($data['autoExtendDuration'] ?? null) === 'P180D'
                && count($roles) === 11
                && ! in_array(GdapRoleSet::GLOBAL_ADMINISTRATOR, $roles, true);
        });

        // Confirm lockForApproval was called and old relationship was NOT touched.
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains($request->url(), '/rel-new-730/requests')
            && ($request->data()['action'] ?? null) === 'lockForApproval');
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'rel-old'));

        $this->assertDatabaseHas('gdap_relationships', [
            'client_id' => $client->id,
            'relationship_id' => 'rel-new-730',
            'status' => 'approvalPending',
        ]);
        $this->assertDatabaseHas('gdap_relationships', [
            'client_id' => $client->id,
            'relationship_id' => 'rel-old',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('gdap_audit_logs', [
            'client_id' => $client->id,
            'user_id' => $superAdmin->id,
            'relationship_id' => 'rel-new-730',
            'action' => 'create_relationship',
            'to_status' => 'approvalPending',
        ]);
    }

    public function test_super_admin_can_email_approval_link_and_poller_auto_assigns_on_activation(): void
    {
        Mail::fake();

        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $client = Client::factory()->create([
            'name' => 'Acme Ltd',
            'entra_tenant_id' => $this->customerTenant,
        ]);

        $rel = GdapRelationship::query()->create([
            'client_id' => $client->id,
            'customer_tenant_id' => $this->customerTenant,
            'relationship_id' => 'rel-poll-1',
            'display_name' => 'OnIT-Std-acme-20261130',
            'status' => 'approvalPending',
            'duration' => 'P730D',
            'roles_json' => GdapRoleSet::ids(),
            'approval_url' => 'https://admin.microsoft.com/AdminPortal/Home#/partners/invitation/granularAdminRelationships/rel-poll-1',
        ]);

        $this->actingAs($superAdmin)
            ->post(route('admin.clients.gdap.email-approval', [$client, $rel]), [
                'recipient_email' => 'itlead@acme.test',
            ])
            ->assertRedirect(route('admin.clients.gdap.show', $client))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('gdap_audit_logs', [
            'client_id' => $client->id,
            'user_id' => $superAdmin->id,
            'relationship_id' => 'rel-poll-1',
            'action' => 'email_approval_link',
        ]);

        // Now simulate customer approval -> Graph returns status=active -> poller auto-assigns GDAPEngineers.
        Http::fake([
            'https://login.microsoftonline.com/*/oauth2/v2.0/token' => Http::response(['access_token' => 'tok']),
            'https://graph.microsoft.com/v1.0/tenantRelationships/delegatedAdminRelationships/rel-poll-1' => Http::response([
                'id' => 'rel-poll-1',
                'displayName' => 'OnIT-Std-acme-20261130',
                'status' => 'active',
                'autoExtendDuration' => 'P180D',
                'activatedDateTime' => now()->toIso8601String(),
                'endDateTime' => now()->addDays(730)->toIso8601String(),
                'customer' => ['tenantId' => $this->customerTenant],
                'accessDetails' => ['unifiedRoles' => array_map(fn ($id) => ['roleDefinitionId' => $id], GdapRoleSet::ids())],
            ]),
            'https://graph.microsoft.com/v1.0/tenantRelationships/delegatedAdminRelationships/rel-poll-1/accessAssignments*' => Http::sequence()
                ->push(['value' => []])
                ->push([
                    'id' => 'assign-auto-1',
                    'status' => 'active',
                    'accessContainer' => ['accessContainerId' => $this->groupId],
                    'accessDetails' => ['unifiedRoles' => array_map(fn ($id) => ['roleDefinitionId' => $id], GdapRoleSet::ids())],
                ], 201)
                ->push([
                    'value' => [[
                        'id' => 'assign-auto-1',
                        'status' => 'active',
                        'accessContainer' => ['accessContainerId' => $this->groupId],
                        'accessDetails' => ['unifiedRoles' => array_map(fn ($id) => ['roleDefinitionId' => $id], GdapRoleSet::ids())],
                    ]],
                ]),
        ]);

        $summary = app(GdapManagementService::class)->pollPendingApprovals();

        $this->assertSame(1, $summary['polled']);
        $this->assertSame(1, $summary['transitioned']);
        $this->assertSame(1, $summary['assigned']);
        $this->assertSame(0, $summary['failed']);
        $this->assertSame('ready', $client->fresh()->gdap_snapshot['status']);

        $this->assertDatabaseHas('gdap_audit_logs', [
            'relationship_id' => 'rel-poll-1',
            'action' => 'status_changed',
            'from_status' => 'approvalPending',
            'to_status' => 'active',
        ]);
        $this->assertDatabaseHas('gdap_audit_logs', [
            'relationship_id' => 'rel-poll-1',
            'action' => 'assign_groups',
        ]);

        // Ensure no secrets/tokens ever appear in audit logs.
        $allLogs = json_encode(GdapAuditLog::query()->get()->toArray());
        $this->assertStringNotContainsString('partner-secret', (string) $allLogs);
        $this->assertStringNotContainsString('Bearer', (string) $allLogs);
    }
}
