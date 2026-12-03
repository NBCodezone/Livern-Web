{{-- Zones: live motion and health (from the latest Nami sync). --}}
@php
    $healthBadge = [
        'healthy' => ['good', '✓', 'Healthy'], 'degraded' => ['warn', '!', 'Degraded'],
        'unhealthy' => ['bad', '✕', 'Unhealthy'], 'unknown' => ['neutral', '?', 'Unknown'],
    ];
@endphp
<section class="card" style="margin-bottom:18px">
    <div class="section-head">
        <h2 style="margin:0">Zones: live motion and health
            @if($household->nami_zones_synced_at)<span class="muted" style="font-size:13px;font-weight:500">· updated {{ $household->nami_zones_synced_at->timezone($household->time_zone)->format('H:i') }}</span>@endif
        </h2>
    </div>
    @if($zones === [])
        <div class="empty">No zones yet. Zones appear after the Nami Place is linked and synced.</div>
    @else
        <div class="zone-grid">
            @foreach($zones as $zone)
                @php
                    $motion = ($zone['is_motion'] ?? null) === true ? ['good', '●', 'Motion now'] : (($zone['is_motion'] ?? null) === false ? ['neutral', '○', 'No motion'] : ['neutral', '–', 'No data']);
                    $health = $healthBadge[$zone['health'] ?? 'unknown'] ?? $healthBadge['unknown'];
                    $sens = $zone['sensitivity'] ?? null;
                @endphp
                <article class="zone-card">
                    <h3>{{ $zone['name'] ?? 'Zone' }}</h3>
                    <div class="badges">
                        <span class="badge {{ $motion[0] }}">{{ $motion[1] }} {{ $motion[2] }}</span>
                        <span class="badge {{ $health[0] }}">{{ $health[1] }} {{ $health[2] }}</span>
                    </div>
                    <div class="kv">
                        <span>Since</span><b>{{ !empty($zone['motion_since']) ? \Carbon\Carbon::parse($zone['motion_since'])->diffForHumans() : '–' }}</b>
                        <span>Alert mode</span><b>{{ ($zone['alert_mode'] ?? null) ?: '–' }}</b>
                        <span>Sensitivity</span>
                        <b>@if($sens !== null){{ $sens }} / 12
                            <span class="meter" role="img" aria-label="Sensitivity {{ $sens }} of 12">@for($i = 0; $i < 12; $i++)<i class="{{ $i < $sens ? 'on' : '' }}"></i>@endfor</span>
                        @else – @endif</b>
                    </div>
                    <div class="rooms">
                        @forelse($zone['rooms'] ?? [] as $room)
                            <span class="room">{{ $room['name'] }}@if($room['type'])<small>{{ $room['type'] }}</small>@endif</span>
                        @empty
                            <span class="room"><small style="margin:0">no rooms</small></span>
                        @endforelse
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>
