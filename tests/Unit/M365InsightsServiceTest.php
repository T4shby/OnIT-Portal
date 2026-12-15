<?php

namespace Tests\Unit;

use App\Models\Client;
use App\Services\EntraSync\MicrosoftGraphClient;
use App\Services\M365\M365DirectorySnapshot;
use App\Services\M365\M365InsightsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class M365InsightsServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'services.entra_sync.client_id' => 'client-id',
            'services.entra_sync.client_secret' => 'client-secret',
        ]);
    }

    public function test_refresh_builds_license_inventory_and_reuses_directory_snapshot(): void
    {
        $client = Client::factory()->create([
            'entra_tenant_id' => '11111111-1111-1111-1111-111111111111',
        ]);

        Cache::put('m365_directory.client.'.$client->id, new M365DirectorySnapshot(
            collect([
                ['type' => 'user'],
                ['type' => 'user'],
                ['type' => 'shared_mailbox'],
            ]),
            collect(),
            now(),
        ));

        Http::fake([
            'https://login.microsoftonline.com/*' => Http::response(['access_token' => 'token']),
            'https://graph.microsoft.com/v1.0/subscribedSkus*' => Http::response([
                'value' => [
                    [
                        'skuId' => 'sku-1',
                        'skuPartNumber' => 'M365_BUSINESS_PREMIUM',
                        'consumedUnits' => 12,
                        'prepaidUnits' => ['enabled' => 15],
                        'appliesTo' => 'User',
                        'capabilityStatus' => 'Enabled',
                    ],
                    [
                        'skuId' => 'sku-2',
                        'skuPartNumber' => 'ENTERPRISEPACK',
                        'consumedUnits' => 8,
                        'prepaidUnits' => ['enabled' => 10],
                        'appliesTo' => 'User',
                        'capabilityStatus' => 'Enabled',
                    ],
                    [
                        'skuId' => 'sku-3',
                        'skuPartNumber' => 'DISABLED_SKU',
                        'consumedUnits' => 50,
                        'prepaidUnits' => ['enabled' => 50],
                        'appliesTo' => 'User',
                        'capabilityStatus' => 'Suspended',
                    ],
                    [
                        'skuId' => 'sku-4',
                        'skuPartNumber' => 'COMPANY_SKU',
                        'consumedUnits' => 1,
                        'prepaidUnits' => ['enabled' => 1],
                        'appliesTo' => 'Company',
                        'capabilityStatus' => 'Enabled',
                    ],
                ],
            ]),
        ]);

        $summary = (new M365InsightsService(new MicrosoftGraphClient))->refreshAndStore($client);

        $this->assertSame(2, $summary->licensedUserCount);
        $this->assertSame(25, $summary->totalSeatsPurchased);
        $this->assertSame(20, $summary->totalSeatsAssigned);
        $this->assertSame(80.0, $summary->overallUtilizationPct);
        $this->assertSame('M365_BUSINESS_PREMIUM', $summary->topSkus[0]['skuPartNumber']);
        $this->assertSame('Microsoft 365 Business Premium', $summary->topSkus[0]['displayName']);
        $this->assertTrue($summary->hasData());

        Http::assertNotSent(fn (Request $request): bool => str_starts_with(
            $request->url(),
            'https://graph.microsoft.com/v1.0/users',
        ));
        Http::assertSent(function (Request $request): bool {
            return str_starts_with($request->url(), 'https://graph.microsoft.com/v1.0/subscribedSkus')
                && str_contains(urldecode($request->url()), '$select=skuId,skuPartNumber,consumedUnits,prepaidUnits,appliesTo,capabilityStatus');
        });
    }

    public function test_refresh_counts_licensed_users_from_graph_when_directory_cache_is_missing(): void
    {
        $client = Client::factory()->create([
            'entra_tenant_id' => '22222222-2222-2222-2222-222222222222',
        ]);

        Http::fake([
            'https://login.microsoftonline.com/*' => Http::response(['access_token' => 'token']),
            'https://graph.microsoft.com/v1.0/subscribedSkus*' => Http::response(['value' => []]),
            'https://graph.microsoft.com/v1.0/users*' => Http::response([
                'value' => [
                    [
                        'id' => 'licensed-user',
                        'accountEnabled' => true,
                        'assignedLicenses' => [['skuId' => 'sku-1']],
                    ],
                    [
                        'id' => 'unlicensed-user',
                        'accountEnabled' => true,
                        'assignedLicenses' => [],
                    ],
                ],
            ]),
        ]);

        $summary = (new M365InsightsService(new MicrosoftGraphClient))->refreshAndStore($client);

        $this->assertSame(1, $summary->licensedUserCount);
        $this->assertSame(0, $summary->totalSeatsPurchased);
        $this->assertSame(0.0, $summary->overallUtilizationPct);
    }

    public function test_free_bulk_skus_do_not_skew_overall_utilisation(): void
    {
        $client = Client::factory()->create([
            'entra_tenant_id' => '33333333-3333-3333-3333-333333333333',
        ]);

        Cache::put('m365_directory.client.'.$client->id, new M365DirectorySnapshot(
            collect([['type' => 'user'], ['type' => 'user']]),
            collect(),
            now(),
        ));

        Http::fake([
            'https://login.microsoftonline.com/*' => Http::response(['access_token' => 'token']),
            'https://graph.microsoft.com/v1.0/subscribedSkus*' => Http::response([
                'value' => [
                    [
                        'skuId' => 'sku-spb',
                        'skuPartNumber' => 'SPB',
                        'consumedUnits' => 21,
                        'prepaidUnits' => ['enabled' => 21],
                        'appliesTo' => 'User',
                        'capabilityStatus' => 'Enabled',
                    ],
                    [
                        'skuId' => 'sku-flow',
                        'skuPartNumber' => 'FLOW_FREE',
                        'consumedUnits' => 12,
                        'prepaidUnits' => ['enabled' => 1_000_000],
                        'appliesTo' => 'User',
                        'capabilityStatus' => 'Enabled',
                    ],
                    [
                        'skuId' => 'sku-exch',
                        'skuPartNumber' => 'EXCHANGESTANDARD',
                        'consumedUnits' => 12,
                        'prepaidUnits' => ['enabled' => 12],
                        'appliesTo' => 'User',
                        'capabilityStatus' => 'Enabled',
                    ],
                    [
                        'skuId' => 'sku-o365',
                        'skuPartNumber' => 'O365_BUSINESS_PREMIUM',
                        'consumedUnits' => 4,
                        'prepaidUnits' => ['enabled' => 4],
                        'appliesTo' => 'User',
                        'capabilityStatus' => 'Enabled',
                    ],
                ],
            ]),
        ]);

        $summary = (new M365InsightsService(new MicrosoftGraphClient))->refreshAndStore($client);

        // 21 + 12 + 4 paid seats (FLOW_FREE excluded)
        $this->assertSame(37, $summary->totalSeatsPurchased);
        $this->assertSame(37, $summary->totalSeatsAssigned);
        $this->assertSame(100.0, $summary->overallUtilizationPct);

        // Two Business Premium Graph SKUs share a marketing name - disambiguate with part number.
        $this->assertSame('Microsoft 365 Business Premium · SPB', $summary->topSkus[0]['displayName']);
        $this->assertSame('Exchange Online (Plan 1)', $summary->topSkus[1]['displayName']);

        $flow = collect($summary->topSkus)->firstWhere('skuPartNumber', 'FLOW_FREE');
        $this->assertNotNull($flow);
        $this->assertSame('Power Automate Free', $flow['displayName']);
        $this->assertFalse($flow['countsTowardUtilisation']);
    }

    public function test_preview_madeira_pool_excluded_from_utilisation(): void
    {
        $client = Client::factory()->create([
            'entra_tenant_id' => '11111111-1111-1111-1111-111111111111',
        ]);

        Http::fake([
            'https://login.microsoftonline.com/*/oauth2/v2.0/token' => Http::response([
                'access_token' => 'token',
                'expires_in' => 3600,
            ]),
            'https://graph.microsoft.com/v1.0/subscribedSkus*' => Http::response([
                'value' => [
                    [
                        'skuId' => 'sku-spb',
                        'skuPartNumber' => 'SPB',
                        'consumedUnits' => 21,
                        'prepaidUnits' => ['enabled' => 21],
                        'appliesTo' => 'User',
                        'capabilityStatus' => 'Enabled',
                    ],
                    [
                        'skuId' => 'sku-madeira',
                        'skuPartNumber' => 'PROJECT_MADEIRA_PREVIEW_IW_SKU',
                        'consumedUnits' => 2,
                        'prepaidUnits' => ['enabled' => 10_000],
                        'appliesTo' => 'User',
                        'capabilityStatus' => 'Enabled',
                    ],
                ],
            ]),
            'https://graph.microsoft.com/v1.0/users*' => Http::response(['value' => [], '@odata.count' => 21]),
        ]);

        $summary = (new M365InsightsService(new MicrosoftGraphClient))->refreshAndStore($client);

        $this->assertSame(21, $summary->totalSeatsPurchased);
        $this->assertSame(21, $summary->totalSeatsAssigned);
        $this->assertSame(100.0, $summary->overallUtilizationPct);

        $madeira = collect($summary->topSkus)->firstWhere('skuPartNumber', 'PROJECT_MADEIRA_PREVIEW_IW_SKU');
        $this->assertNotNull($madeira);
        $this->assertFalse($madeira['countsTowardUtilisation']);
    }

    public function test_sharepoint_usage_502_is_soft_miss_and_licences_still_store(): void
    {
        $client = Client::factory()->create([
            'entra_tenant_id' => '44444444-4444-4444-4444-444444444444',
        ]);

        Cache::put('m365_directory.client.'.$client->id, new M365DirectorySnapshot(
            collect([['type' => 'user']]),
            collect(),
            now(),
        ));

        Http::fake([
            'https://login.microsoftonline.com/*' => Http::response(['access_token' => 'token']),
            'https://graph.microsoft.com/v1.0/subscribedSkus*' => Http::response([
                'value' => [[
                    'skuId' => 'sku-1',
                    'skuPartNumber' => 'M365_BUSINESS_PREMIUM',
                    'consumedUnits' => 3,
                    'prepaidUnits' => ['enabled' => 5],
                    'appliesTo' => 'User',
                    'capabilityStatus' => 'Enabled',
                ]],
            ]),
            'https://graph.microsoft.com/v1.0/security/secureScores*' => Http::response(['value' => []], 200),
            'https://graph.microsoft.com/v1.0/reports/authenticationMethods/userRegistrationDetails*' => Http::response(['value' => []], 200),
            'https://graph.microsoft.com/v1.0/reports/getSharePointSiteUsageDetail*' => Http::response([
                'error' => ['code' => 'badGateway', 'message' => 'The request could not be completed.'],
            ], 502),
        ]);

        $summary = (new M365InsightsService(new MicrosoftGraphClient))->refreshAndStore($client);

        $this->assertSame(5, $summary->totalSeatsPurchased);
        $this->assertSame(3, $summary->totalSeatsAssigned);
        $this->assertNull($summary->sharePointUsedBytes);
        $this->assertNull($summary->sharePointAllocatedBytes);
        $this->assertNull($summary->sharePointSiteCount);
        $this->assertTrue($summary->hasData());
    }

    public function test_secure_scores_connection_timeout_is_soft_miss_and_licences_still_store(): void
    {
        $client = Client::factory()->create([
            'entra_tenant_id' => '55555555-5555-5555-5555-555555555555',
        ]);

        Cache::put('m365_directory.client.'.$client->id, new M365DirectorySnapshot(
            collect([['type' => 'user']]),
            collect(),
            now(),
        ));

        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            if (str_contains($request->url(), 'login.microsoftonline.com')) {
                return Http::response(['access_token' => 'token']);
            }

            if (str_contains($request->url(), 'subscribedSkus')) {
                return Http::response([
                    'value' => [[
                        'skuId' => 'sku-1',
                        'skuPartNumber' => 'M365_BUSINESS_PREMIUM',
                        'consumedUnits' => 4,
                        'prepaidUnits' => ['enabled' => 6],
                        'appliesTo' => 'User',
                        'capabilityStatus' => 'Enabled',
                    ]],
                ]);
            }

            if (str_contains($request->url(), 'secureScores')) {
                throw new \Illuminate\Http\Client\ConnectionException(
                    'cURL error 28: Operation timed out after 30004 milliseconds with 0 bytes received'
                );
            }

            if (str_contains($request->url(), 'userRegistrationDetails')) {
                return Http::response(['value' => []], 200);
            }

            if (str_contains($request->url(), 'getSharePointSiteUsageDetail')) {
                return Http::response("Site Id,Storage Used (Byte),Storage Allocated (Byte)\n", 200);
            }

            return Http::response(['value' => []], 200);
        });

        $summary = (new M365InsightsService(new MicrosoftGraphClient))->refreshAndStore($client);

        $this->assertSame(6, $summary->totalSeatsPurchased);
        $this->assertSame(4, $summary->totalSeatsAssigned);
        $this->assertNull($summary->secureScorePct);
        $this->assertTrue($summary->hasData());
    }
}
