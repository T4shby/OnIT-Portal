<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Jobs\AuditGdapRelationshipsJob;
use App\Models\Client;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GdapOnboardingGateTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_and_approval_poll_commands_are_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events());

        $this->assertTrue(
            $events->contains(fn ($event): bool => str_contains((string) $event->command, 'portal:audit-gdap'))
        );
        $this->assertTrue(
            $events->contains(fn ($event): bool => str_contains((string) $event->command, 'portal:poll-gdap-approvals'))
        );
    }

    public function test_connect_stays_available_while_gdap_is_off(): void
    {
        config([
            'services.gdap.enabled' => false,
            'services.entra_sync.client_id' => 'portal-app',
            'services.entra_sync.client_secret' => 'portal-secret',
        ]);

        $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $client = Client::factory()->create([
            'entra_tenant_id' => null,
            'primary_domain' => 'acme.test',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.clients.edit', $client))
            ->assertOk()
            ->assertSee('Connect Microsoft tenant')
            ->assertDontSee('GDAP details');
    }

    public function test_edit_client_shows_gdap_strip_with_details_link_without_blocking_connect(): void
    {
        config([
            'services.gdap.enabled' => true,
            'services.gdap.partner_tenant_id' => '11111111-1111-1111-1111-111111111111',
            'services.gdap.client_id' => 'partner-app',
            'services.gdap.client_secret' => 'partner-secret',
            'services.entra_sync.client_id' => 'portal-app',
            'services.entra_sync.client_secret' => 'portal-secret',
        ]);

        $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $client = Client::factory()->create([
            'entra_tenant_id' => null,
            'primary_domain' => 'acme.test',
            'gdap_snapshot' => [
                'status' => 'approval_pending',
                'blocks_connect' => false,
                'summary' => 'Pending customer approval for 5 day(s).',
                'approval_url' => 'https://admin.microsoft.com/AdminPortal/Home#/partners/invitation/granularAdminRelationships/rel-9',
            ],
        ]);

        $this->actingAs($admin)
            ->get(route('admin.clients.edit', $client))
            ->assertOk()
            ->assertSee('GDAP details')
            ->assertSee('Open GDAP approval')
            ->assertSee('Connect Microsoft tenant')
            ->assertDontSee('Connect stays blocked until GDAP is active');
    }

    public function test_integration_health_lists_clients_waiting_on_approval(): void
    {
        config([
            'services.gdap.enabled' => true,
            'services.gdap.partner_tenant_id' => '11111111-1111-1111-1111-111111111111',
            'services.gdap.client_id' => 'partner-app',
            'services.gdap.client_secret' => 'partner-secret',
        ]);

        $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        Client::factory()->create([
            'name' => 'Waiting Co',
            'gdap_snapshot' => [
                'status' => 'approval_pending',
                'blocks_connect' => false,
                'summary' => 'Pending customer approval for 3 day(s).',
            ],
        ]);

        $this->actingAs($admin)
            ->get(route('admin.integration-health.index'))
            ->assertOk()
            ->assertSee('Waiting Co')
            ->assertSee('Pending approval');
    }

    public function test_refresh_gdap_queues_sync_for_that_client(): void
    {
        Queue::fake();
        config(['services.gdap.enabled' => true]);

        $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $client = Client::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.clients.gdap.refresh', $client))
            ->assertRedirect(route('admin.clients.edit', $client));

        Queue::assertPushed(AuditGdapRelationshipsJob::class, fn ($job): bool => $job->clientId === $client->id);
    }
}
