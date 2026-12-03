@props(['points', 'label', 'unit' => 'motion events', 'labelEvery' => 1])
{{-- Single-series bar chart as inline SVG: one hue, thin rounded bars, recessive grid, native hover tooltips, data table fallback. --}}
@php
    $w = 640; $h = 180; $left = 30; $right = 8; $top = 10; $bottom = 24;
    $plotW = $w - $left - $right; $plotH = $h - $top - $bottom;
    $n = max(1, count($points));
    $rawMax = max(1, ...array_column($points, 'value'));
    $step = max(1, (int) ceil($rawMax / 4));
    $max = $step * 4;
    $slot = $plotW / $n;
    $barW = max(3, min(28, $slot * 0.62));
    $y = fn ($v) => $top + $plotH - ($v / $max) * $plotH;
@endphp
<figure class="chart" style="margin:0">
    <svg viewBox="0 0 {{ $w }} {{ $h }}" role="img" aria-label="{{ $label }}" style="width:100%;height:auto;display:block;font-size:11px">
        @foreach([0, 1, 2, 3, 4] as $i)
            @php $gy = $y($i * $step); @endphp
            <line x1="{{ $left }}" x2="{{ $w - $right }}" y1="{{ $gy }}" y2="{{ $gy }}" stroke="{{ $i === 0 ? '#c9d4ce' : '#edf1ee' }}" stroke-width="1"/>
            <text x="{{ $left - 6 }}" y="{{ $gy + 4 }}" text-anchor="end" fill="#758078">{{ $i * $step }}</text>
        @endforeach
        @foreach($points as $index => $point)
            @php
                $cx = $left + $slot * ($index + 0.5);
                $bx = $cx - $barW / 2;
                $by = $y($point['value']);
                $bh = $top + $plotH - $by;
                $r = min(4, $barW / 2, $bh);
            @endphp
            <g class="bar">
                <title>{{ $point['tooltip'] ?? $point['label'] }}: {{ $point['value'] }} {{ $unit }}</title>
                <rect x="{{ $left + $slot * $index }}" y="{{ $top }}" width="{{ $slot }}" height="{{ $plotH }}" fill="transparent"/>
                @if($point['value'] > 0)
                    <path d="M{{ $bx }},{{ $by + $bh }} V{{ $by + $r }} Q{{ $bx }},{{ $by }} {{ $bx + $r }},{{ $by }} H{{ $bx + $barW - $r }} Q{{ $bx + $barW }},{{ $by }} {{ $bx + $barW }},{{ $by + $r }} V{{ $by + $bh }} Z" fill="#2f8f63"/>
                @endif
                @if($index % $labelEvery === 0)
                    <text x="{{ $cx }}" y="{{ $h - 6 }}" text-anchor="middle" fill="#758078">{{ $point['label'] }}</text>
                @endif
            </g>
        @endforeach
    </svg>
    <details style="margin-top:6px;font-size:12px"><summary class="muted" style="cursor:pointer">Show data</summary>
        <table><thead><tr><th>Period</th><th>{{ ucfirst($unit) }}</th></tr></thead><tbody>
            @foreach($points as $point)<tr><td>{{ $point['tooltip'] ?? $point['label'] }}</td><td>{{ $point['value'] }}</td></tr>@endforeach
        </tbody></table>
    </details>
</figure>
<style>.chart .bar:hover path{fill:#176b4a}</style>
