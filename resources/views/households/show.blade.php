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
    <a class="button secondary" href="{{ route('households.summary', $household) }}">Today’s summary</a>
</div>

<section class="grid grid-4" style="margin:20px 0" data-live="metrics">
    <article class="card"><div class="metric">{{ $devices->count() }}</div><div class="metric-label">Devices</div></article>
    <article class="card"><div class="metric">{{ $devices->where('online', true)->count() }}</div><div class="metric-label">Online now</div></article>
    <article class="card"><div class="metric">{{ $todayEventsCount }}</div><div class="metric-label">Events today</div></article>
    <article class="card"><div class="metric">{{ $members->count() }}</div><div class="metric-label">Family members</div></article>
</section>

@include('households.partials.insights-styles')
<div data-live="insights">@include('households.partials.insights')</div>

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

@include('households.partials.overview-styles')
<div data-live="zones">@include('households.partials.zones')</div>
<div data-live="timeline">@include('households.partials.timeline')</div>
<div data-live="doors">@include('households.partials.doors')</div>

<section class="card" style="margin-bottom:18px" data-live="alerts">
    <div class="section-head"><h2>Alerts</h2><span class="badge {{ $recentAlerts->whereNull('resolved_at')->where('type', '!=', 'daily_summary')->isNotEmpty() ? 'warn' : 'neutral' }}">{{ $recentAlerts->whereNull('resolved_at')->where('type', '!=', 'daily_summary')->count() }} open</span></div>
    @forelse($recentAlerts as $alert)
        <div class="list-row">
            <div><div class="list-main">{{ $alert->title }}</div><div class="list-sub">{{ $alert->body }}</div></div>
            <div style="text-align:right">
                <time class="event-time">{{ $alert->triggered_at->timezone($household->time_zone)->format('M j, H:i') }}</time><br>
                @if($alert->type !== 'daily_summary')<span class="badge {{ $alert->resolved_at ? 'neutral' : 'warn' }}">{{ $alert->resolved_at ? 'Resolved' : 'Open' }}</span>@endif
            </div>
        </div>
    @empty
        <div class="empty">No alerts yet. Alerts appear here once alert settings are saved.</div>
    @endforelse
</section>

<div class="grid grid-2">
    <section class="card" data-live="recent">
        <div class="section-head"><h2>Recent activity</h2><a href="{{ route('households.summary', $household) }}">Full day</a></div>
        @forelse($events as $event)
            <div class="list-row">
                <div><div class="list-main">{{ str_replace(['-', '_'], ' ', ucfirst($event->event_type)) }}@if($event->device) · {{ $event->device->name ?: $event->device->external_id }}@elseif(isset($event->payload['zone_id']) && ($zoneName = collect($zones)->firstWhere('id', $event->payload['zone_id'])['name'] ?? null)) · {{ $zoneName }}@endif</div>
                    <div class="list-sub">{{ $event->source }}@if(!empty($event->payload['zone_name'])) · {{ $event->payload['zone_name'] }}@endif</div></div>
                <time class="event-time">{{ $event->occurred_at->timezone($household->time_zone)->format('M j, H:i') }}</time>
            </div>
        @empty
            <div class="empty">No activity stored yet. Connect a Nami Place and run a sync, or wait for approved event delivery.</div>
        @endforelse
    </section>

    <section class="card" data-live="devices">
        <div class="section-head"><h2>Devices</h2><span class="badge neutral">{{ $devices->count() }} total</span></div>
        @forelse($devices as $device)
            <div class="list-row">
                <div><div class="list-main">{{ $device->name ?: $device->external_id }}</div>
                    <div class="list-sub">
                        {{ str_replace('surf.nami.device.types.', '', $device->type ?? 'Device') }} ·
                        {{ collect([$device->zone_name, $device->room_name])->filter()->join(' › ') ?: 'Location unavailable' }}
                        @if(is_array($device->state) && array_key_exists('open', $device->state))
                            · Door {{ $device->state['open'] ? 'open' : 'closed' }}
                        @elseif(is_array($device->state) && isset($device->state['health']))
                            · {{ ucfirst($device->state['health']) }}
                        @endif
                        @if(($device->state['low_battery'] ?? false) === true) · Low battery @endif
                    </div></div>
                <span class="badge {{ $device->online === false ? 'warn' : ($device->online ? '' : 'neutral') }}">
                    {{ $device->online === null ? 'Unknown' : ($device->online ? 'Online' : 'Offline') }}
                </span>
            </div>
        @empty
            <div class="empty">Devices will appear here after the Nami Place is synced.</div>
        @endforelse
    </section>

    <section class="card">
        <div class="section-head"><h2>Family access</h2><span class="badge">{{ $members->count() }} member(s)</span></div>
        @foreach($members as $member)
            <div class="list-row"><div><div class="list-main">{{ $member->name }}</div><div class="list-sub">{{ $member->email }}</div></div><span class="badge neutral">{{ ucfirst($member->pivot->role) }}</span></div>
        @endforeach
        @if($role === 'admin')
            <form method="post" action="{{ route('households.invite', $household) }}" style="margin-top:18px">@csrf
                <h3>Invite family</h3>
                <div class="form-grid">
                    <div><label for="invite_email">Email address</label><input id="invite_email" name="email" type="email" required></div>
                    <div><label for="invite_role">Access</label><select id="invite_role" name="role"><option value="viewer">Viewer</option><option value="admin">Administrator</option></select></div>
                </div>
                <div class="form-actions"><button class="button small" type="submit">Send invitation</button></div>
            </form>
            @php($pendingInvites = $household->invitations()->whereNull('accepted_at')->where('expires_at', '>', now())->latest()->get())
            @if($pendingInvites->isNotEmpty())
                <h3 style="margin-top:20px">Pending invitations</h3>
                @foreach($pendingInvites as $invite)<div class="list-row"><div>{{ $invite->email }}</div><span class="badge neutral">{{ ucfirst($invite->role) }}</span></div>@endforeach
            @endif
        @endif
    </section>

    <section class="card">
        <div class="section-head"><h2>Integration</h2><span class="badge {{ $household->namiPlace ? '' : 'neutral' }}">{{ $household->namiPlace ? 'Connected' : 'Setup needed' }}</span></div>
        <p class="muted">Nami client credentials stay on the server. No service or Place token is sent to this browser.</p>
        @if($role === 'admin')
            @if($household->namiPlace)
                <p><strong>{{ $household->namiPlace->name ?: 'Nami Place' }}</strong><br><span class="muted">Place ID {{ $household->namiPlace->place_id }} · Last sync {{ $household->namiPlace->last_sync_at?->diffForHumans() ?? 'not synced' }}</span></p>
                <p class="muted" style="font-size:13px;margin:0">Devices and activity sync automatically: when someone signs in or opens this page, and every few minutes in the background.</p>
            @else
                @if($placeChoices->isNotEmpty())
                    <form method="post" action="{{ route('households.nami.link', $household) }}">@csrf
                        <label for="place_select">Choose your Nami Place</label>
                        <select id="place_select" name="place_id" required>
                            @if($placeChoices->count() > 1)<option value="" disabled @selected(! old('place_id'))>Select a place…</option>@endif
                            @foreach($placeChoices as $choice)
                                <option value="{{ $choice->place_id }}" @selected(old('place_id') === $choice->place_id)>{{ $choice->label }} (ID {{ $choice->place_id }})</option>
                            @endforeach
                        </select>
                        <p class="muted" style="font-size:12px;margin:6px 0 0">Zones, rooms and devices are loaded automatically from the place after linking.</p>
                        <div class="form-actions"><button class="button small" type="submit">Link this place</button></div>
                    </form>
                @elseif(! auth()->user()->is_staff)
                    <div class="notice">No Nami Place is registered for your account yet. Ask LIVERN to register your home; it will then appear here to select.</div>
                @endif
                @if(auth()->user()->is_staff)
                    <details style="margin-top:12px" @if($placeChoices->isEmpty()) open @endif>
                        <summary class="muted" style="cursor:pointer">Staff: link by Place ID</summary>
                        <form method="post" action="{{ route('households.nami.link', $household) }}" style="margin-top:8px">@csrf
                            <label for="place_id">Nami Place ID</label><input id="place_id" name="place_id" required maxlength="120" placeholder="Nami Place ID">
                            <div class="form-actions"><button class="button small secondary" type="submit">Link by ID</button></div>
                        </form>
                    </details>
                @endif            @endif
        @endif
    </section>
</div>

<section class="card" style="margin-top:18px">
    <div class="section-head"><div><div class="eyebrow">Alert settings</div><h2 style="margin:4px 0 0">Alert rules</h2></div>
        <span class="badge {{ $alerts ? '' : 'neutral' }}">{{ $alerts ? 'Active' : 'Not set up' }}</span></div>
    <div class="notice warning">Alerts are checked every minute and go to every household member. Confirm the final thresholds with LIVERN. LIVERN is not an emergency response service.</div>
    @php($rules = $alerts?->settings() ?? \App\Models\AlertRule::DEFAULTS)
    @php($on = fn ($key) => (bool) old($key, $alerts ? $rules[$key] : true))
    @if($role === 'admin')
        <form method="post" action="{{ route('households.alerts', $household) }}">@csrf
            <div class="form-grid">
                <div><label class="check"><input type="checkbox" name="morning_inactivity_enabled" value="1" @checked($on('morning_inactivity_enabled'))> Morning inactivity check at</label><input id="morning_inactivity_time" name="morning_inactivity_time" type="time" value="{{ old('morning_inactivity_time', $rules['morning_inactivity_time']) }}" required></div>
                <div><label class="check"><input type="checkbox" name="prolonged_inactivity_enabled" value="1" @checked($on('prolonged_inactivity_enabled'))> Prolonged inactivity after (minutes)</label><input id="prolonged_inactivity_minutes" name="prolonged_inactivity_minutes" type="number" min="15" max="1440" value="{{ old('prolonged_inactivity_minutes', $rules['prolonged_inactivity_minutes']) }}" required></div>
                <div><label for="night_start">Night-time starts</label><input id="night_start" name="night_start" type="time" value="{{ old('night_start', $rules['night_start']) }}" required></div>
                <div><label for="night_end">Night-time ends</label><input id="night_end" name="night_end" type="time" value="{{ old('night_end', $rules['night_end']) }}" required></div>
                <div><label class="check"><input type="checkbox" name="daily_summary_enabled" value="1" @checked($on('daily_summary_enabled'))> Daily summary at</label><input id="daily_summary_time" name="daily_summary_time" type="time" value="{{ old('daily_summary_time', $rules['daily_summary_time']) }}" required></div>
            </div>
            <label class="check"><input type="checkbox" name="night_door_enabled" value="1" @checked($on('night_door_enabled'))> Door opened during night-time</label>
            <label class="check"><input type="checkbox" name="offline_alerts" value="1" @checked($on('offline_alerts'))> Device offline and reconnected</label>
            <label class="check"><input type="checkbox" name="low_battery_alerts" value="1" @checked($on('low_battery_alerts'))> Low battery</label>
            <h3 style="margin-top:18px">Delivery</h3>
            <label class="check"><input type="checkbox" name="email_enabled" value="1" @checked(old('email_enabled', $alerts?->email_enabled ?? false))> Send alerts by email</label>
            <label class="check"><input type="checkbox" name="push_enabled" value="1" @checked(old('push_enabled', $alerts?->web_push_enabled ?? false))> Send push notifications to the LIVERN mobile app</label>
            <div class="form-actions"><button class="button small" type="submit">Save alert settings</button></div>
        </form>
    @else
        <p class="muted">Alert settings are managed by a household administrator.</p>
    @endif
</section>
@include('households.partials.auto-sync', [
    'syncUrls' => $household->namiPlace ? [route('households.nami.live', $household)] : [],
    'versions' => [$household->liveVersion()],
    'syncStale' => ! $needsLoading && $household->namiPlace && (! $household->namiPlace->last_sync_at || $household->namiPlace->last_sync_at->lt(now()->subSeconds(\App\Services\NamiIntegrationService::AUTO_SYNC_AFTER_SECONDS))),
])
@if($needsLoading)
    @include('households.partials.loading', ['progress' => $progress, 'liveUrl' => route('households.nami.live', $household)])
@endif
@endsection
