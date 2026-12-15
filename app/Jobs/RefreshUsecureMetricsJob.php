<?php

namespace App\Jobs;

use App\Models\Client;
use App\Services\Usecure\UsecureClientMetricsService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class RefreshUsecureMetricsJob implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public int $uniqueFor = 300;

    public function __construct(public int $clientId)
    {
        $this->onQueue('high');
    }

    public function uniqueId(): string
    {
        return (string) $this->clientId;
    }

    public function handle(UsecureClientMetricsService $metrics): void
    {
        $client = Client::query()->find($this->clientId);

        if ($client === null || empty($client->usecure_company_id)) {
            Cache::forget('usecure_metrics.refresh_queued.'.$this->clientId);
            Cache::forget('usecure_metrics.refresh_started.'.$this->clientId);

            return;
        }

        $started = microtime(true);
        Cache::put('usecure_metrics.refresh_started.'.$client->id, now()->toIso8601String(), now()->addMinutes(30));

        try {
            $metrics->refreshAndStore($client);

            Cache::put('usecure_metrics.last_result.'.$client->id, [
                'success' => true,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'finished_at' => now()->toIso8601String(),
            ], now()->addDay());
        } catch (\Throwable $e) {
            Log::warning('Background usecure refresh failed', [
                'client_id' => $client->id,
                'error' => $e->getMessage(),
            ]);

            Cache::put('usecure_metrics.last_result.'.$client->id, [
                'success' => false,
                'error' => $e->getMessage(),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'finished_at' => now()->toIso8601String(),
            ], now()->addDay());

            throw $e;
        } finally {
            Cache::forget('usecure_metrics.refresh_queued.'.$client->id);
            Cache::forget('usecure_metrics.refresh_started.'.$client->id);
        }
    }

    public function failed(?\Throwable $exception): void
    {
        Cache::forget('usecure_metrics.refresh_queued.'.$this->clientId);
        Cache::forget('usecure_metrics.refresh_started.'.$this->clientId);
    }
}
