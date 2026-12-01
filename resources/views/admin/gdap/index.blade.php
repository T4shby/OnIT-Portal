<x-layouts.admin title="GDAP Relationships">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="portal-label mb-1">Partner Center - Microsoft 365</p>
            <h1 class="section-heading-white">GDAP Relationships</h1>
            <p class="portal-body-muted mt-1 text-sm">
                Standard role set: <strong class="text-white">{{ $templateName }}</strong> (11 roles, GDAPEngineers).
                @if($gdapConfigured)
                    Auth: <span class="text-white/80">{{ $authMode === 'certificate' ? 'Certificate (X.509)' : 'Client secret (migrate to cert)' }}</span>.
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($canManageGdap && $gdapEnabled)
                <form method="POST" action="{{ route('admin.gdap.refresh') }}">
                    @csrf
                    <button type="submit" class="cta-btn px-4 py-2 text-xs">Refresh all GDAP</button>
                </form>
            @endif
        </div>
    </div>

    @if(! $gdapEnabled)
        <div class="mb-6 border border-amber-400/40 bg-amber-400/10 px-4 py-3 text-sm text-amber-50">
            GDAP is currently disabled (<code class="text-white">GDAP_ENABLED=false</code>). Enable it and configure partner credentials in <code class="text-white">.env</code> to sync relationships.
        </div>
    @elseif(! $gdapConfigured)
        <div class="mb-6 border border-rose-400/40 bg-rose-400/10 px-4 py-3 text-sm text-rose-50">
            GDAP is enabled, but partner credentials are incomplete. Set <code class="text-white">GDAP_PARTNER_TENANT_ID</code>, <code class="text-white">GDAP_CLIENT_ID</code>, and certificate paths (<code class="text-white">GDAP_CERT_PATH</code> / <code class="text-white">GDAP_PRIVATE_KEY_PATH</code>).
        </div>
    @endif

    @php
        $filterButtons = [
            'all' => ['label' => 'All', 'count' => $counts['all'], 'tone' => 'border-white/20 text-white'],
            'expired' => ['label' => 'Expired', 'count' => $counts['expired'], 'tone' => 'border-rose-400/40 text-rose-200'],
            'expiring_14' => ['label' => 'Expiring <14d', 'count' => $counts['expiring_14'], 'tone' => 'border-rose-400/40 text-rose-200'],
            'expiring_60' => ['label' => 'Expiring <60d', 'count' => $counts['expiring_60'], 'tone' => 'border-amber-400/40 text-amber-200'],
            'no_groups' => ['label' => 'No / partial groups', 'count' => $counts['no_groups'], 'tone' => 'border-rose-400/40 text-rose-200'],
            'missing_roles' => ['label' => 'Missing roles', 'count' => $counts['missing_roles'], 'tone' => 'border-amber-400/40 text-amber-200'],
            'pending' => ['label' => 'Pending approval', 'count' => $counts['pending'], 'tone' => 'border-sky-400/40 text-sky-200'],
            'no_relationship' => ['label' => 'No relationship', 'count' => $counts['no_relationship'], 'tone' => 'border-rose-400/40 text-rose-200'],
            'healthy' => ['label' => 'Healthy', 'count' => $counts['healthy'], 'tone' => 'border-emerald-400/40 text-emerald-200'],
        ];
    @endphp

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2">
            @foreach($filterButtons as $key => $meta)
                <a href="{{ route('admin.gdap.index', ['filter' => $key, 'sort' => $sort]) }}"
                   class="inline-flex items-center gap-2 border px-3 py-1.5 text-xs font-condensed uppercase tracking-wide transition {{ $filter === $key ? 'border-onit bg-onit/15 text-white' : $meta['tone'].' bg-white/5 hover:border-white/40' }}">
                    <span>{{ $meta['label'] }}</span>
                    <span class="rounded bg-black/30 px-1.5 py-0.5 text-[11px]">{{ $meta['count'] }}</span>
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('admin.gdap.index') }}" class="flex items-center gap-2 text-xs">
            <input type="hidden" name="filter" value="{{ $filter }}">
            <label for="gdap-sort" class="text-white/60">Sort:</label>
            <select id="gdap-sort" name="sort" onchange="this.form.submit()" class="admin-input !w-auto !py-1.5 !text-xs">
                <option value="expiry_asc" @selected($sort === 'expiry_asc')>Expiry (soonest first)</option>
                <option value="expiry_desc" @selected($sort === 'expiry_desc')>Expiry (latest first)</option>
                <option value="name" @selected($sort === 'name')>Client name (A-Z)</option>
            </select>
        </form>
    </div>

    <div class="portal-card overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead>
                <tr class="border-b border-white/10 text-xs font-condensed uppercase tracking-wide text-white/60">
                    <th class="px-4 py-3">Client</th>
                    <th class="px-4 py-3">Status &amp; Flags</th>
                    <th class="px-4 py-3">Standard Set</th>
                    <th class="px-4 py-3">Expiry</th>
                    <th class="px-4 py-3">Auto-extend</th>
                    <th class="px-4 py-3">Relationships</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-white/10">
                @forelse($rows as $row)
                    @php
                        $client = $row['client'];
                        $a = $row['assessment'];
                        $primary = $a['primary'];
                        $days = $a['days_until_expiry'];
                        $severity = $a['expiry_severity'];
                    @endphp
                    <tr class="hover:bg-white/[0.03]">
                        <td class="px-4 py-3 align-top">
                            <a href="{{ route('admin.clients.gdap.show', $client) }}" class="font-medium text-white hover:text-onit">
                                {{ $client->name }}
                            </a>
                            @if(filled($client->primary_domain))
                                <div class="text-xs text-white/50">{{ $client->primary_domain }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 align-top">
                            <div class="flex flex-wrap gap-1.5">
                                @php $hasHealthy = in_array('healthy', $a['flags'], true); @endphp
                                @foreach($a['flags'] as $flag)
                                    @php
                                        $badge = match ($flag) {
                                            'healthy' => ['Active', 'border-emerald-400/40 bg-emerald-400/15 text-emerald-100'],
                                            'expired' => ['Expired', 'border-rose-400/50 bg-rose-500/20 text-rose-100'],
                                            'expiring_14' => ['Expiring <14d', 'border-rose-400/50 bg-rose-500/20 text-rose-100'],
                                            'expiring_60' => ['Expiring <60d', 'border-amber-400/50 bg-amber-400/15 text-amber-100'],
                                            'no_groups' => ['No security groups', 'border-rose-400/50 bg-rose-500/20 text-rose-100'],
                                            'partial_groups' => ['Partial groups', 'border-amber-400/50 bg-amber-400/15 text-amber-100'],
                                            'missing_roles' => ['Missing '.count($a['missing_roles']).' role(s)', 'border-amber-400/50 bg-amber-400/15 text-amber-100'],
                                            'pending' => $hasHealthy
                                                ? ['+ extra pending'.($a['pending_days'] !== null ? ' ('.$a['pending_days'].'d)' : ''), 'border-white/20 bg-white/5 text-white/60']
                                                : ['Pending'.($a['pending_days'] !== null ? ' ('.$a['pending_days'].'d)' : ''), 'border-sky-400/50 bg-sky-400/15 text-sky-100'],
                                            'no_relationship' => ['No relationship', 'border-rose-400/50 bg-rose-500/20 text-rose-100'],
                                            default => [$flag, 'border-white/20 bg-white/10 text-white/80'],
                                        };
                                    @endphp
                                    <span class="inline-block border px-2 py-0.5 text-[11px] font-medium {{ $badge[1] }}">
                                        {{ $badge[0] }}
                                    </span>
                                @endforeach
                            </div>
                            <p class="mt-1 text-xs text-white/60">{{ $a['summary'] }}</p>
                        </td>
                        <td class="px-4 py-3 align-top text-xs">
                            @if($primary === null)
                                <span class="text-white/40">-</span>
                            @elseif($a['is_standard_role_set'])
                                <span class="text-emerald-300">Yes (11/11)</span>
                            @else
                                <span class="text-amber-200">No (-{{ count($a['missing_roles']) }})</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 align-top text-xs whitespace-nowrap">
                            @if($a['end_at'])
                                @php
                                    $endFormatted = \Carbon\Carbon::parse($a['end_at'])->timezone('Europe/London')->format('j M Y');
                                    $expClass = match ($severity) {
                                        'expired', 'red' => 'text-rose-300 font-semibold',
                                        'amber' => 'text-amber-200 font-semibold',
                                        default => 'text-white/80',
                                    };
                                @endphp
                                <div class="{{ $expClass }}">{{ $endFormatted }}</div>
                                @if($days !== null)
                                    <div class="text-white/50">
                                        @if($days <= 0)
                                            Expired {{ abs($days) }}d ago
                                        @else
                                            {{ $days }}d left
                                        @endif
                                    </div>
                                @endif
                            @else
                                <span class="text-white/40">-</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 align-top text-xs">
                            @if($primary === null)
                                <span class="text-white/40">-</span>
                            @elseif($a['auto_extend'])
                                <span class="text-emerald-300">On (P180D)</span>
                            @else
                                <span class="text-white/50">Off</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 align-top text-xs text-white/70">
                            {{ $a['relationship_count'] }}
                        </td>
                        <td class="px-4 py-3 align-top text-right whitespace-nowrap">
                            <a href="{{ route('admin.clients.gdap.show', $client) }}" class="cta-btn-ghost px-3 py-1.5 text-xs">
                                Manage
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-sm text-white/50">
                            No clients match this filter.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.admin>
