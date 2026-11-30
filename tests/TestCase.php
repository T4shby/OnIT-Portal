<?php

namespace Tests;

use App\Services\MailDns\MailDnsHealthService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        // Tests never perform live DNS lookups. Every name resolves to an empty
        // record set, which the health checks report as missing (red), exactly as
        // a domain with no published records would.
        $this->app->instance(MailDnsHealthService::class, new class extends MailDnsHealthService
        {
            protected function dnsRecords(string $name, int $type): array
            {
                return [];
            }
        });
    }
}
