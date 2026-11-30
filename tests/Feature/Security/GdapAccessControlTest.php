<?php

namespace Tests\Feature\Security;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\GdapRelationship;
use App\Models\User;
use App\Services\Gdap\GdapRoleSet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GdapAccessControlTest extends TestCase
{
    use RefreshDatabase;

    private function makeClientWithRel(): array
    {
        $client = Client::factory()->create([
            'entra_tenant_id' => '22222222-2222-2222-2222-222222222222',
        ]);
        $rel = GdapRelationship::query()->create([
            'client_id' => $client->id,
            'customer_tenant_id' => $client->entra_tenant_id,
            'relationship_id' => 'rel-sec-1',
            'display_name' => 'OnIT-Std-sec-20261130',
            'status' => 'active',
            'end_at_graph' => now()->addDays(400),
            'roles_json' => GdapRoleSet::ids(),
        ]);

        return [$client, $rel];
    }

    public function test_client_users_are_blocked_from_every_gdap_endpoint(): void
    {
        [$client, $rel] = $this->makeClientWithRel();

        foreach ([UserRole::ClientAdmin, UserRole::ClientBillingAdmin, UserRole::ClientRequester] as $role) {
            $user = User::factory()->create([
                'client_id' => $client->id,
                'role' => $role,
            ]);

            $this->actingAs($user)->get(route('admin.gdap.index'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.gdap.refresh'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.clients.gdap.show', $client))->assertForbidden();
            $this->actingAs($user)->post(route('admin.clients.gdap.refresh', $client))->assertForbidden();
            $this->actingAs($user)->post(route('admin.clients.gdap.create', $client))->assertForbidden();
            $this->actingAs($user)->post(route('admin.clients.gdap.assign-groups', [$client, $rel]))->assertForbidden();
            $this->actingAs($user)->post(route('admin.clients.gdap.email-approval', [$client, $rel]), [
                'recipient_email' => 'admin@example.com',
            ])->assertForbidden();
        }
    }

    public function test_account_manager_can_view_assigned_gdap_only_and_cannot_run_write_actions(): void
    {
        [$assignedClient, $rel] = $this->makeClientWithRel();
        $unassignedClient = Client::factory()->create(['name' => 'Secret Other Client']);

        $am = User::factory()->create(['role' => UserRole::AccountManager]);
        $am->assignedClients()->attach($assignedClient->id);

        // Read-only overview scoped to assigned clients only.
        $this->actingAs($am)
            ->get(route('admin.gdap.index'))
            ->assertOk()
            ->assertSee($assignedClient->name)
            ->assertDontSee($unassignedClient->name);

        // Can view assigned client's GDAP detail, cannot view unassigned client.
        $this->actingAs($am)->get(route('admin.clients.gdap.show', $assignedClient))->assertOk();
        $this->actingAs($am)->get(route('admin.clients.gdap.show', $unassignedClient))->assertForbidden();

        // Cannot execute manage-gdap write actions even on assigned client.
        $this->actingAs($am)->post(route('admin.gdap.refresh'))->assertForbidden();
        $this->actingAs($am)->post(route('admin.clients.gdap.create', $assignedClient))->assertForbidden();
        $this->actingAs($am)->post(route('admin.clients.gdap.assign-groups', [$assignedClient, $rel]))->assertForbidden();
        $this->actingAs($am)->post(route('admin.clients.gdap.email-approval', [$assignedClient, $rel]), [
            'recipient_email' => 'admin@example.com',
        ])->assertForbidden();
    }

    public function test_super_admin_can_access_overview_and_client_gdap_views(): void
    {
        [$client] = $this->makeClientWithRel();
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);

        $this->actingAs($superAdmin)
            ->get(route('admin.gdap.index'))
            ->assertOk()
            ->assertSee($client->name);

        $this->actingAs($superAdmin)
            ->get(route('admin.clients.gdap.show', $client))
            ->assertOk()
            ->assertSee('OnIT-Std-sec-20261130');
    }
}
