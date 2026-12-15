<?php

namespace App\Services\Portal\Feeds;

use App\Contracts\DashboardFeed;
use App\Models\Client;
use App\Services\Usecure\UsecureClientMetricsService;

class UsecureDashboardFeed implements DashboardFeed
{
    public function __construct(private UsecureClientMetricsService $metrics) {}

    public function key(): string
    {
        return 'usecure';
    }

    public function label(): string
    {
        return 'usecure human risk';
    }

    public function prewarmPriority(): string
    {
        return 'optional';
    }

    public function isAvailable(): bool
    {
        return $this->metrics->isAvailable();
    }

    public function isLinked(Client $client): bool
    {
        return filled($client->usecure_company_id);
    }

    public function summaryForClient(Client $client, bool $manualRefresh = false, ?\App\Models\User $viewer = null): object
    {
        return $this->metrics->summaryForClient($client, $manualRefresh, $viewer);
    }

    public function needsBackgroundRefresh(Client $client): bool
    {
        return $this->metrics->needsBackgroundRefresh($client);
    }

    public function queueRefresh(Client $client, bool $respectCooldown = false): bool
    {
        return $this->metrics->queueRefresh($client, $respectCooldown);
    }

    public function overviewPartial(): ?string
    {
        return 'client-admin.feeds._usecure';
    }

    public function summaryViewVar(): string
    {
        return 'usecureSummary';
    }
}
