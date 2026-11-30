<?php

namespace App\Jobs;

use App\Services\Gdap\GdapManagementService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class PollPendingGdapApprovalsJob implements ShouldBeUnique, ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public int $uniqueFor = 900;

    public function __construct()
    {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return 'gdap-poll-pending-approvals';
    }

    public function handle(GdapManagementService $management): void
    {
        if (! config('services.gdap.enabled')) {
            return;
        }

        $result = $management->pollPendingApprovals();

        Log::info('GDAP pending approval poll finished', $result);
    }
}
