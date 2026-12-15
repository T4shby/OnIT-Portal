@php
    $cols = collect($overview['columns'] ?? [])->reject(fn ($c) => ($c['state'] ?? '') === 'hidden')->values();
    $hero = $overview['hero'] ?? [];
    $activity = $overview['activity'] ?? [];
    $monthCompare = $overview['month_compare'] ?? [];
    $period = $overview['period_label'] ?? '';
    $clientName = $user->client?->name ?? 'Your organisation';
    $monthReady = ($monthCompare['available'] ?? false) === true;
    $viewingLast = ($overview['viewing_period'] ?? 'this') === 'last';

    $okMetric = function (?array $col, string|array $labels) {
        if (! is_array($col)) {
            return null;
        }
        $labels = (array) $labels;
        foreach ($col['metrics'] ?? [] as $m) {
            if (($m['kind'] ?? '') !== 'ok') {
                continue;
            }
            if (in_array($m['label'] ?? '', $labels, true)) {
                return $m['value'];
            }
        }

        return null;
    };

    $super = $cols->firstWhere('key', 'superops');
    $hunt = $cols->firstWhere('key', 'huntress');
    $resolved = $okMetric($super, ['Tickets we closed', 'Resolved this month', 'Resolved (30d)']);
    $showSla = ($overview['show_sla_targets'] ?? false) === true;
    $sla = $showSla ? $okMetric($super, ['Resolved on time', 'SLA met']) : null;
    $openTickets = $okMetric($super, 'Open tickets');
    $waitingOnYou = $okMetric($super, 'Waiting on you');
    $threats = $okMetric($hunt, ['Threats stopped', 'Threats stopped (MTD)', 'Remediated', 'Remediated (snapshot)', 'Resolved incidents']);
    $huntLive = is_array($hunt) && ($hunt['state'] ?? '') === 'live';
    $huntSold = is_array($hunt) && ! in_array($hunt['state'] ?? '', ['not_sold', 'hidden'], true);

    $thirdStat = $showSla
        ? [
            'label' => 'Resolved on time',
            'value' => $sla,
            'note' => null,
            'empty' => 'Checking',
        ]
        : (
            $huntSold
                ? [
                    'label' => 'Open tickets',
                    'value' => $openTickets,
                    'note' => null,
                    'empty' => 'Checking',
                ]
                : [
                    'label' => 'Waiting on you',
                    'value' => $waitingOnYou,
                    'note' => null,
                    'empty' => 'Checking',
                ]
        );

    /*
     * Value strip: never lead with empty Threats stopped when MDR is not sold -
     * that reads as zero protection. Support-only orgs get support metrics.
     * SLA % is paused until contract targets exist (show_sla_targets).
     */
    if ($huntLive && $threats !== null) {
        $valueStrip = [
            [
                'label' => 'Threats stopped',
                'value' => $threats,
                'note' => $okMetric($hunt, ['Threats stopped', 'Threats stopped (MTD)']) !== null ? ($viewingLast ? 'last month' : 'this month') : 'handled',
                'empty' => 'Checking',
            ],
            [
                'label' => 'Tickets we closed',
                'value' => $resolved,
                'note' => $resolved !== null ? ($viewingLast ? 'last month' : 'this month') : null,
                'empty' => 'Checking',
            ],
            $thirdStat,
        ];
    } elseif ($huntSold) {
        $valueStrip = [
            [
                'label' => 'Threats stopped',
                'value' => $threats,
                'note' => $threats !== null ? ($viewingLast ? 'last month' : 'this month') : null,
                'empty' => 'Checking',
            ],
            [
                'label' => 'Tickets we closed',
                'value' => $resolved,
                'note' => $resolved !== null ? ($viewingLast ? 'last month' : 'this month') : null,
                'empty' => 'Checking',
            ],
            $thirdStat,
        ];
    } else {
        $valueStrip = [
            [
                'label' => 'Tickets we closed',
                'value' => $resolved,
                'note' => $resolved !== null ? ($viewingLast ? 'last month' : 'this month') : null,
                'empty' => 'Checking',
            ],
            [
                'label' => 'Open tickets',
                'value' => $openTickets,
                'note' => null,
                'empty' => 'Checking',
            ],
            $thirdStat,
        ];
    }
@endphp

{{-- Client home: On IT chrome, live numbers only --}}
<x-app-layout title="Dashboard" content-class="max-w-none">
<style>
    /* Use the full main column - do not rely on Tailwind arbitrary max-width surviving deploy. */
    .portal-main-inner.max-w-none {
        max-width: none !important;
        width: 100%;
    }
    .glance { color: #fff; max-width: 100%; }
    .glance-label { font-size: 11px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #FF7000; font-family: 'Barlow Condensed', sans-serif; }
    .glance-muted { color: rgba(255,255,255,.65); }
    .glance-activity-badge {
        display: inline-block;
        margin-top: 6px;
        padding: 3px 8px;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: .02em;
        color: #fff;
        background: rgba(255,112,0,.28);
        border: 1px solid #FF7000;
    }
    .glance-card { background: #071f2e; border: 1px solid #0f3048; }
    .glance-value-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1rem;
        margin-top: 1.5rem;
    }
    .glance-columns {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1rem;
        padding: 1.25rem 0 1.5rem;
        align-items: stretch;
    }
    .glance-lower {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1.25rem;
        padding-bottom: 2rem;
        align-items: start;
    }
    @media (min-width: 700px) {
        .glance-value-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .glance-columns { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (min-width: 1100px) {
        /* Roomier tiles: 3 across, wrap the rest - avoids five squashed columns. */
        .glance-columns { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .glance-lower { grid-template-columns: minmax(0, 1.55fr) minmax(0, 1fr); }
        .glance-hero-grid {
            display: grid !important;
            grid-template-columns: minmax(0, 1.35fr) minmax(18rem, 0.9fr);
            gap: 1.5rem 2rem;
            align-items: start;
        }
    }
    @media (min-width: 1400px) {
        .glance-columns { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    .glance-card-service {
        display: flex;
        flex-direction: column;
        gap: 0.9rem;
        padding: 1.35rem 1.4rem;
        box-sizing: border-box;
        height: 100%;
        min-height: 16rem;
    }
    .glance-card-service.is-addon {
        min-height: 16rem;
    }
    .glance-addon-body {
        flex: 1 1 auto;
        display: flex;
        flex-direction: column;
        gap: 0.65rem;
        margin-top: 0.25rem;
    }
    .glance-addon-label {
        margin: 0;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: .06em;
        text-transform: uppercase;
        color: rgba(255,255,255,.55);
    }
    .glance-addon-copy {
        margin: 0;
        flex: 1 1 auto;
        font-size: 13.5px;
        line-height: 1.55;
        color: rgba(255,255,255,.88);
    }
    .glance-status {
        min-height: 0;
    }
    .glance-status-copy {
        display: -webkit-box;
        -webkit-box-orient: vertical;
        -webkit-line-clamp: 4;
        overflow: hidden;
    }
    .glance-metrics { display: flex; flex-direction: column; gap: 8px; flex: 1 1 auto; }
    .glance-pill { display: inline-flex; align-items: center; gap: 8px; padding: 8px 14px; background: #071f2e; border: 1px solid #0f3048; font-size: 12px; font-weight: 500; }
    .glance-dot { width: 8px; height: 8px; border-radius: 50%; flex: none; }
    .glance-metric { display: flex; justify-content: space-between; gap: 12px; font-size: 12.5px; }
    .glance-metric-label { color: rgba(255,255,255,.65); }
    .glance-metric-value { font-weight: 600; text-align: right; }
    .glance-divider { height: 1px; background: #0f3048; }
    .glance-link { font-size: 12px; font-weight: 600; color: #FF7000; text-decoration: none; }
    .glance-link:hover { color: #ff8a33; }
    .glance-toggle {
        display: inline-flex;
        background: #071f2e;
        border: 1px solid #0f3048;
        overflow: hidden;
    }
    .glance-toggle a {
        padding: 10px 18px;
        font-size: 12px;
        line-height: 1.2;
        text-decoration: none;
        color: rgba(255,255,255,.65);
        display: inline-flex;
        align-items: center;
        font-weight: 500;
    }
    .glance-toggle a[aria-current="true"] { background: #FF7000; font-weight: 600; color: #fff; }
    .glance-period {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 10px;
        max-width: 18rem;
        flex: 0 1 auto;
    }
    @media (max-width: 640px) {
        .glance-period { align-items: stretch; max-width: none; width: 100%; }
        .glance-toggle { width: 100%; }
        .glance-toggle > a:first-child { flex: 1; text-align: center; justify-content: center; }
        .glance-value-grid { grid-template-columns: 1fr !important; }
        .glance-columns { grid-template-columns: 1fr !important; }
        .glance-lower { grid-template-columns: 1fr !important; }
        .glance-portals { grid-template-columns: 1fr !important; }
        .glance-card-service { min-height: 0; }
        .glance-link { min-height: 44px; display: inline-flex; align-items: center; }
    }
</style>
<div class="glance" style="padding-bottom:1rem">
    <div style="border-bottom:1px solid #0f3048;padding-bottom:2rem">
        <div class="glance-hero-grid" style="display:flex;flex-wrap:wrap;gap:1.25rem;justify-content:space-between;align-items:flex-start">
            <div style="min-width:0;flex:1 1 16rem">
                <div class="orange-rule" style="margin-bottom:12px"></div>
                <div class="heading-stack mb-3">
                    <h1 class="section-heading-white">Your IT</h1>
                    <h1 class="section-heading-orange">at a glance</h1>
                </div>
                <p style="margin:0;font-size:clamp(1.25rem,2.5vw,1.65rem);font-weight:600;line-height:1.25;letter-spacing:-0.02em" class="font-condensed uppercase tracking-wide">
                    {{ $hero['status_line'] ?? 'Everything looks good.' }}
                </p>
                <p style="margin:10px 0 0;font-size:14px" class="glance-muted">
                    {{ $period }} · {{ $clientName }}
                </p>
                @if(! empty($hero['status_detail']))
                    <p style="margin:8px 0 0;font-size:13px;line-height:1.45;max-width:40rem" class="glance-muted">
                        {{ $hero['status_detail'] }}
                    </p>
                @endif
            </div>
            @if($monthReady)
                <div class="glance-period" role="group" aria-label="Report period">
                    <div class="glance-toggle">
                        <a href="{{ route('dashboard') }}" @if(! $viewingLast) aria-current="true" @endif>This month</a>
                        <a href="{{ route('dashboard', ['period' => 'last']) }}" @if($viewingLast) aria-current="true" @endif>
                            Last month
                            @if(! empty($monthCompare['as_of']))
                                <span style="opacity:.75;margin-left:.35em">({{ \Illuminate\Support\Carbon::parse($monthCompare['as_of'])->format('M j') }})</span>
                            @endif
                        </a>
                    </div>
                </div>
            @endif
        </div>

        @if($viewingLast)
            <p style="margin:1rem 0 0;font-size:13px;line-height:1.45" class="glance-muted">
                Service figures on this page are from last month. The activity list below is still recent work.
            </p>
        @elseif($monthReady && ! empty($monthCompare['value_deltas']))
            <div style="margin-top:1rem;display:flex;flex-wrap:wrap;gap:10px 16px">
                @foreach($monthCompare['value_deltas'] as $delta)
                    <div style="font-size:12px" class="glance-muted">
                        <span style="font-weight:600;color:rgba(255,255,255,.85)">{{ $delta['label'] }}</span>
                        now {{ $delta['current'] ?? 'Checking' }}
                        · then {{ $delta['previous'] ?? 'Checking' }}
                    </div>
                @endforeach
            </div>
        @endif

        <div class="portal-scroll-strip" style="margin-top:1.75rem">
            @foreach($cols as $col)
                @php
                    $dot = match ($col['tone'] ?? 'neutral') {
                        'ok' => '#22C55E',
                        'warn' => '#FACC15',
                        'bad' => '#EF4444',
                        'muted' => '#64748B',
                        default => '#FACC15',
                    };
                    $short = match ($col['state'] ?? '') {
                        'live' => $col['status_label'] ?? 'Healthy',
                        'not_sold' => $col['status_label'] ?? 'Not on plan',
                        'setup_needed' => $col['status_label'] ?? 'Getting ready',
                        'platform' => 'Temporarily unavailable',
                        'cold' => 'Checking',
                        'loading' => 'Checking',
                        'error' => 'Needs attention',
                        default => $col['status_label'] ?? 'Checking',
                    };
                @endphp
                <div class="glance-pill" title="{{ $col['status_reason'] ?? $col['status_label'] ?? '' }}">
                    <span class="glance-dot" style="background:{{ $dot }}"></span>
                    <span>{{ $col['title'] }}</span>
                    <span style="font-size:11px" class="glance-muted">{{ $short }}</span>
                </div>
            @endforeach
        </div>

        <div class="glance-value-grid">
            @foreach($valueStrip as $stat)
                <div class="glance-card" style="padding:1.25rem 1.5rem">
                    <div style="font-size:11px;font-weight:600;letter-spacing:.12em;text-transform:uppercase" class="glance-muted">{{ $stat['label'] }}</div>
                    <div style="margin-top:8px;display:flex;flex-wrap:wrap;align-items:baseline;gap:10px">
                        @if($stat['value'] !== null)
                            <span style="font-size:2.125rem;font-weight:700;line-height:1">{{ $stat['value'] }}</span>
                            @if(! empty($stat['note']))
                                <span style="font-size:12px" class="glance-muted">{{ $stat['note'] }}</span>
                            @endif
                        @else
                            <span style="font-size:1.25rem;font-weight:600;line-height:1.2;color:rgba(255,255,255,.45)">{{ $stat['empty'] }}</span>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="glance-label" style="margin:1.25rem 0 0.35rem">Your services</div>
    <div class="glance-columns">
        @foreach($cols as $col)
            @include('dashboard.partials._glance-column', ['col' => $col])
        @endforeach
    </div>

    <div class="glance-lower">
        <div class="glance-card" style="padding:1.35rem 1.5rem">
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:baseline;gap:8px;margin-bottom:10px">
                <div class="glance-label" style="margin-bottom:10px">What we have done for you</div>
            </div>
            @if(! empty($activity['items']))
                @include('dashboard.partials._activity-feed', ['items' => $activity['items'], 'variant' => 'glance'])
            @else
                <p style="margin:0;font-size:13px;line-height:1.5" class="glance-muted">
                    {{ $activity['message'] ?? 'Nothing new to show right now.' }}
                </p>
            @endif
        </div>

        @if(isset($portalLinks) && $portalLinks->isNotEmpty())
            <div>
                <div class="glance-label" style="margin-bottom:12px">Your portals</div>
                <div class="glance-portals" style="display:grid;grid-template-columns:1fr;gap:0.85rem">
                    @foreach($portalLinks as $link)
                        <x-service-card :link="$link" />
                    @endforeach
                </div>
            </div>
        @endif
    </div>

</div>
</x-app-layout>
