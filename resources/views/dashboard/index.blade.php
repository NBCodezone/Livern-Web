@extends('layouts.app')
@section('title', 'Your households')
@section('content')
<div class="section-head">
    <div><div class="eyebrow">Private spaces</div><h1>Your households</h1><p class="muted">Choose a home to view its activity and devices.</p></div>
    <a class="button" href="{{ route('households.create') }}">Add household</a>
</div>
@if($households->isNotEmpty())
<section class="card" style="margin-bottom:18px" data-live="glance">
    <div class="section-head"><h2 style="margin:0">Today at a glance</h2><span class="muted" style="font-size:12px">Times are shown in each household's local time zone</span></div>
    <div class="table-wrap"><table>
        <thead><tr><th>Household</th><th>Out of bed today</th><th>Today's activity</th><th>Last night's rest</th><th>Rest average</th></tr></thead>
        <tbody>
        @foreach($households as $household)
            @php
                $row = $overview[$household->id];
                $restSeconds = $row['last_night_status'] === 'ok' ? $row['last_night_rest_seconds'] : null;
            @endphp
            <tr>
                <td><a href="{{ route('households.show', $household) }}" style="font-weight:650">{{ $household->name }}</a></td>
                <td>@if($row['out_of_bed_today'])<span style="color:#1f7a4a">&#10003;</span> {{ $row['out_of_bed_today'] }}@elseif($row['resting_now'])<span class="muted">Resting</span>@else<span class="muted">–</span>@endif</td>
                <td>{{ $row['today_activity'] }}</td>
                <td>
                    @if($restSeconds !== null)
                        <div style="position:relative;width:120px;height:8px;border-radius:999px;background:linear-gradient(90deg,#f1b8b0 0 58%,#9fd6b5 58% 75%,#f1b8b0 75%)" title="Common range 7–9 hours">
                            <span style="position:absolute;top:-3px;left:calc({{ min(100, round($restSeconds / 43200 * 100, 1)) }}% - 5px);width:0;height:0;border-left:5px solid transparent;border-right:5px solid transparent;border-bottom:7px solid #14251e"></span>
                        </div>
                        <div style="font-size:12px;margin-top:4px">{{ $row['last_night_rest'] }}</div>
                    @elseif($row['last_night_status'] === 'no_wake')
                        <span class="muted">No getting up detected</span>
                    @else
                        <span class="muted">–</span>
                    @endif
                </td>
                <td>{{ $row['rest_average'] ?? '–' }}@if($row['nights_counted'])<div class="muted" style="font-size:11px">Last 7 days · {{ $row['nights_counted'] }} night(s)</div>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</section>
@endif
<div class="grid grid-3">
    @forelse($households as $household)
        <a class="card" href="{{ route('households.show', $household) }}">
            <div class="eyebrow">Household</div><h2 style="margin-top:8px">{{ $household->name }}</h2>
            <p class="muted">{{ $household->time_zone }} · {{ $household->pivot->role }}</p>
            <span class="badge">{{ $household->users()->count() }} member(s)</span>
        </a>
    @empty
        <div class="card"><p class="muted">You do not belong to a household yet.</p><a class="button" href="{{ route('households.create') }}">Create household</a></div>
    @endforelse
</div>
@php
    $linked = $households->filter(fn ($h) => $h->namiPlace);
@endphp
@include('households.partials.auto-sync', [
    'syncUrls' => $linked->map(fn ($h) => route('households.nami.live', $h))->all(),
    'versions' => $linked->map(fn ($h) => $h->liveVersion())->all(),
    'syncStale' => $linked->contains(fn ($h) => ! $h->namiPlace->last_sync_at || $h->namiPlace->last_sync_at->lt(now()->subSeconds(\App\Services\NamiIntegrationService::AUTO_SYNC_AFTER_SECONDS))),
])
@endsection
