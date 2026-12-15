<?php

namespace App\Services\Usecure;

use App\Jobs\RefreshUsecureMetricsJob;
use App\Models\Client;
use App\Models\User;
use App\Services\Portal\ClearsOrphanedFeedRefreshFlags;
use App\Services\Portal\ClientVisibilityService;
use App\Services\Portal\PortalFreshnessService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Read-only usecure company summary. Cache holds mapped scalars and field names, never the raw payload.
 */
class UsecureClientMetricsService
{
    use ClearsOrphanedFeedRefreshFlags;

    private const STALE_RETENTION_MINUTES = 1440;

    private const CACHE_VERSION = 'v1';

    private const PREFIX = 'usecure_metrics';

    /**
     * Names we will display if the locked query returns them. The query itself stays in config.
     *
     * @var array<string, list<string>>
     */
    private const FIELD_ALIASES = [
        'risk_score' => ['riskScore', 'risk_score', 'humanRiskScore'],
        'training_completion' => ['trainingCompletion', 'training_completion', 'completionRate'],
        'overdue_training' => ['overdueTraining', 'overdue_training', 'usersOverdue'],
        'phish_fail_rate' => ['phishFailRate', 'phish_fail_rate', 'phishingFailRate'],
        'open_breaches' => ['openBreaches', 'open_breaches', 'breachAlerts', 'openBreachAlerts'],
    ];

    public function __construct(
        private UsecureApiClient $api,
        private ClientVisibilityService $visibility,
    ) {}

    public function isAvailable(): bool
    {
        return $this->api->isConfigured();
    }

    public function cacheKey(int $clientId): string
    {
        return "client:{$clientId}:usecure:".self::CACHE_VERSION;
    }

    public function summaryForClient(
        Client $client,
        bool $manualRefresh = false,
        ?User $viewer = null,
    ): UsecureClientSummary {
        if ($viewer !== null && ! $this->visibility->canViewOrganisationWide($viewer, $client)) {
            return $this->unavailableSummary('Cybersecurity Training figures are available to Client Admins.');
        }

        if (! app(\App\Services\Portal\ClientProductService::class)->isEntitled($client, 'usecure')) {
            return $this->unavailableSummary('usecure is not sold for this organisation.');
        }

        if (! $this->isAvailable()) {
            return $this->unavailableSummary('usecure API is not configured.');
        }

        if (empty($client->usecure_company_id)) {
            return $this->unavailableSummary('usecure is not connected for this organisation.');
        }

        $cacheKey = $this->cacheKey($client->id);
        $cached = Cache::get($cacheKey);

        if (is_array($cached) && ! $manualRefresh) {
            return $this->summaryFromCache($cached);
        }

        $this->queueRefresh($client);

        if (is_array($cached)) {
            return $this->summaryFromCache($cached, refreshInProgress: true);
        }

        return new UsecureClientSummary(
            riskScore: null,
            trainingCompletion: null,
            overdueTraining: null,
            phishFailRate: null,
            openBreaches: null,
            fieldsMapped: false,
            available: false,
            unavailableReason: 'Data has not been synchronised yet.',
            lastRefreshedAt: null,
            isStale: true,
            refreshInProgress: true,
        );
    }

    public function queueRefresh(Client $client, bool $respectCooldown = false): bool
    {
        if (! app(\App\Services\Portal\ClientProductService::class)->shouldRefresh($client, 'usecure')) {
            return false;
        }

        $this->clearOrphanedFeedFlags($client->id, self::PREFIX, 'RefreshUsecureMetricsJob');

        if ($respectCooldown) {
            $cooldownKey = self::PREFIX.'.refresh_cooldown.'.$client->id;
            if (Cache::has($cooldownKey)) {
                return false;
            }
            Cache::put($cooldownKey, true, now()->addSeconds(60));
        }

        if (Cache::has(self::PREFIX.'.refresh_queued.'.$client->id)) {
            return false;
        }

        Cache::put(self::PREFIX.'.refresh_queued.'.$client->id, true, now()->addMinutes(5));
        RefreshUsecureMetricsJob::dispatch($client->id);

        return true;
    }

    public function needsBackgroundRefresh(Client $client): bool
    {
        if (! app(\App\Services\Portal\ClientProductService::class)->shouldRefresh($client, 'usecure')) {
            return false;
        }

        $this->clearOrphanedFeedFlags($client->id, self::PREFIX, 'RefreshUsecureMetricsJob');

        if (Cache::has(self::PREFIX.'.refresh_queued.'.$client->id)) {
            return false;
        }

        $cached = Cache::get($this->cacheKey($client->id));
        if (! is_array($cached) || ! filled($cached['last_refreshed_at'] ?? null)) {
            return true;
        }

        $after = max(0.5, app(PortalFreshnessService::class)->effectiveRequeueMinutes());
        $seconds = max(30, (int) round($after * 60) - 20);

        return Carbon::parse($cached['last_refreshed_at'])->lte(now()->subSeconds($seconds));
    }

    public function refreshAndStore(Client $client): UsecureClientSummary
    {
        $companyId = (string) $client->usecure_company_id;
        $lock = Cache::lock(self::PREFIX.'.refresh.'.$client->id, 300);

        if (! $lock->get()) {
            $cached = Cache::get($this->cacheKey($client->id));
            if (is_array($cached)) {
                return $this->summaryFromCache($cached, refreshInProgress: true);
            }

            return $this->unavailableSummary('usecure refresh is already in progress.');
        }

        try {
            $payload = $this->fetchSummary($companyId);

            Cache::put(
                $this->cacheKey($client->id),
                $payload,
                now()->addMinutes(self::STALE_RETENTION_MINUTES),
            );

            return $this->summaryFromCache($payload);
        } finally {
            Cache::forget(self::PREFIX.'.refresh_queued.'.$client->id);
            $lock->release();
        }
    }

    /**
     * Live read used by the probe. Does not write the dashboard cache.
     *
     * @return array{fields_mapped: bool, field_names: list<string>}
     */
    public function inspectCompany(string $companyId): array
    {
        $payload = $this->fetchSummary($companyId);

        return [
            'fields_mapped' => (bool) $payload['fields_mapped'],
            'field_names' => array_values(array_filter(
                $payload['field_names'],
                static fn ($name): bool => is_string($name) && $name !== '',
            )),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchSummary(string $companyId): array
    {
        $query = trim((string) config('services.usecure.summary_query'));
        if ($query === '') {
            throw new RuntimeException(
                'usecure summary query is not set. Run php artisan portal:probe-usecure, then set USECURE_SUMMARY_QUERY.'
            );
        }

        return $this->mapSummary($this->api->graphql($query, ['companyId' => $companyId]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mapSummary(array $data): array
    {
        $picked = [];
        foreach (self::FIELD_ALIASES as $slot => $aliases) {
            $picked[$slot] = $this->findScalar($data, $aliases, 0);
        }

        return [
            'risk_score' => $picked['risk_score'],
            'training_completion' => $picked['training_completion'],
            'overdue_training' => $picked['overdue_training'],
            'phish_fail_rate' => $picked['phish_fail_rate'],
            'open_breaches' => $picked['open_breaches'],
            'fields_mapped' => collect($picked)->contains(fn ($value): bool => $value !== null),
            'field_names' => array_slice($this->keyNames($data, 0), 0, 40),
            'last_refreshed_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<mixed>  $data
     * @param  list<string>  $aliases
     */
    private function findScalar(array $data, array $aliases, int $depth): ?string
    {
        if ($depth > 4) {
            return null;
        }

        $seen = 0;
        foreach ($data as $key => $value) {
            if (++$seen > 40) {
                break;
            }

            if (is_string($key) && in_array($key, $aliases, true)) {
                $scalar = $this->displayScalar($value);
                if ($scalar !== null) {
                    return $scalar;
                }
            }

            if (is_array($value)) {
                $found = $this->findScalar($value, $aliases, $depth + 1);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<mixed>  $data
     * @return list<string>
     */
    private function keyNames(array $data, int $depth): array
    {
        if ($depth > 3) {
            return [];
        }

        $names = [];
        $seen = 0;
        foreach ($data as $key => $value) {
            if (++$seen > 40) {
                break;
            }
            if (is_string($key)) {
                $names[] = $key;
            }
            if (is_array($value)) {
                $names = array_merge($names, $this->keyNames($value, $depth + 1));
            }
        }

        return array_values(array_unique($names));
    }

    private function displayScalar(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ($value === '' || strlen($value) > 40 || str_contains($value, '@')) {
            return null;
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $cached
     */
    private function summaryFromCache(array $cached, bool $refreshInProgress = false): UsecureClientSummary
    {
        $at = filled($cached['last_refreshed_at'] ?? null)
            ? Carbon::parse((string) $cached['last_refreshed_at'])
            : null;

        return new UsecureClientSummary(
            riskScore: $this->cachedString($cached, 'risk_score'),
            trainingCompletion: $this->cachedString($cached, 'training_completion'),
            overdueTraining: $this->cachedString($cached, 'overdue_training'),
            phishFailRate: $this->cachedString($cached, 'phish_fail_rate'),
            openBreaches: $this->cachedString($cached, 'open_breaches'),
            fieldsMapped: (bool) ($cached['fields_mapped'] ?? false),
            available: true,
            unavailableReason: null,
            lastRefreshedAt: $at,
            isStale: $at === null || $at->lt(now()->subMinutes(self::STALE_RETENTION_MINUTES)),
            refreshInProgress: $refreshInProgress,
        );
    }

    /**
     * @param  array<string, mixed>  $cached
     */
    private function cachedString(array $cached, string $key): ?string
    {
        $value = $cached[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function unavailableSummary(string $reason): UsecureClientSummary
    {
        return new UsecureClientSummary(
            riskScore: null,
            trainingCompletion: null,
            overdueTraining: null,
            phishFailRate: null,
            openBreaches: null,
            fieldsMapped: false,
            available: false,
            unavailableReason: $reason,
            lastRefreshedAt: null,
            isStale: false,
            refreshInProgress: false,
        );
    }
}
