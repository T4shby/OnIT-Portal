{{-- usecure human risk - DashboardFeed key: usecure --}}
@php
    $u = $usecureSummary;
    $viewerIsTechnician = $viewerIsTechnician ?? (auth()->user()?->isTeamMember() ?? false);
    $products = app(\App\Services\Portal\ClientProductService::class);
    $needsAm = $products->needsAccountManagerHelp($client, 'usecure');
    $mapped = $products->isMapped($client, 'usecure');
    $title = $tileLabel ?? 'Cybersecurity Training';
@endphp
<div class="org-card org-card-pad">
    <p class="org-label" style="margin:0">{{ $title }}</p>

    @if($u->hasData() && $u->fieldsMapped)
        <p class="org-hero-num" style="margin:8px 0 0">{{ $u->riskScore ?? '-' }}</p>
        <p class="org-muted" style="margin:4px 0 0;font-size:12px">human risk score</p>
        <div class="org-stack">
            <div class="org-metric">
                <span class="org-metric-l">Training complete</span>
                <span class="org-metric-v">{{ $u->trainingCompletion ?? '-' }}</span>
            </div>
            <div class="org-metric">
                <span class="org-metric-l">Overdue training</span>
                <span class="org-metric-v">{{ $u->overdueTraining ?? '-' }}</span>
            </div>
            <div class="org-metric">
                <span class="org-metric-l">Phish fail rate</span>
                <span class="org-metric-v">{{ $u->phishFailRate ?? '-' }}</span>
            </div>
            <div class="org-metric">
                <span class="org-metric-l">Open breach alerts</span>
                <span class="org-metric-v">{{ $u->openBreaches ?? '-' }}</span>
            </div>
        </div>
    @elseif($u->hasData())
        <p class="org-muted" style="margin:12px 0 0;font-size:13px;line-height:1.45">
            Connected. Training and phishing figures will show here once the summary fields are confirmed.
        </p>
    @elseif($mapped && ! $viewerIsTechnician && ! $needsAm)
        <p class="org-muted" style="margin:12px 0 0;font-size:13px;line-height:1.45">Cybersecurity Training figures are not available yet.</p>
    @else
        @include('client-admin.feeds._unavailable', [
            'viewerIsTechnician' => $viewerIsTechnician,
            'unavailableReason' => $u->unavailableReason,
            'pendingLabel' => 'Cybersecurity Training figures',
            'needsAccountManager' => $needsAm || ! $mapped,
        ])
    @endif
</div>
