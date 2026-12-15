<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\User;
use App\Services\Portal\ClientActivityFeedService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class GlanceDashboardActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_malformed_activity_timestamp_does_not_500_the_home_page(): void
    {
        \Illuminate\Support\Facades\Http::fake();
        \Illuminate\Support\Facades\Bus::fake();

        config([
            'services.entra_sync.client_id' => 'test-client',
            'services.entra_sync.client_secret' => 'test-secret',
            'services.superops.api_token' => 'token',
            'services.superops.subdomain' => 'onitltd',
        ]);

        $client = Client::factory()->create([
            'entra_tenant_id' => '11111111-1111-1111-1111-111111111111',
            'superops_account_id' => '123456789',
        ]);
        $user = User::factory()->create(['client_id' => $client->id, 'role' => UserRole::ClientAdmin]);

        $feed = Mockery::mock(ClientActivityFeedService::class);
        $feed->shouldReceive('recentFor')->andReturn([
            ['at' => 'not-a-date-from-superops', 'source' => 'support', 'title' => 'Broken date ticket', 'detail' => 'x', 'href' => '/support/1', 'actions' => []],
            [
                'at' => now()->toIso8601String(),
                'source' => 'security',
                'title' => 'Good date ticket',
                'detail' => 'We are investigating a security case',
                'href' => null,
                'actions' => [
                    ['title' => 'We isolated a device', 'badge' => 'Completed'],
                ],
            ],
        ]);
        $this->app->instance(ClientActivityFeedService::class, $feed);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('What we have done for you')
            ->assertSee('Broken date ticket')
            ->assertSee('Good date ticket')
            ->assertSee('This week')
            ->assertSee('This month')
            ->assertSee('We isolated a device')
            ->assertSee('Completed')
            ->assertSee('data-range-btn', false)
            ->assertSee('onit-activity', false);
    }

    public function test_client_home_hides_sla_target_scare_copy_while_paused(): void
    {
        \Illuminate\Support\Facades\Http::fake();
        \Illuminate\Support\Facades\Bus::fake();

        config([
            'services.entra_sync.client_id' => 'test-client',
            'services.entra_sync.client_secret' => 'test-secret',
            'services.superops.api_token' => 'token',
            'services.superops.subdomain' => 'onitltd',
        ]);

        $client = Client::factory()->create([
            'entra_tenant_id' => '11111111-1111-1111-1111-111111111111',
            'superops_account_id' => '123456789',
            'product_entitlements' => [
                'superops' => ['entitled' => true],
                'huntress' => ['entitled' => true],
            ],
            'huntress_organization_id' => 'org-1',
        ]);
        $user = User::factory()->create(['client_id' => $client->id, 'role' => UserRole::ClientAdmin]);

        \Illuminate\Support\Facades\Cache::put('client:'.$client->id.':superops-dashboard:v7', [
            'assets_total' => 25,
            'assets_online' => 20,
            'assets_offline' => 5,
            'open_tickets_total' => 7,
            'waiting_on_client_total' => 0,
            'tickets_closed' => ['mtd' => 11, 'prev_month' => 6],
            'sla_met_percent' => 91,
            'sla_sample_size' => 11,
            'sla_met_percent_prev_month' => 83,
            'open_tickets_table' => [],
            'closed_tickets_table' => [],
            'last_refreshed_at' => now()->toIso8601String(),
        ], now()->addHour());

        \Illuminate\Support\Facades\Cache::put('client:'.$client->id.':huntress-security:v1', [
            'agents_total' => 24,
            'agents_unresponsive' => 0,
            'open_incidents' => 0,
            'resolved_incidents' => 2,
            'edr_isolated_agents' => 0,
            'last_refreshed_at' => now()->toIso8601String(),
        ], now()->addHour());

        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();

        if (! \App\Services\Portal\ClientHomeOverviewService::SHOW_SLA_TARGETS) {
            $response
                ->assertDontSee('short of the 95% target')
                ->assertDontSee('Resolved on time')
                ->assertDontSee('agreed time');
        }
    }
}
