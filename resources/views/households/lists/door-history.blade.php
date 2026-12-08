@extends('layouts.app')
@section('title', 'Door history · '.$household->name)
@section('content')
@include('households.partials.page-head', ['title' => 'Door history', 'subtitle' => 'Every door opening on '.$label.', newest first.'])
<section class="card">
    <form method="get" class="inline-form" style="margin-bottom:14px">
        <div><label for="date" style="margin-top:0">Day</label><input id="date" name="date" type="date" value="{{ $date->toDateString() }}" max="{{ now($household->time_zone)->toDateString() }}"></div>
        <button class="button small secondary" type="submit">Show</button>
        <a class="button small secondary" href="{{ route('households.all.door-history', [$household, 'date' => $date->subDay()->toDateString()]) }}">← Previous day</a>
    </form>
    @if($rows === [])
        <div class="empty">No door openings recorded on this day.</div>
    @else
        <div class="table-wrap">
            <table>
                <thead><tr><th>Door</th><th>Opened</th><th>Closed</th><th>Open for</th><th>Recorded by</th></tr></thead>
                <tbody>
                @foreach(array_reverse($rows) as $row)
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
    @endif
</section>
@endsection
