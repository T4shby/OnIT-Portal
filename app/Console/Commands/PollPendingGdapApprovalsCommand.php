<?php

namespace App\Console\Commands;

use App\Jobs\PollPendingGdapApprovalsJob;
use Illuminate\Console\Command;

class PollPendingGdapApprovalsCommand extends Command
{
    protected $signature = 'portal:poll-gdap-approvals';

    protected $description = 'Poll pending GDAP relationships and auto-assign standard security groups once approved';

    public function handle(): int
    {
        if (! config('services.gdap.enabled')) {
            $this->info('GDAP is off (GDAP_ENABLED=false).');

            return self::SUCCESS;
        }

        PollPendingGdapApprovalsJob::dispatch();
        $this->info('Queued GDAP pending approval poll.');

        return self::SUCCESS;
    }
}
