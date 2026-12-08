<?php

namespace Tests\Unit;

use App\Services\SuperOps\SuperOpsApiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SuperOpsApiClientThrottleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.superops.api_token' => 'api-test-token',
            'services.superops.subdomain' => 'onitltd',
            'services.superops.region' => 'us',
            'services.superops.api_max_requests_per_minute' => 3,
        ]);
        Cache::flush();
    }

    public function test_request_slots_are_consumed_across_calls(): void
    {
        Http::fake([
            'https://api.superops.ai/msp' => Http::response(['data' => ['ok' => true]], 200),
        ]);

        $client = app(SuperOpsApiClient::class);

        $this->assertSame(3, $client->requestSlotsRemaining());
        $client->query('{ ping }');
        $this->assertSame(2, $client->requestSlotsRemaining());
        $client->query('{ ping }');
        $this->assertSame(1, $client->requestSlotsRemaining());
        $client->query('{ ping }');
        $this->assertSame(0, $client->requestSlotsRemaining());
    }

    public function test_manual_refresh_skips_when_shared_budget_nearly_exhausted(): void
    {
        config([
            'services.superops.dashboard_manual_refresh_cooldown_seconds' => 300,
            'services.superops.api_max_requests_per_minute' => 10,
        ]);

        $clientModel = \App\Models\Client::factory()->create([
            'superops_account_id' => '111',
            'product_entitlements' => ['superops' => ['entitled' => true]],
        ]);

        Cache::put('superops.api.request_times', array_fill(0, 10, microtime(true)), now()->addMinute());

        $queued = app(\App\Services\SuperOps\SuperOpsClientMetricsService::class)
            ->queueRefresh($clientModel, respectCooldown: true);

        $this->assertFalse($queued);
    }
}
