{{-- Lane chart: $lanes (name, sub, row, segments), $ticks, $chartLabel; optional $nowLeft, $mid (left,label), $startHour, $hours (for the hover time) --}}
<div class="ins-chart" data-ins-chart data-start="{{ $startHour ?? 0 }}" data-hours="{{ $hours ?? 24 }}">
    <div class="ins-labels" aria-hidden="true">
        @foreach($lanes as $lane)
            <div><span>{{ $lane['name'] }}</span>@if(!empty($lane['sub']))<small>{{ $lane['sub'] }}</small>@endif</div>
        @endforeach
        <div class="axis-gap"></div>
    </div>
    <div class="ins-scroll">
        <div class="ins-inner" style="position:relative;padding-top:{{ isset($mid) ? 16 : 0 }}px">
            @foreach($lanes as $lane)
                <div class="ins-row {{ $lane['row'] ?? '' }}" role="img" aria-label="{{ $chartLabel }}: {{ $lane['name'] }}">
                    @foreach($lane['segments'] as $seg)
                        <span class="ins-seg {{ $seg['kind'] }}" style="left:{{ $seg['left'] }}%;width:{{ $seg['width'] }}%"
                              data-tip="{{ $seg['label'] }}" data-range="{{ $seg['range'] }} ({{ $seg['duration'] }})"
                              title="{{ $seg['label'] }} {{ $seg['range'] }} ({{ $seg['duration'] }})"></span>
                    @endforeach
                </div>
            @endforeach
            @if(isset($nowLeft) && $nowLeft !== null)<span class="ins-now" style="left:{{ $nowLeft }}%" title="Now"></span>@endif
            @if(isset($mid))<span class="ins-mid" style="left:{{ $mid['left'] }}%"><span>{{ $mid['label'] }}</span></span>@endif
            <div class="ins-axis">
                @foreach($ticks as $tick)<span style="left:{{ $tick['left'] }}%" @class(['end' => $tick['left'] >= 99])>{{ $tick['label'] }}</span>@endforeach
            </div>
        </div>
    </div>
</div>
