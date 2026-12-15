<?php

namespace Tests\Unit\Services\Portal;

use App\Services\Portal\ClientActivityFeedService;
use ReflectionMethod;
use Tests\TestCase;

class ClientActivityFeedPlainTextTest extends TestCase
{
    public function test_huntress_email_subject_becomes_short_security_title(): void
    {
        $service = app(ClientActivityFeedService::class);
        $method = new ReflectionMethod(ClientActivityFeedService::class, 'clientFacingTicketTitle');
        $method->setAccessible(true);

        $title = $method->invoke(
            $service,
            'Huntress ITDR Critical Incident | CRITICAL - ISOLATED - Incident on nick.trollope@3r.co.uk (3R Systems)',
            'We closed this ticket',
        );

        $this->assertSame('Security incident on nick.trollope@3r.co.uk', $title);
    }

    public function test_html_in_subject_is_stripped(): void
    {
        $service = app(ClientActivityFeedService::class);
        $method = new ReflectionMethod(ClientActivityFeedService::class, 'clientFacingTicketTitle');
        $method->setAccessible(true);

        $title = $method->invoke(
            $service,
            '<div style="font-family:monospace">Printer jam &amp; toner</div>',
            'We updated this ticket',
        );

        $this->assertSame('Printer jam & toner', $title);
    }
}
