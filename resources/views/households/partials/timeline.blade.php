{{-- Activity timeline: motion, door-open and offline periods per zone and device. --}}
<section class="card" id="timeline" style="margin-bottom:18px">
    <div class="section-head">
        <h2 style="margin:0">Activity timeline</h2>
        <nav class="range-switch" aria-label="Timeline range">
            @foreach(['6h' => '6 h', '24h' => '24 h', '7d' => '7 days'] as $key => $text)
                <a href="{{ request()->fullUrlWithQuery(['range' => $key]) }}#timeline" class="{{ $timeline['range'] === $key ? 'active' : '' }}" @if($timeline['range'] === $key) aria-current="true" @endif>{{ $text }}</a>
            @endforeach
        </nav>
    </div>
    @if($timeline['groups'] === [])
        <div class="empty">No zones or devices yet. The timeline fills in after the Nami Place is synced.</div>
    @else
        <div class="tl">
            @foreach($timeline['groups'] as $group)
                <div class="tl-zone">{{ $group['name'] }}</div>
                @foreach($group['lanes'] as $lane)
                    <div class="tl-label">
                        <b>{{ $lane['name'] }}</b><small>{{ $lane['sub'] }}</small>
                        <span class="sum">{{ $lane['summary'] }}</span>
                        @if(!empty($lane['alert']))<br><span class="tl-flag {{ $lane['alert'] === 'OFFLINE' ? 'offline' : '' }}">{{ $lane['alert'] }}</span>@endif
                    </div>
                    <div class="tl-bar" role="img" aria-label="{{ $lane['name'] }}: {{ $lane['summary'] }}">
                        @foreach($lane['marks'] as $mark)
                            <span class="seg {{ $mark['kind'] }}" style="left:{{ $mark['left'] }}%;width:{{ $mark['width'] }}%" title="{{ $mark['title'] }}"></span>
                        @endforeach
                    </div>
                @endforeach
            @endforeach
            <div class="tl-axis-spacer"></div>
            <div class="tl-axis">
                @foreach($timeline['ticks'] as $tick)
                    <span class="{{ $tick['edge'] ?? 'tick' }}" style="left:{{ $tick['left'] }}%">{{ $tick['label'] }}</span>
                @endforeach
            </div>
        </div>
        <div class="legend">
            <span><i style="background:#2f8f63"></i>Motion</span>
            <span><i style="background:#c98a12"></i>Door open</span>
            <span><i style="background:#c0392b"></i>Offline (low strip)</span>
            <span><i style="background:#c98a12;height:4px"></i>Degraded sensing (thin strip)</span>
            <span><i style="background:repeating-linear-gradient(135deg,transparent 0 3px,#cfd9d3 3px 5px);border:1px solid #dbe3de"></i>Not recorded yet</span>
        </div>
        <p class="muted" style="font-size:12px;margin:10px 0 0">Times are in {{ $household->time_zone }}. Nami reports motion per zone for SensePlugs and per device for WiDAR and PIR sensors. Door and online history is recorded by LIVERN from Nami updates. Hover a bar for exact times.</p>
    @endif
</section>
