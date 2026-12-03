@extends('layouts.app')
@section('title', 'Daily summary')
@section('content')
<div class="section-head">
    <div><div class="eyebrow">Daily activity · {{ now($household->time_zone)->format('l, F j') }}</div><h1>{{ $household->name }}</h1></div>
    <a class="button secondary" href="{{ route('households.show', $household) }}">Back to dashboard</a>
</div>
<section class="card">
    <div class="notice">{{ $summary }}</div>
    <div class="grid grid-3" style="margin-bottom:20px">
        <div><div class="metric">{{ $events->count() }}</div><div class="metric-label">Recorded events</div></div>
        <div><div class="metric">{{ $data['motion_count'] }}</div><div class="metric-label">Motion events</div></div>
        <div><div class="metric">{{ $data['door_open_count'] }}</div><div class="metric-label">Door openings</div></div>
    </div>
    <h2>Motion by hour</h2>
    <x-bar-chart label="Motion events per hour today" :label-every="3" :points="collect($data['hourly_motion'])->map(fn ($v, $hour) => [
        'label' => sprintf('%02d', $hour), 'tooltip' => sprintf('%02d:00–%02d:59', $hour, $hour), 'value' => $v,
    ])->values()->all()"/>
    @if($data['offline_devices'] || $data['low_battery_devices'])
        <div class="notice warning" style="margin-top:16px">
            @if($data['offline_devices'])Offline: {{ implode(', ', $data['offline_devices']) }}. @endif
            @if($data['low_battery_devices'])Low battery: {{ implode(', ', $data['low_battery_devices']) }}.@endif
        </div>
    @endif
    <div style="height:18px"></div>
    <h2>Today’s timeline</h2>
    @forelse($events as $event)
        <div class="list-row">
            <div><div class="list-main">{{ str_replace(['-', '_'], ' ', ucfirst($event->event_type)) }}@if($event->device) · {{ $event->device->name ?: $event->device->external_id }}@endif</div><div class="list-sub">{{ $event->source }}</div></div>
            <time class="event-time">{{ $event->occurred_at->timezone($household->time_zone)->format('H:i:s') }}</time>
        </div>
    @empty
        <div class="empty">No events recorded for this household today.</div>
    @endforelse
</section>
@endsection
