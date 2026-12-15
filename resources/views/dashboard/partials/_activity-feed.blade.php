@php
    $variant = $variant ?? 'glance';
    $now = \Illuminate\Support\Carbon::now('Europe/London');
    $uid = 'act-'.substr(sha1(uniqid((string) mt_rand(), true)), 0, 10);
    $bounds = [
        'today' => [
            $now->copy()->startOfDay()->getTimestamp(),
            $now->copy()->endOfDay()->getTimestamp(),
        ],
        'week' => [
            $now->copy()->startOfWeek(\Illuminate\Support\Carbon::MONDAY)->startOfDay()->getTimestamp(),
            $now->copy()->endOfWeek(\Illuminate\Support\Carbon::SUNDAY)->endOfDay()->getTimestamp(),
        ],
        'month' => [
            $now->copy()->startOfMonth()->startOfDay()->getTimestamp(),
            $now->copy()->endOfMonth()->endOfDay()->getTimestamp(),
        ],
    ];
    $prepared = [];
    foreach ($items as $index => $item) {
        $ts = null;
        $atLabel = null;
        try {
            if (filled($item['at'] ?? null)) {
                $at = \Illuminate\Support\Carbon::parse($item['at'])->timezone('Europe/London');
                $ts = $at->getTimestamp();
                $atLabel = $at->format('d M · H:i');
            }
        } catch (\Throwable) {
            $ts = null;
        }
        $source = (string) ($item['source'] ?? '');
        $sourceLabel = match ($source) {
            'support' => 'Support',
            'security' => 'Security',
            'backup' => 'Backup',
            default => 'Update',
        };
        $actions = [];
        foreach (is_array($item['actions'] ?? null) ? $item['actions'] : [] as $action) {
            if (! is_array($action)) {
                continue;
            }
            $actions[] = [
                'title' => (string) ($action['title'] ?? 'Update'),
                'badge' => filled($action['badge'] ?? null) ? (string) $action['badge'] : null,
            ];
        }
        $prepared[] = [
            'key' => 'a'.$index,
            'ts' => $ts,
            'atLabel' => $atLabel,
            'title' => (string) ($item['title'] ?? 'Update'),
            'text' => (string) ($item['text'] ?? ''),
            'badge' => filled($item['badge'] ?? null) ? (string) $item['badge'] : null,
            'ref' => filled($item['ref'] ?? null) ? (string) $item['ref'] : null,
            'source' => $sourceLabel,
            'href' => filled($item['href'] ?? null) ? (string) $item['href'] : null,
            'detailUrl' => filled($item['detail_url'] ?? null) ? (string) $item['detail_url'] : null,
            'body' => filled($item['body'] ?? null) ? (string) $item['body'] : null,
            'actions' => $actions,
        ];
    }
    $defaultRange = 'month';
    foreach (['month', 'week', 'today'] as $candidate) {
        $lo = $bounds[$candidate][0];
        $hi = $bounds[$candidate][1];
        foreach ($prepared as $row) {
            if ($row['ts'] === null || ($row['ts'] >= $lo && $row['ts'] <= $hi)) {
                $defaultRange = $candidate;
                break 2;
            }
        }
    }
@endphp
<style>
    .activity-toolbar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; margin-bottom: 12px; }
    .activity-filters { display: flex; flex-wrap: wrap; gap: 6px; }
    .activity-chip, .activity-size {
        border: 1px solid {{ $variant === 'report' ? '#ffd2b0' : '#0f3048' }};
        background: transparent;
        color: {{ $variant === 'report' ? '#071f2e' : '#fff' }};
        font-size: 12px;
        font-weight: 600;
        padding: 6px 10px;
        cursor: pointer;
    }
    .activity-chip.is-on { background: #FF7000; border-color: #FF7000; color: #fff; }
    .activity-size { padding: 6px 8px; }
    .activity-row {
        display: grid;
        grid-template-columns: 6.5rem minmax(0, 1.5fr) minmax(0, 1fr) auto;
        gap: 6px 14px;
        align-items: center;
        padding: 8px 4px;
        border-top: 1px solid {{ $variant === 'report' ? '#f0e6dc' : '#0f3048' }};
        cursor: pointer;
    }
    .activity-row:hover { background: {{ $variant === 'report' ? '#fff8f3' : 'rgba(255,255,255,.04)' }}; }
    .activity-row.is-hidden { display: none; }
    .activity-subject { font-size: 13px; font-weight: 600; line-height: 1.3; color: {{ $variant === 'report' ? '#071f2e' : '#fff' }}; }
    .activity-meta, .activity-action { font-size: 12px; line-height: 1.35; color: {{ $variant === 'report' ? '#666' : 'rgba(255,255,255,.72)' }}; }
    .activity-detail {
        display: none;
        grid-column: 1 / -1;
        padding: 8px 10px 10px;
        background: {{ $variant === 'report' ? '#fff8f3' : 'rgba(255,255,255,.04)' }};
        border: 1px solid {{ $variant === 'report' ? '#ffd2b0' : 'rgba(255,112,0,.35)' }};
    }
    .activity-row.is-open .activity-detail { display: block; }
    .glance-activity-badge, .rp-activity-badge { margin-top: 0; }
    @media (max-width: 720px) {
        .activity-row { grid-template-columns: 1fr auto; align-items: start; }
        .activity-subject, .activity-action { grid-column: 1 / -1; }
    }
</style>
<div
    id="{{ $uid }}"
    class="onit-activity"
    data-range="{{ $defaultRange }}"
    data-page-size="5"
    data-shown="5"
    data-bounds='@json($bounds)'
>
    <div class="activity-toolbar">
        <div class="activity-filters" role="group" aria-label="When">
            <button type="button" class="activity-chip {{ $defaultRange === 'today' ? 'is-on' : '' }}" data-range-btn="today">Today</button>
            <button type="button" class="activity-chip {{ $defaultRange === 'week' ? 'is-on' : '' }}" data-range-btn="week">This week</button>
            <button type="button" class="activity-chip {{ $defaultRange === 'month' ? 'is-on' : '' }}" data-range-btn="month">This month</button>
        </div>
        <label class="activity-meta" style="display:inline-flex;align-items:center;gap:8px">
            Show
            <select class="activity-size" data-page-size aria-label="How many to show">
                <option value="5" selected>5</option>
                <option value="10">10</option>
                <option value="25">25</option>
            </select>
        </label>
    </div>
    <p class="activity-meta" style="margin:0 0 8px" data-summary></p>
    <div data-list>
        @foreach($prepared as $item)
            <div
                class="activity-row"
                data-row
                data-ts="{{ $item['ts'] === null ? '' : $item['ts'] }}"
                data-key="{{ $item['key'] }}"
                @if($item['detailUrl']) data-detail-url="{{ $item['detailUrl'] }}" @endif
            >
                <div class="activity-meta">{{ $item['atLabel'] ?: $item['source'] }}</div>
                <div style="min-width:0">
                    @if($item['ref'])
                        <div class="activity-meta">{{ $item['source'] }} · {{ $item['ref'] }}</div>
                    @endif
                    <div class="activity-subject">{{ $item['title'] }}</div>
                </div>
                <div class="activity-action">{{ $item['text'] }}</div>
                <div>
                    @if($item['badge'])
                        <span class="{{ $variant === 'report' ? 'rp-activity-badge' : 'glance-activity-badge' }}">{{ $item['badge'] }}</span>
                    @endif
                </div>
                <div class="activity-detail" data-detail @click.stop>
                    @if($item['body'])
                        <p class="activity-action" style="margin:0 0 8px">{{ $item['body'] }}</p>
                    @endif
                    @if($item['actions'] !== [])
                        <ul style="margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:6px">
                            @foreach($item['actions'] as $action)
                                <li class="activity-subject">
                                    <span>{{ $action['title'] }}</span>
                                    @if($action['badge'])
                                        <span class="{{ $variant === 'report' ? 'rp-activity-badge' : 'glance-activity-badge' }}">{{ $action['badge'] }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <p class="activity-meta" style="margin:0;display:none" data-loading>Loading this action...</p>
                    <p class="activity-meta" style="margin:0;display:none" data-error>We could not load the detail just now.</p>
                    <ul style="margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:8px" data-remote-rows></ul>
                    @if($item['href'])
                        <a href="{{ $item['href'] }}" style="display:inline-block;margin-top:8px;color:#FF7000;font-size:12px;font-weight:700" @click.stop>Open the full record</a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
    <p class="activity-meta" style="margin:12px 0 0;display:none" data-empty>Nothing in this period. Try a wider range.</p>
    <button type="button" class="activity-chip" style="margin-top:10px;display:none" data-more>Show more</button>
</div>
<script>
(function () {
    var root = document.getElementById(@json($uid));
    if (! root || root.dataset.bound === '1') {
        return;
    }
    root.dataset.bound = '1';

    var bounds = {};
    try {
        bounds = JSON.parse(root.getAttribute('data-bounds') || '{}');
    } catch (e) {
        bounds = {};
    }

    var labels = { today: 'today', week: 'this week', month: 'this month' };
    var summary = root.querySelector('[data-summary]');
    var empty = root.querySelector('[data-empty]');
    var more = root.querySelector('[data-more]');
    var pageSelect = root.querySelector('[data-page-size]');
    var rows = Array.prototype.slice.call(root.querySelectorAll('[data-row]'));

    function range() {
        return root.dataset.range || 'month';
    }
    function pageSize() {
        return Math.max(1, parseInt(root.dataset.pageSize || '5', 10) || 5);
    }
    function shown() {
        return Math.max(1, parseInt(root.dataset.shown || '5', 10) || 5);
    }
    function boundFor(name) {
        var raw = bounds[name];
        if (! Array.isArray(raw) || raw.length < 2) {
            return null;
        }
        return [Number(raw[0]), Number(raw[1])];
    }
    function matches(row) {
        var rawTs = row.getAttribute('data-ts');
        if (rawTs === null || rawTs === '') {
            return true;
        }
        var ts = Number(rawTs);
        if (Number.isNaN(ts)) {
            return true;
        }
        var bound = boundFor(range());
        if (! bound) {
            return true;
        }
        return ts >= bound[0] && ts <= bound[1];
    }
    function matchingRows() {
        return rows.filter(matches);
    }
    function paint() {
        var match = matchingRows();
        var limit = shown();
        var count = match.length;
        rows.forEach(function (row) {
            row.classList.remove('is-open');
            row.classList.add('is-hidden');
            row.removeAttribute('data-index');
        });
        match.forEach(function (row, index) {
            if (index < limit) {
                row.classList.remove('is-hidden');
                row.setAttribute('data-index', String(index));
            }
        });
        root.querySelectorAll('[data-range-btn]').forEach(function (btn) {
            btn.classList.toggle('is-on', btn.getAttribute('data-range-btn') === range());
        });
        if (summary) {
            if (count === 0) {
                summary.textContent = 'Nothing ' + (labels[range()] || 'in this period') + '.';
            } else {
                summary.textContent = 'Showing ' + Math.min(limit, count) + ' of ' + count + ' · ' + (labels[range()] || '');
            }
        }
        if (empty) {
            empty.style.display = count === 0 ? '' : 'none';
        }
        if (more) {
            more.style.display = (count > limit && limit < 40) ? '' : 'none';
        }
    }

    root.querySelectorAll('[data-range-btn]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            root.dataset.range = btn.getAttribute('data-range-btn') || 'month';
            root.dataset.shown = String(pageSize());
            paint();
        });
    });
    if (pageSelect) {
        pageSelect.addEventListener('change', function () {
            root.dataset.pageSize = String(pageSelect.value || '5');
            root.dataset.shown = String(pageSelect.value || '5');
            paint();
        });
    }
    if (more) {
        more.addEventListener('click', function () {
            var start = shown();
            var next = Math.min(40, start + pageSize(), matchingRows().length);
            root.dataset.shown = String(next);
            paint();
            var row = root.querySelector('[data-index="' + start + '"]');
            if (row && row.scrollIntoView) {
                row.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    }
    rows.forEach(function (row) {
        row.addEventListener('click', function () {
            var open = row.classList.contains('is-open');
            rows.forEach(function (other) { other.classList.remove('is-open'); });
            if (open) {
                return;
            }
            row.classList.add('is-open');
            var url = row.getAttribute('data-detail-url');
            if (! url || row.dataset.detailLoaded === '1' || row.dataset.detailLoading === '1') {
                return;
            }
            var loading = row.querySelector('[data-loading]');
            var error = row.querySelector('[data-error]');
            var remote = row.querySelector('[data-remote-rows]');
            row.dataset.detailLoading = '1';
            if (loading) loading.style.display = '';
            if (error) error.style.display = 'none';
            fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            })
                .then(function (response) {
                    if (! response.ok) {
                        throw new Error('unavailable');
                    }
                    return response.json();
                })
                .then(function (data) {
                    var actions = Array.isArray(data.actions) ? data.actions : [];
                    if (remote) {
                        remote.innerHTML = '';
                        actions.forEach(function (action) {
                            var li = document.createElement('li');
                            var title = document.createElement('div');
                            title.className = 'activity-subject';
                            title.textContent = (action && action.title) ? action.title : 'Update';
                            if (action && action.at) {
                                title.textContent += ' · ' + action.at;
                            }
                            li.appendChild(title);
                            if (action && action.text) {
                                var text = document.createElement('p');
                                text.className = 'activity-action';
                                text.style.margin = '2px 0 0';
                                text.textContent = action.text;
                                li.appendChild(text);
                            }
                            remote.appendChild(li);
                        });
                    }
                    row.dataset.detailLoaded = '1';
                })
                .catch(function () {
                    if (error) error.style.display = '';
                    row.dataset.detailLoaded = '1';
                })
                .finally(function () {
                    row.dataset.detailLoading = '0';
                    if (loading) loading.style.display = 'none';
                });
        });
    });

    paint();
})();
</script>
