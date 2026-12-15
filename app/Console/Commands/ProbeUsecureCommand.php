<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Services\Usecure\UsecureApiClient;
use App\Services\Usecure\UsecureClientMetricsService;
use Illuminate\Console\Command;
use Throwable;

/**
 * One GraphQL call to prove a partner key. Prints field names only.
 * Safe when the key is missing: it does not open a connection.
 */
class ProbeUsecureCommand extends Command
{
    protected $signature = 'portal:probe-usecure
        {--client= : Portal client id (uses usecure_company_id)}
        {--company= : Company id override}';

    protected $description = 'Probe the usecure partner API (field names only, no customer values)';

    public function handle(UsecureApiClient $api, UsecureClientMetricsService $metrics): int
    {
        if (! $api->hasCredentials()) {
            $this->warn('usecure is not configured (USECURE_API_URL and USECURE_API_KEY). No request was sent.');

            return self::SUCCESS;
        }

        if (! (bool) config('services.usecure.enabled')) {
            $this->line('USECURE_ENABLED is false. This probe is the only call.');
        }

        try {
            $root = $api->probeRoot();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Root keys: '.implode(', ', array_keys($root)));

        $companyId = (string) ($this->option('company') ?: '');
        if ($companyId === '' && $this->option('client')) {
            $client = Client::query()->find((int) $this->option('client'));
            if ($client === null) {
                $this->error('Client not found.');

                return self::FAILURE;
            }
            $companyId = (string) ($client->usecure_company_id ?? '');
            $this->line("Client: {$client->name} (#{$client->id})");
        }

        $query = trim((string) config('services.usecure.summary_query'));
        if ($companyId === '' || $query === '') {
            $this->line('Summary query not run. Set USECURE_SUMMARY_QUERY (GraphQL document using $companyId) and pass --company or --client.');

            return self::SUCCESS;
        }

        try {
            $inspected = $metrics->inspectCompany($companyId);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $names = $inspected['field_names'];
        $this->line('Summary field names: '.($names === [] ? '(none)' : implode(', ', $names)));
        $this->info($inspected['fields_mapped']
            ? 'Summary fields mapped: risk, training, overdue, phish, breaches (whichever were present).'
            : 'Summary returned, but none of the v1 field names were present. Paste the field names above into Brain/UsecureIntegration.md.');

        return self::SUCCESS;
    }
}
