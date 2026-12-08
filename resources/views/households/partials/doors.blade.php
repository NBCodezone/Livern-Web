{{-- Doors and devices: current state of every sensor. Optional $limit: show at most this many of each (dashboard). --}}
@php
    $limit ??= null;
    $shownDoors = $limit ? array_slice($doorData['doors'], 0, $limit) : $doorData['doors'];
    $shownOthers = $limit ? array_slice($doorData['others'], 0, $limit) : $doorData['others'];
@endphp
<section class="card" style="margin-bottom:18px">
    <div class="section-head">
        <h2 style="margin:0">Doors &amp; devices
            @if($household->namiPlace?->last_sync_at)<span class="muted" style="font-size:13px;font-weight:500">· updated {{ $household->namiPlace->last_sync_at->timezone($household->time_zone)->format('H:i') }}</span>@endif
        </h2>
    </div>
    @if($doorData['doors'] === [] && $doorData['others'] === [])
        <div class="empty">No devices yet. Devices appear after the Nami Place is synced.</div>
    @else
        @if($doorData['doors'] !== [])
            <div class="zone-grid">
                @foreach($shownDoors as $door)
                    @php
                        $state = $door['open'] === true ? ['warn', '◧', 'Open'] : ($door['open'] === false ? ['good', '■', 'Closed'] : ['neutral', '?', 'Unknown']);
                    @endphp
                    <article class="zone-card">
                        <h3>{{ $door['name'] }}</h3>
                        <div class="badges">
                            <span class="badge {{ $state[0] }}">{{ $state[1] }} {{ $state[2] }}</span>
                            @if($door['online'] !== null)
                                <span class="badge {{ $door['online'] ? 'good' : 'bad' }}">{{ $door['online'] ? '● Online' : '○ Offline' }}</span>
                            @endif
                            @if($door['low_battery'] === true)<span class="badge bad">▼ Battery low</span>@endif
                        </div>
                        <div class="kv">
                            <span>Where</span><b>{{ $door['where'] ?? '–' }}</b>
                            <span>Battery</span><b>{{ $door['low_battery'] === true ? 'Low – replace soon' : ($door['low_battery'] === false ? 'OK' : '–') }}</b>
                            <span>Changed</span><b>{{ $door['changed_at'] ? \Carbon\Carbon::parse($door['changed_at'])->diffForHumans() : 'not seen yet' }}</b>
                            <span>Checked</span><b>{{ $door['checked_at'] ? \Carbon\Carbon::parse($door['checked_at'])->diffForHumans() : 'not yet' }}</b>
                            <span>Device ID</span><b>{{ $door['external_id'] }}</b>
                        </div>
                    </article>
                @endforeach
            </div>
        @else
            <p class="muted">No door sensors in this household yet.</p>
        @endif

        @if($doorData['others'] !== [])
            <div class="table-wrap" style="margin-top:18px">
                <table>
                    <thead><tr><th>Other devices</th><th>Type</th><th>Where</th><th>Online</th><th>State</th></tr></thead>
                    <tbody>
                    @foreach($shownOthers as $device)
                        <tr>
                            <td><strong>{{ $device['name'] }}</strong><br><small class="muted">{{ $device['external_id'] }}</small></td>
                            <td>{{ $device['type'] }}</td>
                            <td>{{ $device['where'] ?? '–' }}</td>
                            <td>@if($device['online'] === null)–@else<span class="badge {{ $device['online'] ? 'good' : 'bad' }}">{{ $device['online'] ? 'Online' : 'Offline' }}</span>@endif</td>
                            <td>
                                @php
                                    $parts = [];
                                    if (is_bool($device['state']['on'] ?? null)) { $parts[] = 'Relay '.($device['state']['on'] ? 'on' : 'off'); }
                                    if (isset($device['state']['position_status'])) { $parts[] = 'Position '.$device['state']['position_status']; }
                                    if (isset($device['state']['health'])) { $parts[] = ucfirst($device['state']['health']); }
                                    if (($device['state']['low_battery'] ?? null) === true) { $parts[] = 'Battery low'; } elseif (($device['state']['low_battery'] ?? null) === false) { $parts[] = 'Battery OK'; }
                                @endphp
                                {{ $parts ? implode(' · ', $parts) : '–' }}
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if($limit)
            @include('households.partials.show-more', [
                'href' => route('households.all.devices', $household),
                'total' => count($doorData['doors']) + count($doorData['others']),
                'shown' => count($shownDoors) + count($shownOthers),
            ])
        @endif
    @endif
</section>
