@extends('layouts.app')
@section('title', $household->name)
@section('content')
<div class="section-head">
    <div>
        <div class="eyebrow">Household dashboard · {{ $household->time_zone }}</div>
        <h1>{{ $household->name }}</h1>
        <span class="badge">{{ ucfirst($role) }} access</span>
        @if($household->namiPlace)<span class="badge">{{ $household->namiPlace->name ?: 'Nami Place '.$household->namiPlace->place_id }}</span>@else<span class="badge neutral">Nami not connected</span>@endif
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;justify-content:flex-end">
        <a class="button secondary" href="{{ route('households.summary', $household) }}">Today’s summary</a>
        @include('households.partials.manage-menu')
    </div>
</div>

@if(! $household->namiPlace)
    <section class="card" style="margin:20px 0;border-color:#cce5d2;background:linear-gradient(130deg,#e7f4eb,#fff 70%)">
        <h2 style="margin-bottom:6px">Connect your home</h2>
        @if($role === 'admin')
            <p class="muted" style="margin:0 0 14px">Create a Nami Place for this home in one step, or choose one LIVERN registered for you. Then pair your sensors with a link.</p>
            <a class="button" href="{{ route('households.manage.sensors', $household) }}">Set up home &amp; sensors</a>
        @else
            <p class="muted" style="margin:0">A household administrator has not connected the sensors yet.</p>
        @endif
    </section>
@endif

<section class="grid grid-4" style="margin:20px 0" data-live="metrics">
    <article class="card"><div class="metric">{{ $devices->count() }}</div><div class="metric-label">Devices</div></article>
    <article class="card"><div class="metric">{{ $devices->where('online', true)->count() }}</div><div class="metric-label">Online now</div></article>
    <article class="card"><div class="metric">{{ $todayEventsCount }}</div><div class="metric-label">Events today</div></article>
    <article class="card"><div class="metric">{{ $members->count() }}</div><div class="metric-label">Family members</div></article>
</section>

@include('households.partials.insights-styles')
<div data-live="insights">@include('households.partials.insights')</div>

@include('households.partials.overview-styles')
<div data-live="doors">@include('households.partials.doors', ['limit' => 5])</div>

<div data-live="zones">@include('households.partials.zones')</div>
<div data-live="timeline">@include('households.partials.timeline')</div>

<section class="grid grid-2" style="margin-bottom:18px" data-live="motion-charts">
    <article class="card">
        <h2>Motion today, by hour</h2>
        <x-bar-chart label="Motion events per hour today" :label-every="3" :points="collect($hourly)->map(fn ($v, $hour) => [
            'label' => sprintf('%02d', $hour), 'tooltip' => sprintf('%02d:00–%02d:59', $hour, $hour), 'value' => $v,
        ])->values()->all()"/>
    </article>
    <article class="card">
        <h2>Motion over the last 7 days</h2>
        <x-bar-chart label="Motion events per day, last 7 days" :points="collect($daily)->map(fn ($d) => [
            'label' => \Carbon\Carbon::parse($d['date'])->format('D'), 'tooltip' => \Carbon\Carbon::parse($d['date'])->format('D j M'), 'value' => $d['motion_count'],
        ])->all()"/>
    </article>
</section>

<div class="grid grid-2" style="margin-bottom:18px">
    <section class="card" data-live="alerts">
        <div class="section-head"><h2 style="margin:0">Alerts</h2><span class="badge {{ $openAlertsCount > 0 ? 'warn' : 'neutral' }}">{{ $openAlertsCount }} open</span></div>
        @forelse($recentAlerts as $alert)
            @include('households.partials.alert-row')
        @empty
            <div class="empty">No alerts yet. Alerts appear here once alert settings are saved.</div>
        @endforelse
        @include('households.partials.show-more', ['href' => route('households.all.alerts', $household), 'total' => $alertsTotal])
    </section>

    <section class="card" data-live="recent">
        <div class="section-head"><h2 style="margin:0">Recent activity</h2><a href="{{ route('households.summary', $household) }}">Full day</a></div>
        @forelse($events as $event)
            @include('households.partials.event-row')
        @empty
            <div class="empty">No activity stored yet. Connect a Nami Place and run a sync, or wait for approved event delivery.</div>
        @endforelse
        @include('households.partials.show-more', ['href' => route('households.all.activity', $household), 'total' => $eventsTotal])
    </section>
</div>

<div class="grid grid-2">
    <section class="card">
        <div class="section-head"><h2 style="margin:0">Family</h2><span class="badge">{{ $members->count() }} member(s)</span></div>
        @foreach($members->take(5) as $member)
            @include('households.partials.member-row')
        @endforeach
        @include('households.partials.show-more', ['href' => route('households.manage.family', $household), 'total' => $members->count()])
        @if($role === 'admin')
            <div class="form-actions"><a class="button small" href="{{ route('households.manage.family', $household) }}">Invite family</a></div>
        @endif
    </section>

    <section class="card">
        <div class="section-head"><h2 style="margin:0">Home &amp; sensors</h2><span class="badge {{ $household->namiPlace ? '' : 'neutral' }}">{{ $household->namiPlace ? 'Connected' : 'Setup needed' }}</span></div>
        @if($household->namiPlace)
            <p style="margin-top:0"><strong>{{ $household->namiPlace->name ?: 'Nami Place' }}</strong><br><span class="muted">Place ID {{ $household->namiPlace->place_id }} · Last sync {{ $household->namiPlace->last_sync_at?->diffForHumans() ?? 'not synced' }}</span></p>
            <p class="muted" style="font-size:13px">Devices and activity sync automatically: when someone signs in or opens this page, and every few minutes in the background.</p>
        @else
            <p class="muted" style="margin-top:0">No Nami Place is connected to this home yet.</p>
        @endif
        <p class="muted" style="font-size:13px;margin-bottom:0">Alert settings: <strong>{{ $alerts ? 'active' : 'not set up' }}</strong></p>
        <div class="form-actions" style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="button small" href="{{ route('households.manage.sensors', $household) }}">{{ $role === 'admin' ? ($household->namiPlace ? 'Pair devices' : 'Set up home & sensors') : 'View sensors' }}</a>
            <a class="button small secondary" href="{{ route('households.manage.alerts', $household) }}">Alert settings</a>
        </div>
    </section>
</div>
@include('households.partials.auto-sync', [
    'syncUrls' => $household->namiPlace ? [route('households.nami.live', $household)] : [],
    'versions' => [$household->liveVersion()],
    'syncStale' => ! $needsLoading && $household->namiPlace && (! $household->namiPlace->last_sync_at || $household->namiPlace->last_sync_at->lt(now()->subSeconds(\App\Services\NamiIntegrationService::AUTO_SYNC_AFTER_SECONDS))),
])
@if($needsLoading)
    @include('households.partials.loading', ['progress' => $progress, 'liveUrl' => route('households.nami.live', $household)])
@endif
@endsection
