@extends('layouts.app')
@section('title', 'Home & sensors · '.$household->name)
@section('content')
@include('households.partials.page-head', ['title' => 'Home & sensors', 'subtitle' => 'Your Nami Place and the sensors paired with it.'])

@php($place = $household->namiPlace)
@php($pairing = session('pairing'))

@if($place)
    <section class="card" style="margin-bottom:18px">
        <div class="section-head"><h2 style="margin:0">Your place</h2><span class="badge">Connected</span></div>
        <div class="grid grid-3">
            <div><div class="metric-label">Name</div><div class="list-main">{{ $place->name ?: 'Nami Place' }}</div></div>
            <div><div class="metric-label">Place ID</div><div class="list-main">{{ $place->place_id }}</div></div>
            <div><div class="metric-label">Last sync</div><div class="list-main">{{ $place->last_sync_at?->timezone($household->time_zone)->format('M j, H:i') ?? 'Not synced yet' }}</div></div>
        </div>
        <p class="muted" style="font-size:13px;margin-bottom:0">Nami client credentials stay on the server. No service or Place token is sent to this browser.</p>
    </section>

    <section class="card" style="margin-bottom:18px">
        <div class="section-head"><h2 style="margin:0">Pair devices</h2><span class="badge neutral">{{ $devices->count() }} paired</span></div>
        @if($role === 'admin')
            <ol class="muted" style="margin:0 0 14px;padding-left:20px;line-height:1.7">
                <li>Create a pairing link below. It works for about 5 minutes.</li>
                <li>Open the link on the phone that has the <strong>nami Setup App</strong>, or enter the code in the app.</li>
                <li>Follow the app to add each sensor. New devices appear here after the next sync (within a minute).</li>
            </ol>
            @if($pairing)
                <div class="notice" id="pairing" data-expires="{{ $pairing['expires_at'] }}" style="display:grid;gap:10px">
                    @if($pairing['code'])<div>Pairing code<div style="font-size:28px;font-weight:800;letter-spacing:.12em;color:#163d2e">{{ $pairing['code'] }}</div></div>@endif
                    @if($pairing['url'])
                        <div style="word-break:break-all"><a href="{{ $pairing['url'] }}" target="_blank" rel="noopener">{{ $pairing['url'] }}</a></div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            <a class="button small" href="{{ $pairing['url'] }}" target="_blank" rel="noopener">Open setup link</a>
                            <button type="button" class="button small secondary" data-copy="{{ $pairing['url'] }}">Copy link</button>
                        </div>
                    @endif
                    <div class="muted" style="font-size:13px">Expires in <strong data-countdown>5:00</strong></div>
                </div>
            @endif
            <form method="post" action="{{ route('households.nami.pair', $household) }}">@csrf
                <button class="button" type="submit">{{ $pairing ? 'Create a new pairing link' : 'Create pairing link' }}</button>
            </form>
        @else
            <p class="muted" style="margin:0">A household administrator can pair new devices.</p>
        @endif
    </section>
@elseif($role === 'admin')
    <div class="grid grid-2" style="margin-bottom:18px;align-items:start">
        <section class="card">
            <h2>Create a new place</h2>
            <p class="muted" style="margin-top:0">Creates your home in Nami and connects it to LIVERN. The Place ID is saved for you. Time zone: {{ $household->time_zone }}.</p>
            <form method="post" action="{{ route('households.nami.create', $household) }}">@csrf
                <label for="place_name">Place name</label>
                <input id="place_name" name="place_name" required maxlength="80" value="{{ old('place_name', $household->name) }}">
                <div class="form-grid">
                    <div><label for="zone_name">First zone (floor)</label><input id="zone_name" name="zone_name" maxlength="60" value="{{ old('zone_name', 'Home') }}"></div>
                    <div><label for="room_name">First room</label><input id="room_name" name="room_name" maxlength="60" value="{{ old('room_name', 'Living room') }}"></div>
                </div>
                <div class="form-actions"><button class="button" type="submit">Create place</button></div>
            </form>
        </section>

        <section class="card">
            <h2>Or use an existing place</h2>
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
                <div class="notice">No Nami Place is registered for your account yet. Create one here, or ask LIVERN to register your home; it will then appear here to select.</div>
            @endif
            @if(auth()->user()->is_staff)
                <details style="margin-top:12px" @if($placeChoices->isEmpty()) open @endif>
                    <summary class="muted" style="cursor:pointer">Staff: link by Place ID</summary>
                    <form method="post" action="{{ route('households.nami.link', $household) }}" style="margin-top:8px">@csrf
                        <label for="place_id">Nami Place ID</label><input id="place_id" name="place_id" required maxlength="120" placeholder="Nami Place ID">
                        <div class="form-actions"><button class="button small secondary" type="submit">Link by ID</button></div>
                    </form>
                </details>
            @endif
        </section>
    </div>
@else
    <section class="card" style="margin-bottom:18px"><div class="empty">A household administrator has not connected a Nami Place yet.</div></section>
@endif

<section class="card">
    <div class="section-head"><h2 style="margin:0">Paired devices</h2><a href="{{ route('households.all.devices', $household) }}">Doors &amp; devices</a></div>
    @forelse($devices->take(5) as $device)
        <div class="list-row">
            <div><div class="list-main">{{ $device->name ?: $device->external_id }}</div>
                <div class="list-sub">{{ str_replace('surf.nami.device.types.', '', $device->type ?? 'Device') }} · {{ collect([$device->zone_name, $device->room_name])->filter()->join(' › ') ?: 'Location unavailable' }}</div></div>
            <span class="badge {{ $device->online === false ? 'warn' : ($device->online ? '' : 'neutral') }}">{{ $device->online === null ? 'Unknown' : ($device->online ? 'Online' : 'Offline') }}</span>
        </div>
    @empty
        <div class="empty">No devices yet. Pair your sensors and they appear here after the next sync.</div>
    @endforelse
    @include('households.partials.show-more', ['href' => route('households.all.devices', $household), 'total' => $devices->count()])
</section>

@if($pairing)
<script>
(function () {
    var box = document.getElementById('pairing'), out = box.querySelector('[data-countdown]');
    var ends = new Date(box.getAttribute('data-expires')).getTime();
    function tick() {
        var left = Math.max(0, Math.round((ends - Date.now()) / 1000));
        out.textContent = left ? Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0') : 'expired – create a new link';
        if (left) setTimeout(tick, 1000);
    }
    tick();
    var copy = box.querySelector('[data-copy]');
    if (copy) copy.addEventListener('click', function () {
        navigator.clipboard.writeText(copy.getAttribute('data-copy')).then(function () { copy.textContent = 'Copied'; });
    });
})();
</script>
@endif
@endsection
