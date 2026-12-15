<?php

namespace App\Services\Usecure;

use Carbon\Carbon;

class UsecureClientSummary
{
    public function __construct(
        public readonly ?string $riskScore,
        public readonly ?string $trainingCompletion,
        public readonly ?string $overdueTraining,
        public readonly ?string $phishFailRate,
        public readonly ?string $openBreaches,
        public readonly bool $fieldsMapped,
        public readonly bool $available,
        public readonly ?string $unavailableReason,
        public readonly ?Carbon $lastRefreshedAt,
        public readonly bool $isStale,
        public readonly bool $refreshInProgress,
    ) {}

    public function hasData(): bool
    {
        return $this->available && $this->lastRefreshedAt !== null;
    }
}
