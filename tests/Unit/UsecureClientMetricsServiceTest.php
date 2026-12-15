<?php

namespace Tests\Unit;

use App\Jobs\RefreshUsecureMetricsJob;
use App\Models\Client;
use App\Models\User;
use App\Services\Usecure\UsecureClientMetricsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class UsecureClientMetricsServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_refresh_stores_mapped_scalars_and_not_the_raw_payload(): void
    {
        config([
            'services.usecure.enabled' => true,
            'services.usecure.api_url' => 'https://example.test/graphql',
            'services.usecure.api_key' => 'partner-key',
            'services.usecure.summary_query' => 'query ($companyId: ID!) { company(id: $companyId) { riskScore } }',
        ]);

        Http::fake([
            'https://example.test/graphql' => Http::response([
                'data' => [
                    'company' => [
                        'riskScore' => 42,
                        'trainingCompletion' => '80%',
                        'learnerEmail' => 'person@example.com',
                    ],
                ],
            ]),
        ]);

        $client = Client::factory()->create([
            'usecure_company_id' => 'co-1',
            'product_entitlements' => [
                'usecure' => ['entitled' => true],
            ],
        ]);

        $summary = app(UsecureClientMetricsService::class)->refreshAndStore($client);

        $this->assertTrue($summary->fieldsMapped);
        $this->assertSame('42', $summary->riskScore);
        $this->assertSame('80%', $summary->trainingCompletion);
        $this->assertNull($summary->openBreaches);

        $cached = cache(app(UsecureClientMetricsService::class)->cacheKey($client->id));
        $this->assertIsArray($cached);
        $this->assertArrayNotHasKey('learnerEmail', $cached);
        $this->assertStringNotContainsString('person@example.com', (string) json_encode($cached));
        $this->assertContains('riskScore', $cached['field_names']);
    }

    public function test_refresh_fails_closed_until_the_summary_query_is_set(): void
    {
        config([
            'services.usecure.enabled' => true,
            'services.usecure.api_url' => 'https://example.test/graphql',
            'services.usecure.api_key' => 'partner-key',
            'services.usecure.summary_query' => '',
        ]);

        Http::fake();

        $client = Client::factory()->create(['usecure_company_id' => 'co-1']);

        $this->expectExceptionMessage('usecure summary query is not set');
        app(UsecureClientMetricsService::class)->refreshAndStore($client);
    }

    public function test_requester_does_not_queue_a_refresh(): void
    {
        config([
            'services.usecure.enabled' => true,
            'services.usecure.api_url' => 'https://example.test/graphql',
            'services.usecure.api_key' => 'partner-key',
        ]);

        Queue::fake();

        $client = Client::factory()->create([
            'usecure_company_id' => 'co-1',
            'product_entitlements' => [
                'usecure' => ['entitled' => true],
            ],
        ]);
        $requester = User::factory()->create([
            'client_id' => $client->id,
            'role' => \App\Enums\UserRole::ClientRequester,
        ]);

        $summary = app(UsecureClientMetricsService::class)->summaryForClient($client, false, $requester);

        $this->assertFalse($summary->available);
        Queue::assertNothingPushed();
    }

    public function test_sold_mapped_client_queues_when_cold(): void
    {
        config([
            'services.usecure.enabled' => true,
            'services.usecure.api_url' => 'https://example.test/graphql',
            'services.usecure.api_key' => 'partner-key',
            'services.usecure.summary_query' => 'query ($companyId: ID!) { company(id: $companyId) { riskScore } }',
        ]);

        Queue::fake();

        $client = Client::factory()->create([
            'usecure_company_id' => 'co-1',
            'product_entitlements' => [
                'usecure' => ['entitled' => true],
            ],
        ]);

        $summary = app(UsecureClientMetricsService::class)->summaryForClient($client);

        $this->assertTrue($summary->refreshInProgress);
        Queue::assertPushed(RefreshUsecureMetricsJob::class, fn ($job) => $job->clientId === $client->id);
    }

    public function test_probe_sends_nothing_without_credentials(): void
    {
        config([
            'services.usecure.enabled' => false,
            'services.usecure.api_url' => null,
            'services.usecure.api_key' => null,
        ]);

        Http::fake();

        $this->artisan('portal:probe-usecure')->assertSuccessful();
        Http::assertNothingSent();
    }
}
