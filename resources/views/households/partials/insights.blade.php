{{-- Activity & rest: day view, weekly activity and weekly rest (InsightsService). --}}
@php
    $insUrl = fn (array $q) => request()->fullUrlWithQuery($q).'#insights';
    $tabs = ['day' => 'Day', 'week-activity' => 'Weekly activity', 'week-rest' => 'Weekly rest'];
    $prev = $insights['previous'] ?? null;
    $next = $insights['next'] ?? null;
    $today = \Carbon\Carbon::now($household->time_zone)->toDateString();
    $dateLabel = $insightView === 'day'
        ? $insights['label']
        : \Carbon\Carbon::parse($insights['from'])->format('j M').' – '.\Carbon\Carbon::parse($insights['to'])->format('j M Y');
    $restText = [
        'not_started' => 'The night has not started yet.',
        'no_data' => 'No sensing data for this night.',
        'no_activity' => 'No movement was detected this night, so rest cannot be estimated.',
        'no_rest' => 'No rest period of 30 minutes or more was found during night-time.',
        'no_wake' => 'No getting up was detected before 12:00. The home may have been empty.',
    ];
@endphp
<section class="card" id="insights" style="margin-bottom:18px">
    <div class="ins-head">
        <div>
            <div class="eyebrow">Graphs</div>
            <h2 style="margin:4px 0 0">Activity &amp; rest</h2>
        </div>
        <nav class="ins-tabs" aria-label="Graph view">
            @foreach($tabs as $key => $text)
                <a href="{{ $insUrl(['view' => $key, 'date' => $insightDate->toDateString()]) }}" class="{{ $insightView === $key ? 'active' : '' }}" @if($insightView === $key) aria-current="page" @endif>{{ $text }}</a>
            @endforeach
        </nav>
        <div class="ins-date">
            <a class="arrow {{ $prev ? '' : 'off' }}" href="{{ $prev ? $insUrl(['view' => $insightView, 'date' => $prev]) : '#insights' }}" aria-label="Earlier">‹</a>
            <form method="get" action="{{ url()->current() }}#insights">
                @foreach(request()->except(['date', 'view']) as $k => $v)@if(is_string($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
                <input type="hidden" name="view" value="{{ $insightView }}">
                <label class="label" for="ins-date" style="margin:0">{{ $dateLabel }}</label>
                <input id="ins-date" type="date" name="date" value="{{ $insightDate->toDateString() }}" max="{{ $today }}" onchange="this.form.submit()" aria-label="Choose a date">
            </form>
            <a class="arrow {{ $next ? '' : 'off' }}" href="{{ $next ? $insUrl(['view' => $insightView, 'date' => $next]) : '#insights' }}" aria-label="Later">›</a>
            @if($insightDate->toDateString() !== $today)<a class="button secondary small" href="{{ $insUrl(['view' => $insightView, 'date' => $today]) }}">Today</a>@endif
        </div>
    </div>

    @if($insightView === 'day')
        @php
            $act = $insights['activity'];
            $rest = $insights['rest'];
            $lanes = collect($insights['lanes'])->map(fn ($l) => $l + ['row' => $l['kind'] === 'door' ? 'door' : ''])->all();
        @endphp
        <h3 class="ins-h">Activity</h3>
        <div class="ins-stats">
            <div class="ins-stat"><div class="k">Total activity</div><div class="v">{{ $act['total'] }}</div><div class="s">Motion in the home{{ $insights['is_today'] ? ' so far today' : '' }}</div></div>
            <div class="ins-stat"><div class="k">Door openings</div><div class="v">{{ $act['door_openings'] }}</div><div class="s">Recorded door sensor openings</div></div>
            <div class="ins-stat"><div class="k">First activity</div><div class="v">{{ $act['first_at'] ? \Carbon\Carbon::parse($act['first_at'])->format('H:i') : '–' }}</div><div class="s">Earliest motion this day</div></div>
            <div class="ins-stat"><div class="k">Last activity</div><div class="v">{{ $act['last_at'] ? \Carbon\Carbon::parse($act['last_at'])->format('H:i') : '–' }}</div><div class="s">Latest motion this day</div></div>
        </div>
        <div class="ins-panel">
            <div class="ins-panel-head">
                <div class="ins-legend"><span><i style="background:#e3efe8;border:1px solid #cfe0d6"></i>No motion</span><span><i style="background:#2f8f63"></i>Motion</span><span><i style="background:#e3a21a"></i>Door open</span><span><i style="background:repeating-linear-gradient(135deg,#fff 0 2px,#cfd9d3 2px 4px);border:1px solid #dbe3de"></i>Not recorded yet</span></div>
                <div class="ins-zoom"><button type="button" data-zoom="out" aria-label="Zoom out">−</button><button type="button" data-zoom="in" aria-label="Zoom in">+</button></div>
            </div>
            @if($lanes === [])
                <div class="empty">No zones or sensors yet. The chart fills in after the Nami Place is synced.</div>
            @else
                @include('households.partials.insights-chart', ['lanes' => $lanes, 'ticks' => $insights['ticks'], 'nowLeft' => $insights['now_left'], 'chartLabel' => 'Activity on '.$insights['label']])
            @endif
        </div>
        @if(collect($lanes)->contains('kind', 'door'))
            @php
                $doorHistory = $insights['door_history'] ?? [];
                $doorSince = $insights['door_history_since'] ?? null;
                $syncMinutes = max(1, (int) config('nami.sync_every_minutes', 1));
            @endphp
            <h3 class="ins-h">Door history</h3>
            <div class="ins-panel">
                @if($doorHistory === [])
                    <div class="empty">No door openings recorded on this day.</div>
                @else
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>Door</th><th>Opened</th><th>Closed</th><th>Open for</th><th>Recorded by</th></tr></thead>
                            <tbody>
                            @foreach(array_reverse(array_slice($doorHistory, -5)) as $row)
                                <tr>
                                    <td><strong>{{ $row['door'] }}</strong></td>
                                    <td>{{ $row['opened'] ?? 'Before recording' }}</td>
                                    <td>@if($row['closed']){{ $row['closed'] }}@elseif($row['open_now'])<span class="badge warn">Still open</span>@else<span class="muted">Not recorded</span>@endif</td>
                                    <td>{{ $row['duration'] ?? '–' }}</td>
                                    <td class="muted">{{ ['webhook' => 'Nami webhook (instant)', 'sync' => 'LIVERN sync', 'demo' => 'Demo data'][$row['recorded_by']] ?? $row['recorded_by'] }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @include('households.partials.show-more', [
                        'href' => route('households.all.door-history', [$household, 'date' => $insights['date'] ?? null]),
                        'total' => count($doorHistory),
                    ])
                @endif
            </div>
            <p class="ins-note">Nami keeps no door history, so LIVERN saves every open and close it receives{{ $doorSince ? ' (recorded since '.\Carbon\Carbon::parse($doorSince)->format('j M Y H:i').')' : '' }}: instantly from the Nami webhook once it is registered, otherwise from the sync every {{ $syncMinutes === 1 ? 'minute' : $syncMinutes.' minutes' }}, which can miss a door that opens and closes between two syncs. Earlier days show "Not recorded yet".</p>
        @endif

        <h3 class="ins-h">Night-time rest</h3>
        <div class="ins-stats">
            <div class="ins-stat"><div class="k">Total rest</div><div class="v">{{ $rest['total'] ?? '–' }}</div><div class="s">{{ $rest['in_progress'] ? 'Resting now' : (($rest['source'] ?? null) === 'nami' ? 'Rest insight from Nami' : (($rest['source'] ?? null) === 'estimate' ? 'Estimated by LIVERN from motion' : 'Still periods during the night')) }}</div></div>
            <div class="ins-stat"><div class="k">Rest interruptions</div><div class="v">{{ $rest['interruptions'] ?? '–' }}</div><div class="s">Short awake moments</div></div>
            <div class="ins-stat"><div class="k">Time to bed</div><div class="v">{{ $rest['bed_time'] ?? '–' }}</div><div class="s">Start of rest</div></div>
            <div class="ins-stat"><div class="k">Time out of bed</div><div class="v">{{ $rest['out_of_bed_time'] ?? ($rest['in_progress'] ? 'Resting' : '–') }}</div><div class="s">First lasting activity</div></div>
        </div>
        <div class="ins-panel">
            <div class="ins-panel-head">
                <div class="ins-legend"><span><i style="background:#dcefe6;border:1px solid #cfe0d6"></i>Awake</span><span><i style="background:#176b4a"></i>Rest</span></div>
                <div class="ins-zoom"><button type="button" data-zoom="out" aria-label="Zoom out">−</button><button type="button" data-zoom="in" aria-label="Zoom in">+</button></div>
            </div>
            @if($rest['status'] !== 'ok' && $rest['segments'] === [])
                <div class="empty">{{ $restText[$rest['status']] ?? 'No rest data.' }}</div>
            @else
                @php
                    $midLeft = collect($rest['ticks'])->firstWhere('label', '00')['left'] ?? null;
                @endphp
                @include('households.partials.insights-chart', [
                    'lanes' => [['name' => 'Home', 'sub' => 'All sensors', 'segments' => $rest['segments']]],
                    'ticks' => $rest['ticks'], 'nowLeft' => $rest['now_left'], 'chartLabel' => 'Night-time rest', 'startHour' => 18, 'hours' => 18,
                    'mid' => $midLeft !== null ? ['left' => $midLeft, 'label' => $insightDate->format('M j')] : null,
                ])
                @if($rest['status'] !== 'ok')<p class="ins-note">{{ $restText[$rest['status']] ?? '' }}</p>@endif
            @endif
        </div>
        <p class="ins-note">Times are in {{ $household->time_zone }}. Activity is Wi-Fi zone motion; the rows below a zone show its sensors. Rest comes from Nami's rest insights when Nami has them; otherwise LIVERN estimates it from still periods of 30 minutes or more between 18:00 and 12:00 that overlap night-time ({{ ($alerts?->settings() ?? \App\Models\AlertRule::DEFAULTS)['night_start'] }}–{{ ($alerts?->settings() ?? \App\Models\AlertRule::DEFAULTS)['night_end'] }}); awake moments up to 10 minutes count as interruptions. Hover a bar for exact times.</p>

    @elseif($insightView === 'week-activity')
        @php
            $max = max(1, collect($insights['days'])->max('total_seconds'));
        @endphp
        <h3 class="ins-h">Weekly activity</h3>
        <div class="ins-stats">
            <div class="ins-stat"><div class="k">Average activity</div><div class="v">{{ $insights['average'] ?? '–' }}</div><div class="s">Per day with activity</div></div>
            <div class="ins-stat"><div class="k">Door openings</div><div class="v">{{ $insights['door_openings'] }}</div><div class="s">These 7 days</div></div>
            <div class="ins-stat"><div class="k">Most active day</div><div class="v">{{ collect($insights['days'])->sortByDesc('total_seconds')->first()['total_seconds'] > 0 ? \Carbon\Carbon::parse(collect($insights['days'])->sortByDesc('total_seconds')->first()['date'])->format('D') : '–' }}</div><div class="s">{{ collect($insights['days'])->sortByDesc('total_seconds')->first()['total'] }}</div></div>
            <div class="ins-stat"><div class="k">Days with activity</div><div class="v">{{ collect($insights['days'])->where('total_seconds', '>', 0)->count() }} / 7</div><div class="s">{{ \Carbon\Carbon::parse($insights['from'])->format('j M') }} – {{ \Carbon\Carbon::parse($insights['to'])->format('j M') }}</div></div>
        </div>
        <div class="ins-panel">
            <div class="ins-panel-head"><div class="ins-legend"><span><i style="background:#2f8f63"></i>Activity time per day</span></div></div>
            <div class="ins-bars" role="img" aria-label="Activity time per day">
                @foreach($insights['days'] as $d)
                    <div class="col"><span class="val">{{ $d['total_seconds'] ? $d['total'] : '' }}</span>
                        <span class="bar" style="height:{{ round($d['total_seconds'] / $max * 100, 2) }}%" data-tip="{{ \Carbon\Carbon::parse($d['date'])->format('l j M') }}" data-range="Activity {{ $d['total'] }} · {{ $d['door_openings'] }} door opening(s)"></span></div>
                @endforeach
            </div>
            <div class="ins-bars-x">@foreach($insights['days'] as $d)<span>{{ $d['label'] }}</span>@endforeach</div>
            <details style="margin-top:12px"><summary class="muted" style="cursor:pointer;font-size:13px">Show data</summary>
                <div class="table-wrap"><table><thead><tr><th>Day</th><th>Activity</th><th>Door openings</th><th>First activity</th><th>Last activity</th></tr></thead><tbody>
                @foreach($insights['days'] as $d)
                    <tr><td><a href="{{ $insUrl(['view' => 'day', 'date' => $d['date']]) }}">{{ \Carbon\Carbon::parse($d['date'])->format('D j M') }}</a></td><td>{{ $d['total'] }}</td><td>{{ $d['door_openings'] }}</td><td>{{ $d['first_at'] ?? '–' }}</td><td>{{ $d['last_at'] ?? '–' }}</td></tr>
                @endforeach
                </tbody></table></div>
            </details>
        </div>

    @else
        @php
            $nightLanes = collect($insights['nights'])->map(fn ($n) => [
                'name' => \Carbon\Carbon::parse($n['date'])->format('D j'),
                'sub' => $n['status'] === 'ok' ? $n['total'] : ($n['status'] === 'no_wake' ? 'no getting up' : ''),
                'segments' => $n['segments'],
            ])->all();
        @endphp
        <h3 class="ins-h">Weekly rest</h3>
        <div class="ins-stats">
            <div class="ins-stat"><div class="k">Average rest</div><div class="v">{{ $insights['average'] ?? '–' }}</div><div class="s">{{ $insights['nights_counted'] }} night(s) with rest</div></div>
            @php
                $ok = collect($insights['nights'])->where('status', 'ok')->where('in_progress', false);
            @endphp
            <div class="ins-stat"><div class="k">Usual time to bed</div><div class="v">{{ $ok->isNotEmpty() ? $ok->sortBy(fn ($n) => ((int) substr($n['bed_time'], 0, 2) + 6) % 24 * 60 + (int) substr($n['bed_time'], 3))->values()[intdiv($ok->count(), 2)]['bed_time'] : '–' }}</div><div class="s">Median of the week</div></div>
            <div class="ins-stat"><div class="k">Usual time out of bed</div><div class="v">{{ $ok->whereNotNull('out_of_bed_time')->isNotEmpty() ? $ok->whereNotNull('out_of_bed_time')->sortBy('out_of_bed_time')->values()[intdiv($ok->whereNotNull('out_of_bed_time')->count(), 2)]['out_of_bed_time'] : '–' }}</div><div class="s">Median of the week</div></div>
            <div class="ins-stat"><div class="k">Interruptions</div><div class="v">{{ $ok->sum('interruptions') }}</div><div class="s">Across these nights</div></div>
        </div>
        <div class="ins-panel">
            <div class="ins-panel-head">
                <div class="ins-legend"><span><i style="background:#dcefe6;border:1px solid #cfe0d6"></i>Awake</span><span><i style="background:#176b4a"></i>Rest</span></div>
                <div class="ins-zoom"><button type="button" data-zoom="out" aria-label="Zoom out">−</button><button type="button" data-zoom="in" aria-label="Zoom in">+</button></div>
            </div>
            @include('households.partials.insights-chart', ['lanes' => $nightLanes, 'ticks' => $insights['ticks'], 'chartLabel' => 'Rest per night', 'startHour' => 18, 'hours' => 18])
            <details style="margin-top:12px"><summary class="muted" style="cursor:pointer;font-size:13px">Show data</summary>
                <div class="table-wrap"><table><thead><tr><th>Night ending</th><th>Rest</th><th>To bed</th><th>Out of bed</th><th>Interruptions</th><th>Status</th></tr></thead><tbody>
                @foreach($insights['nights'] as $n)
                    <tr><td><a href="{{ $insUrl(['view' => 'day', 'date' => $n['date']]) }}">{{ \Carbon\Carbon::parse($n['date'])->format('D j M') }}</a></td><td>{{ $n['total'] ?? '–' }}</td><td>{{ $n['bed_time'] ?? '–' }}</td><td>{{ $n['out_of_bed_time'] ?? '–' }}</td><td>{{ $n['interruptions'] ?? '–' }}</td>
                        <td><span class="ins-status {{ $n['status'] === 'ok' ? 'ok' : '' }}">{{ $n['status'] === 'ok' ? ($n['in_progress'] ? 'Resting now' : 'Rest found') : ($restText[$n['status']] ?? $n['status']) }}</span></td></tr>
                @endforeach
                </tbody></table></div>
            </details>
        </div>
        <p class="ins-note">Each row is one night, from 18:00 the evening before to 12:00. Averages only count nights where getting up was detected.</p>
    @endif
    <div class="ins-tip" role="tooltip" aria-hidden="true"><div class="t"></div><div class="b"><b></b><span></span></div></div>
</section>
<script>
// Bound once on the document, so tooltips and zoom keep working after live updates replace #insights.
(function () {
    if (window.livernInsightsBound) return;
    window.livernInsightsBound = true;
    var zooms = {}; // panel index -> zoom level, kept across live updates
    function panels() { return Array.prototype.slice.call(document.querySelectorAll('#insights .ins-panel')); }
    function applyZoom(panel) {
        var z = zooms[panels().indexOf(panel)] || 1;
        panel.querySelectorAll('.ins-inner').forEach(function (el) { el.style.setProperty('--zoom', z); });
        var out = panel.querySelector('[data-zoom=out]'), inn = panel.querySelector('[data-zoom=in]');
        if (out) out.disabled = z <= 1;
        if (inn) inn.disabled = z >= 8;
    }
    function applyAll() { panels().forEach(applyZoom); }
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('#insights [data-zoom]');
        if (!btn) return;
        var panel = btn.closest('.ins-panel'), i = panels().indexOf(panel), z = zooms[i] || 1;
        zooms[i] = btn.dataset.zoom === 'in' ? Math.min(8, z * 2) : Math.max(1, z / 2);
        applyZoom(panel);
    });
    document.addEventListener('mousemove', function (e) {
        var tip = document.querySelector('#insights .ins-tip');
        if (!tip) return;
        var seg = e.target.closest && e.target.closest('#insights [data-tip]');
        if (!seg) { tip.style.display = 'none'; return; }
        if (seg.hasAttribute('title')) { seg.dataset.title = seg.getAttribute('title'); seg.removeAttribute('title'); }
        var row = seg.closest('.ins-row'), chart = row && row.closest('[data-ins-chart]'), head = '';
        if (chart) {
            // Time under the pointer, like the hover header in care dashboards.
            var r = row.getBoundingClientRect(), f = Math.min(1, Math.max(0, (e.clientX - r.left) / r.width));
            var minutes = Math.round(f * Number(chart.dataset.hours) * 60);
            var h = (Number(chart.dataset.start) + Math.floor(minutes / 60)) % 24, m = minutes % 60;
            head = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
        }
        tip.querySelector('.t').textContent = head || seg.dataset.tip;
        tip.querySelector('.t').style.display = head ? '' : 'none';
        tip.querySelector('b').textContent = seg.dataset.tip;
        tip.querySelector('.b span').textContent = seg.dataset.range;
        tip.style.display = 'block';
        var x = Math.min(window.innerWidth - tip.offsetWidth - 8, e.clientX + 14), y = e.clientY - tip.offsetHeight - 12;
        tip.style.left = Math.max(8, x) + 'px';
        tip.style.top = (y < 8 ? e.clientY + 18 : y) + 'px';
    });
    document.addEventListener('livern:updated', applyAll);
    applyAll();
})();
</script>
