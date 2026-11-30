<?php

namespace Tests\Unit;

use App\Models\Client;
use App\Models\GdapAuditLog;
use App\Models\GdapRelationship;
use App\Services\Gdap\GdapReconcileService;
use App\Services\Gdap\GdapRoleSet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GdapReconcileServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $partnerTenant = '11111111-1111-1111-1111-111111111111';

    private string $customerTenant = '22222222-2222-2222-2222-222222222222';

    private string $groupId = '8c823fa5-37c0-41a6-b488-b83f6b3c568f';

    private function enableGdap(): void
    {
        config([
            'services.gdap.enabled' => true,
            'services.gdap.partner_tenant_id' => $this->partnerTenant,
            'services.gdap.client_id' => 'partner-app',
            'services.gdap.client_secret' => 'partner-secret',
            'services.gdap.technician_group_id' => $this->groupId,
        ]);
    }

    public function test_disabled_sync_does_not_call_microsoft(): void
    {
        config(['services.gdap.enabled' => false]);
        Client::factory()->create(['entra_tenant_id' => $this->customerTenant]);
        Http::fake();

        $result = app(GdapReconcileService::class)->auditAll();

        $this->assertSame(['checked' => 0, 'failed' => 0], $result);
        Http::assertNothingSent();
    }

    public function test_sync_is_read_only_and_persists_all_relationships(): void
    {
        $this->enableGdap();
        $client = Client::factory()->create([
            'name' => 'Acme Ltd',
            'entra_tenant_id' => $this->customerTenant,
        ]);

        Http::fake([
            'https://login.microsoftonline.com/*/oauth2/v2.0/token' => Http::response(['access_token' => 'tok']),
            'https://graph.microsoft.com/v1.0/tenantRelationships/delegatedAdminRelationships?*' => Http::response([
                'value' => [
                    [
                        'id' => 'rel-active-1',
                        'displayName' => 'OnIT-Std-acme-20261101',
                        'status' => 'active',
                        'duration' => 'P730D',
                        'autoExtendDuration' => 'P180D',
                        'createdDateTime' => now()->subDays(30)->toIso8601String(),
                        'activatedDateTime' => now()->subDays(29)->toIso8601String(),
                        'endDateTime' => now()->addDays(700)->toIso8601String(),
                        'customer' => ['tenantId' => $this->customerTenant],
                        'accessDetails' => ['unifiedRoles' => $this->graphRoles(GdapRoleSet::ids())],
                    ],
                ],
            ]),
            'https://graph.microsoft.com/v1.0/tenantRelationships/delegatedAdminRelationships/rel-active-1/accessAssignments*' => Http::response([
                'value' => [],
            ]),
        ]);

        app(GdapReconcileService::class)->auditAll($client->id);

        $this->assertDatabaseHas('gdap_relationships', [
            'client_id' => $client->id,
            'relationship_id' => 'rel-active-1',
            'status' => 'active',
        ]);

        $snapshot = $client->fresh()->gdap_snapshot;
        $this->assertSame('unassigned', $snapshot['status']);
        $this->assertContains('no_groups', $snapshot['flags']);
        $this->assertFalse($snapshot['blocks_connect']);

        // Read-only sync must NEVER POST or PATCH to Graph relationships/assignments.
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'graph.microsoft.com')
            && in_array($request->method(), ['POST', 'PATCH', 'DELETE'], true));
    }

    public function test_sync_logs_status_transition_when_relationship_changes(): void
    {
        $this->enableGdap();
        $client = Client::factory()->create(['entra_tenant_id' => $this->customerTenant]);

        GdapRelationship::query()->create([
            'client_id' => $client->id,
            'customer_tenant_id' => $this->customerTenant,
            'relationship_id' => 'rel-transition',
            'display_name' => 'OnIT-Std-acme-20261101',
            'status' => 'approvalPending',
            'roles_json' => GdapRoleSet::ids(),
        ]);

        Http::fake([
            'https://login.microsoftonline.com/*/oauth2/v2.0/token' => Http::response(['access_token' => 'tok']),
            'https://graph.microsoft.com/v1.0/tenantRelationships/delegatedAdminRelationships?*' => Http::response([
                'value' => [[
                    'id' => 'rel-transition',
                    'displayName' => 'OnIT-Std-acme-20261101',
                    'status' => 'active',
                    'autoExtendDuration' => 'P180D',
                    'endDateTime' => now()->addDays(720)->toIso8601String(),
                    'customer' => ['tenantId' => $this->customerTenant],
                    'accessDetails' => ['unifiedRoles' => $this->graphRoles(GdapRoleSet::ids())],
                ]],
            ]),
            'https://graph.microsoft.com/v1.0/tenantRelationships/delegatedAdminRelationships/rel-transition/accessAssignments*' => Http::response([
                'value' => [[
                    'id' => 'assign-1',
                    'status' => 'active',
                    'accessContainer' => ['accessContainerId' => $this->groupId],
                    'accessDetails' => ['unifiedRoles' => $this->graphRoles(GdapRoleSet::ids())],
                ]],
            ]),
        ]);

        app(GdapReconcileService::class)->auditAll($client->id);

        $this->assertDatabaseHas('gdap_audit_logs', [
            'client_id' => $client->id,
            'relationship_id' => 'rel-transition',
            'action' => 'status_changed',
            'from_status' => 'approvalPending',
            'to_status' => 'active',
        ]);
        $this->assertSame('ready', $client->fresh()->gdap_snapshot['status']);
    }

    public function test_unknown_domain_marks_needs_tenant(): void
    {
        $this->enableGdap();
        $client = Client::factory()->create([
            'entra_tenant_id' => null,
            'primary_domain' => 'not-microsoft.example',
        ]);

        Http::fake([
            'https://login.microsoftonline.com/not-microsoft.example/*' => Http::response([], 400),
            'https://login.microsoftonline.com/*/oauth2/v2.0/token' => Http::response(['access_token' => 'tok']),
            'https://graph.microsoft.com/v1.0/tenantRelationships/delegatedAdminRelationships?*' => Http::response(['value' => []]),
        ]);

        app(GdapReconcileService::class)->auditAll($client->id);

        $snapshot = $client->fresh()->gdap_snapshot;
        $this->assertSame('needs_tenant', $snapshot['status']);
        $this->assertFalse($snapshot['blocks_connect']);
        $this->assertSame(0, GdapAuditLog::query()->count());
    }

    /**
     * @param  list<string>  $ids
     * @return list<array{roleDefinitionId: string}>
     */
    private function graphRoles(array $ids): array
    {
        return array_map(fn (string $id): array => ['roleDefinitionId' => $id], $ids);
    }
}
