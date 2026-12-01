<x-layouts.admin :title="'GDAP - '.$client->name">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="portal-label mb-1">
                <a href="{{ route('admin.gdap.index') }}" class="hover:text-onit">GDAP Relationships</a>
                <span class="mx-1 text-white/40">/</span>
                <a href="{{ route('admin.clients.edit', $client) }}" class="hover:text-onit">{{ $client->name }}</a>
            </p>
            <h1 class="section-heading-white">GDAP - {{ $client->name }}</h1>
            <p class="portal-body-muted mt-1 text-xs">
                Tenant ID: <span class="text-white/80">{{ $client->entra_tenant_id ?: ($client->gdap_snapshot['customer_tenant_id'] ?? 'Not resolved') }}</span>
                @if(filled($client->primary_domain))
                    <span class="mx-2 text-white/30">|</span>
                    Primary domain: <span class="text-white/80">{{ $client->primary_domain }}</span>
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($gdapEnabled)
                <form method="POST" action="{{ route('admin.clients.gdap.refresh', $client) }}">
                    @csrf
                    <button type="submit" class="cta-btn-ghost px-4 py-2 text-xs">Refresh GDAP</button>
                </form>
            @endif

            @if($canManageGdap && $gdapEnabled && $gdapConfigured)
                <form method="POST" action="{{ route('admin.clients.gdap.create', $client) }}"
                      onsubmit="return confirm('Create a new 730-day {{ $templateName }} relationship for {{ addslashes($client->name) }} and lock it for customer approval? Existing relationships will be left untouched.');">
                    @csrf
                    <button type="submit" class="cta-btn px-4 py-2 text-xs">Create standard GDAP relationship</button>
                </form>
            @endif
        </div>
    </div>

    <div class="mb-6 portal-card p-5">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="portal-label mb-1">Current Tenant Status</p>
                <p class="text-base font-semibold text-white">{{ $assessment['summary'] }}</p>
                <p class="mt-1 text-xs text-white/60">
                    Template: <strong class="text-white/80">{{ $templateName }}</strong>
                    (11 roles, 730 days, auto-extend: {{ $autoExtendDuration === 'P180D' ? 'On (P180D)' : 'Off' }}).
                    Renewing creates a new relationship and leaves existing relationships in place until they expire naturally.
                </p>
            </div>
            <div class="flex flex-wrap gap-1.5">
                @php $hasHealthy = in_array('healthy', $assessment['flags'], true); @endphp
                @foreach($assessment['flags'] as $flag)
                    @php
                        $badge = match ($flag) {
                            'healthy' => ['Active', 'border-emerald-400/40 bg-emerald-400/15 text-emerald-100'],
                            'expired' => ['Expired', 'border-rose-400/50 bg-rose-500/20 text-rose-100'],
                            'expiring_14' => ['Expiring <14d', 'border-rose-400/50 bg-rose-500/20 text-rose-100'],
                            'expiring_60' => ['Expiring <60d', 'border-amber-400/50 bg-amber-400/15 text-amber-100'],
                            'no_groups' => ['No security groups', 'border-rose-400/50 bg-rose-500/20 text-rose-100'],
                            'partial_groups' => ['Partial groups', 'border-amber-400/50 bg-amber-400/15 text-amber-100'],
                            'missing_roles' => ['Missing roles', 'border-amber-400/50 bg-amber-400/15 text-amber-100'],
                            'pending' => $hasHealthy
                                ? ['+ extra pending', 'border-white/20 bg-white/5 text-white/60']
                                : ['Pending approval', 'border-sky-400/50 bg-sky-400/15 text-sky-100'],
                            'no_relationship' => ['No relationship', 'border-rose-400/50 bg-rose-500/20 text-rose-100'],
                            default => [$flag, 'border-white/20 bg-white/10 text-white/80'],
                        };
                    @endphp
                    <span class="inline-block border px-2.5 py-1 text-xs font-medium {{ $badge[1] }}">
                        {{ $badge[0] }}
                    </span>
                @endforeach
            </div>
        </div>
    </div>

    <h2 class="section-heading-white !text-lg mb-3">Relationships ({{ count($assessment['relationships']) }})</h2>

    @forelse($assessment['relationships'] as $rel)
        @php
            $relModel = $modelsByRelId[$rel['id']] ?? null;
            $statusTone = match ($rel['effective_status']) {
                'active' => match ($rel['expiry_severity']) {
                    'red' => 'border-rose-400/50 bg-rose-500/20 text-rose-100',
                    'amber' => 'border-amber-400/50 bg-amber-400/15 text-amber-100',
                    default => 'border-emerald-400/40 bg-emerald-400/15 text-emerald-100',
                },
                'approval_pending', 'created', 'approved', 'activating' => 'border-sky-400/50 bg-sky-400/15 text-sky-100',
                'expired' => 'border-rose-400/50 bg-rose-500/20 text-rose-100',
                default => 'border-white/20 bg-white/10 text-white/70',
            };
        @endphp

        <div class="portal-card mb-4 p-5 space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-white/10 pb-3">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-base font-semibold text-white">{{ $rel['display_name'] ?: $rel['id'] }}</h3>
                        <span class="border px-2 py-0.5 text-xs uppercase {{ $statusTone }}">
                            {{ str_replace('_', ' ', $rel['effective_status']) }}
                        </span>
                        @if($rel['raw_status'] && strtolower($rel['raw_status']) === 'active' && $rel['effective_status'] === 'expired')
                            <span class="border border-rose-400/50 bg-rose-500/20 px-2 py-0.5 text-[11px] text-rose-100">
                                API still reports active (past end date)
                            </span>
                        @endif
                        @if($rel['is_standard_role_set'])
                            <span class="border border-emerald-400/40 bg-emerald-400/10 px-2 py-0.5 text-[11px] text-emerald-200">
                                Standard role set (11/11)
                            </span>
                        @else
                            <span class="border border-amber-400/40 bg-amber-400/10 px-2 py-0.5 text-[11px] text-amber-200">
                                Missing {{ count($rel['missing_standard_roles']) }} standard role(s)
                            </span>
                        @endif
                        @if($rel['has_global_admin'])
                            <span class="border border-rose-400/40 bg-rose-400/10 px-2 py-0.5 text-[11px] text-rose-200">
                                Includes Global Admin (no auto-extend)
                            </span>
                        @endif
                    </div>
                    <p class="mt-1 text-xs text-white/50">ID: {{ $rel['id'] }}</p>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs">
                    <div>
                        <p class="text-white/50">Start</p>
                        <p class="text-white/90">
                            {{ $rel['activated_at'] ? \Carbon\Carbon::parse($rel['activated_at'])->timezone('Europe/London')->format('j M Y') : ($rel['created_at'] ? \Carbon\Carbon::parse($rel['created_at'])->timezone('Europe/London')->format('j M Y') : '-') }}
                        </p>
                    </div>
                    <div>
                        <p class="text-white/50">End</p>
                        <p class="text-white/90">
                            {{ $rel['end_at'] ? \Carbon\Carbon::parse($rel['end_at'])->timezone('Europe/London')->format('j M Y') : '-' }}
                        </p>
                    </div>
                    <div>
                        <p class="text-white/50">Days left</p>
                        <p class="{{ in_array($rel['expiry_severity'], ['red', 'expired'], true) ? 'text-rose-300 font-semibold' : ($rel['expiry_severity'] === 'amber' ? 'text-amber-200 font-semibold' : 'text-white/90') }}">
                            @if($rel['days_until_expiry'] === null)
                                -
                            @elseif($rel['days_until_expiry'] <= 0)
                                Expired ({{ abs($rel['days_until_expiry']) }}d ago)
                            @else
                                {{ $rel['days_until_expiry'] }}d
                            @endif
                        </p>
                    </div>
                    <div>
                        <p class="text-white/50">Auto-extend</p>
                        <p class="{{ $rel['auto_extend_enabled'] ? 'text-emerald-300' : 'text-white/60' }}">
                            {{ $rel['auto_extend_enabled'] ? 'On (P180D)' : 'Off' }}
                        </p>
                    </div>
                </div>
            </div>

            {{-- Pending approval block --}}
            @if(in_array($rel['effective_status'], ['approval_pending', 'created', 'approved', 'activating'], true))
                <div class="border border-sky-400/40 bg-sky-400/10 p-4 text-xs space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sky-100">
                            <strong>Pending customer approval</strong>
                            @if($rel['pending_days'] !== null)
                                - pending for <strong>{{ $rel['pending_days'] }} day(s)</strong>
                                ({{ $rel['pending_days_remaining'] }} day(s) left before 90-day expiry).
                            @endif
                        </p>
                        @if($rel['pending_expiring_soon'])
                            <span class="border border-rose-400/50 bg-rose-500/20 px-2 py-0.5 text-rose-100">
                                Expiring soon (90-day limit)
                            </span>
                        @endif
                    </div>

                    @if(! empty($rel['approval_url']))
                        <div class="flex flex-wrap items-center gap-2" x-data="{ copied: false }">
                            <input type="text" readonly value="{{ $rel['approval_url'] }}"
                                   class="admin-input flex-1 min-w-[16rem] !py-1.5 !text-xs font-mono"
                                   aria-label="GDAP customer approval URL">
                            <button type="button"
                                    class="cta-btn-ghost px-3 py-1.5 text-xs"
                                    @click="navigator.clipboard.writeText(@js($rel['approval_url'])); copied = true; setTimeout(() => copied = false, 2000)"
                                    x-text="copied ? 'Copied' : 'Copy link'">Copy link</button>
                            <a href="{{ $rel['approval_url'] }}" target="_blank" rel="noopener" class="cta-btn-ghost px-3 py-1.5 text-xs">
                                Open
                            </a>
                        </div>

                        @if($canManageGdap && $relModel !== null)
                            <form method="POST" action="{{ route('admin.clients.gdap.email-approval', [$client, $relModel]) }}"
                                  class="flex flex-wrap items-center gap-2 pt-2 border-t border-white/10">
                                @csrf
                                <label for="email-{{ $relModel->id }}" class="text-white/70">Email approval link to:</label>
                                <input id="email-{{ $relModel->id }}"
                                       name="recipient_email"
                                       type="email"
                                       required
                                       list="client-admins-{{ $client->id }}"
                                       value="{{ $clientAdminContacts->first()?->email ?? '' }}"
                                       placeholder="client.admin@example.com"
                                       class="admin-input !w-auto !py-1.5 !text-xs min-w-[16rem]">
                                <datalist id="client-admins-{{ $client->id }}">
                                    @foreach($clientAdminContacts as $contact)
                                        <option value="{{ $contact->email }}">{{ $contact->name }} ({{ $contact->email }})</option>
                                    @endforeach
                                </datalist>
                                <button type="submit" class="cta-btn px-3 py-1.5 text-xs">Email approval link</button>
                            </form>
                        @endif
                    @endif
                </div>
            @endif

            {{-- Security groups & access assignments --}}
            <div>
                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                    <h4 class="text-xs font-condensed uppercase tracking-wide text-white/70">
                        Security Groups Assigned ({{ count($rel['assignments']) }})
                    </h4>

                    @if($canManageGdap && $relModel !== null && $rel['can_assign_standard_groups'])
                        <form method="POST" action="{{ route('admin.clients.gdap.assign-groups', [$client, $relModel]) }}">
                            @csrf
                            <button type="submit" class="cta-btn px-3 py-1.5 text-xs">
                                Assign standard security groups
                            </button>
                        </form>
                    @endif
                </div>

                @if($rel['effective_status'] === 'active' && ! $rel['has_active_groups'])
                    <div class="mb-2 border border-rose-400/50 bg-rose-500/15 px-3 py-2 text-xs text-rose-100">
                        No active security groups are assigned to this relationship. Technicians cannot use it until a security group is assigned.
                    </div>
                @elseif($rel['effective_status'] === 'active' && ! $rel['standard_group_fully_assigned'])
                    <div class="mb-2 border border-amber-400/50 bg-amber-400/10 px-3 py-2 text-xs text-amber-100">
                        Standard security group is missing {{ count($rel['standard_group_missing_roles']) }} assignable role(s):
                        {{ implode(', ', $rel['standard_group_missing_roles']) }}.
                    </div>
                @endif

                @if($rel['assignments'] !== [])
                    <div class="space-y-2">
                        @foreach($rel['assignments'] as $assignment)
                            <div class="border border-white/10 bg-black/20 p-3 text-xs">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <strong class="text-white">{{ $assignment['group_name'] }}</strong>
                                        <span class="ml-2 text-white/40 font-mono">{{ $assignment['group_id'] }}</span>
                                    </div>
                                    <span class="border border-white/15 px-2 py-0.5 uppercase text-[11px] {{ $assignment['status'] === 'active' ? 'text-emerald-300' : 'text-amber-200' }}">
                                        {{ $assignment['status'] }}
                                    </span>
                                </div>
                                <div class="mt-2 flex flex-wrap gap-1">
                                    @foreach($assignment['role_names'] as $rName)
                                        <span class="bg-white/5 px-2 py-0.5 text-[11px] text-white/80">{{ $rName }}</span>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs text-white/50">No security groups assigned.</p>
                @endif
            </div>

            {{-- Roles in relationship + missing standard roles --}}
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <h4 class="text-xs font-condensed uppercase tracking-wide text-white/70 mb-2">
                        Roles in Relationship ({{ count($rel['role_names']) }})
                    </h4>
                    <div class="flex flex-wrap gap-1.5">
                        @forelse($rel['role_names'] as $roleName)
                            <span class="border border-white/10 bg-white/5 px-2 py-0.5 text-xs text-white/80">{{ $roleName }}</span>
                        @empty
                            <span class="text-xs text-white/40">None</span>
                        @endforelse
                    </div>
                </div>

                @if($rel['missing_standard_roles'] !== [])
                    <div>
                        <h4 class="text-xs font-condensed uppercase tracking-wide text-amber-200 mb-2">
                            Missing Standard Roles ({{ count($rel['missing_standard_roles']) }})
                        </h4>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($rel['missing_standard_roles'] as $missingRole)
                                <span class="border border-amber-400/40 bg-amber-400/10 px-2 py-0.5 text-xs text-amber-100">{{ $missingRole }}</span>
                            @endforeach
                        </div>
                        <p class="mt-2 text-xs text-white/60">
                            Roles cannot be added to an existing relationship. Use <strong>Create standard GDAP relationship</strong> above to issue a replacement with all 11 roles.
                        </p>
                    </div>
                @endif
            </div>
        </div>
    @empty
        <div class="portal-card mb-6 p-6 text-sm text-white/70">
            No GDAP relationships exist for this tenant (reseller relationship only).
            @if($canManageGdap && $gdapEnabled && $gdapConfigured)
                Use <strong>Create standard GDAP relationship</strong> above to request the {{ $templateName }} role set.
            @endif
        </div>
    @endforelse

    <h2 class="section-heading-white !text-lg mt-8 mb-3">GDAP Audit Log</h2>
    <div class="portal-card overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead>
                <tr class="border-b border-white/10 font-condensed uppercase tracking-wide text-white/60">
                    <th class="px-4 py-2.5">When</th>
                    <th class="px-4 py-2.5">Action</th>
                    <th class="px-4 py-2.5">Actor</th>
                    <th class="px-4 py-2.5">Status</th>
                    <th class="px-4 py-2.5">Details</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-white/10">
                @forelse($auditLogs as $log)
                    <tr>
                        <td class="px-4 py-2.5 whitespace-nowrap text-white/70">
                            {{ $log->created_at?->timezone('Europe/London')->format('j M Y H:i') }}
                        </td>
                        <td class="px-4 py-2.5 font-medium text-white">{{ $log->action }}</td>
                        <td class="px-4 py-2.5 text-white/70">{{ $log->user?->name ?? 'System' }}</td>
                        <td class="px-4 py-2.5 text-white/70">
                            @if($log->from_status || $log->to_status)
                                {{ $log->from_status ?? '-' }} -> {{ $log->to_status ?? '-' }}
                            @else
                                -
                            @endif
                        </td>
                        <td class="px-4 py-2.5 text-white/60 font-mono">
                            {{ $log->relationship_id ? \Illuminate\Support\Str::limit($log->relationship_id, 24) : '' }}
                            @if(is_array($log->request_summary) && $log->request_summary !== [])
                                {{ json_encode($log->request_summary) }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-6 text-center text-white/50">No GDAP audit events recorded yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.admin>
