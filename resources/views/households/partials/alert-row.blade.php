{{-- One alert row. Needs $alert, $household. --}}
<div class="list-row">
    <div><div class="list-main">{{ $alert->title }}</div><div class="list-sub">{{ $alert->body }}</div></div>
    <div style="text-align:right">
        <time class="event-time">{{ $alert->triggered_at->timezone($household->time_zone)->format('M j, H:i') }}</time><br>
        @if($alert->type !== 'daily_summary')<span class="badge {{ $alert->resolved_at ? 'neutral' : 'warn' }}">{{ $alert->resolved_at ? 'Resolved' : 'Open' }}</span>@endif
    </div>
</div>
