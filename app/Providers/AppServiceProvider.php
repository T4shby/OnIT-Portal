<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Services\Portal\DashboardFeedRegistry::class, function ($app) {
            return new \App\Services\Portal\DashboardFeedRegistry([
                // Order = System health tile order (overview partials only).
                $app->make(\App\Services\Portal\Feeds\SuperOpsDashboardFeed::class),
                $app->make(\App\Services\Portal\Feeds\HuntressDashboardFeed::class),
                $app->make(\App\Services\Portal\Feeds\DropsuiteDashboardFeed::class),
                $app->make(\App\Services\Portal\Feeds\UsecureDashboardFeed::class),
                $app->make(\App\Services\Portal\Feeds\M365InsightsDashboardFeed::class),
                // Prewarm-only (no overview tile - own Microsoft 365 page).
                $app->make(\App\Services\Portal\Feeds\M365DirectoryDashboardFeed::class),
            ]);
        });
    }

    public function boot(): void
    {
        if (app()->isProduction()) {
            $this->assertProductionConfig();
            URL::forceScheme('https');
            URL::forceRootUrl((string) config('app.url'));
        }

        RateLimiter::for('auth-callback', function (Request $request) {
            return Limit::perMinute(6)->by($request->ip());
        });

        RateLimiter::for('integrations-launch', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('entra-sync', function (Request $request) {
            // ThrottleRequests runs before SubstituteBindings (Laravel middleware
            // priority), so {client} is usually still the raw id string here. Reading
            // ->id off it yielded null and collapsed every client into one bucket.
            $client = $request->route('client');
            $clientId = $client instanceof \App\Models\Client
                ? $client->getKey()
                : (is_scalar($client) && $client !== '' ? (string) $client : 'unknown');

            return Limit::perMinute(2)->by($request->user()?->id.'|'.$clientId);
        });

        // Support ticket creation calls out to the SuperOps API - throttle per user
        // so a single account can't hammer that upstream (or spam tickets).
        RateLimiter::for('support-ticket-store', function (Request $request) {
            return Limit::perMinute(6)->by($request->user()?->id ?: $request->ip());
        });

        // The default /up health check only proves the PHP process is running.
        // Fail it if the database is unreachable so uptime monitoring catches
        // a dead DB connection, not just a dead web server.
        Event::listen(function (DiagnosingHealth $event) {
            DB::connection()->getPdo();
        });
    }

    private function assertProductionConfig(): void
    {
        // Only keys whose absence breaks every request. Feature keys (Entra sync, GDAP,
        // SuperOps, Dropsuite, Huntress) are checked where that feature runs, so a missing
        // value fails that feature loudly instead of taking the whole portal down at boot.
        $required = [
            'APP_URL' => config('app.url'),
            'MICROSOFT_TENANT_ID' => config('services.microsoft.tenant'),
            'SUPER_ADMIN_EMAIL' => config('services.portal.super_admin_email'),
        ];

        if (config('database.default') === 'mysql') {
            $required['DB_HOST'] = config('database.connections.mysql.host');
            $required['DB_DATABASE'] = config('database.connections.mysql.database');
            $required['DB_USERNAME'] = config('database.connections.mysql.username');
            $required['DB_PASSWORD'] = config('database.connections.mysql.password');
        }

        $missing = [];
        foreach ($required as $envKey => $value) {
            if (! filled($value)) {
                $missing[] = $envKey;
            }
        }

        if ($missing !== []) {
            throw new \RuntimeException(
                'Missing required production environment configuration: '.implode(', ', $missing)
            );
        }
    }
}
