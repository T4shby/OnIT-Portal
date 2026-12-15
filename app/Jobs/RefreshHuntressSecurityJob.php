<?php

namespace App\Jobs;

use App\Models\Client;
use App\Services\Huntress\HuntressClientMetricsService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class RefreshHuntressSecurityJob implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 4;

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

    /**
     * Space retries so a Huntress gateway blip can clear between attempts.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 120, 300];
    }

    public function handle(HuntressClientMetricsService $metrics): void
    {
        $client = Client::query()->find($this->clientId);

        if ($client === null || empty($client->huntress_organization_id)) {
            Cache::forget('huntress_security.refresh_queued.'.$this->clientId);
            Cache::forget('huntress_security.refresh_started.'.$this->clientId);

            return;
        }

        $started = microtime(true);
        Cache::put('huntress_security.refresh_started.'.$client->id, now()->toIso8601String(), now()->addMinutes(30));

        try {
            $metrics->refreshAndStore($client);

            Cache::put('huntress_security.last_result.'.$client->id, [
                'success' => true,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'finished_at' => now()->toIso8601String(),
            ], now()->addDay());
        } catch (\Throwable $e) {
            Cache::put('huntress_security.last_result.'.$client->id, [
                'success' => false,
                'error' => $e->getMessage(),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'finished_at' => now()->toIso8601String(),
            ], now()->addDay());

            if ($this->isTransientUpstreamFailure($e) && $this->attempts() < $this->tries) {
                $delay = max(60, 60 * $this->attempts());
                Log::warning('Background Huntress security refresh transient failure; releasing for retry', [
                    'client_id' => $client->id,
                    'attempt' => $this->attempts(),
                    'release_after_seconds' => $delay,
                    'error' => $e->getMessage(),
                ]);
                $this->release($delay);

                return;
            }

            Log::error('Background Huntress security refresh failed', [
                'client_id' => $client->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        } finally {
            Cache::forget('huntress_security.refresh_queued.'.$client->id);
            Cache::forget('huntress_security.refresh_started.'.$client->id);
        }
    }

    public function failed(?\Throwable $exception): void
    {
        Cache::forget('huntress_security.refresh_queued.'.$this->clientId);
        Cache::forget('huntress_security.refresh_started.'.$this->clientId);
    }

    private function isTransientUpstreamFailure(\Throwable $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'status code 502')
            || str_contains($message, 'status code 503')
            || str_contains($message, 'status code 504')
            || str_contains($message, 'bad gateway')
            || str_contains($message, 'service unavailable')
            || str_contains($message, 'timed out')
            || str_contains($message, 'timeout')
            || str_contains($message, 'curl error 28');
    }
}
