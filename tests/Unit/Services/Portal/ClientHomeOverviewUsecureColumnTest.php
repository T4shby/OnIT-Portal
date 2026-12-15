<?php

namespace Tests\Unit\Services\Portal;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\User;
use App\Services\Portal\ClientHomeOverviewService;
use App\Services\Portal\ClientProductService;
use App\Services\Usecure\UsecureClientSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

class ClientHomeOverviewUsecureColumnTest extends TestCase
{
    use RefreshDatabase;

    public function test_usecure_not_sold_shows_as_add_on_for_client_admin(): void
    {
        $client = Client::factory()->create([
            'product_entitlements' => [
                ClientProductService::KEY_USECURE => ['entitled' => false],
            ],
        ]);
        $admin = User::factory()->create(['role' => UserRole::ClientAdmin, 'client_id' => $client->id]);

        $method = new ReflectionMethod(ClientHomeOverviewService::class, 'usecureColumn');
        $method->setAccessible(true);
        $column = $method->invoke(app(ClientHomeOverviewService::class), $client, $admin, null, true);

        $this->assertSame('usecure', $column['key']);
        $this->assertSame('Cybersecurity Training', $column['title']);
        $this->assertSame('not_sold', $column['state']);
        $this->assertSame('Add-on', $column['status_label']);
    }

    public function test_usecure_live_summary_maps_metrics(): void
    {
        config([
            'services.usecure.enabled' => true,
            'services.usecure.api_url' => 'https://example.test',
            'services.usecure.api_key' => 'key',
            'services.usecure.summary_query' => 'query { company }',
        ]);

        $client = Client::factory()->create([
            'usecure_company_id' => 'co-1',
            'product_entitlements' => [
                ClientProductService::KEY_USECURE => ['entitled' => true],
            ],
        ]);
        $admin = User::factory()->create(['role' => UserRole::ClientAdmin, 'client_id' => $client->id]);

        $summary = new UsecureClientSummary(
            riskScore: '42',
            trainingCompletion: '88%',
            overdueTraining: '1',
            phishFailRate: '3%',
            openBreaches: '0',
            fieldsMapped: true,
            available: true,
            unavailableReason: null,
            lastRefreshedAt: now(),
            isStale: false,
            refreshInProgress: false,
        );

        $method = new ReflectionMethod(ClientHomeOverviewService::class, 'usecureColumn');
        $method->setAccessible(true);
        $column = $method->invoke(app(ClientHomeOverviewService::class), $client, $admin, $summary, true);

        $this->assertSame('live', $column['state']);
        $this->assertSame('warn', $column['tone']);
        $labels = collect($column['metrics'])->pluck('label')->all();
        $this->assertContains('Risk score', $labels);
        $this->assertContains('Training complete', $labels);
    }
}
