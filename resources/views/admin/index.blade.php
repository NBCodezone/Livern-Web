@extends('layouts.app')
@section('title', 'Operations')
@section('content')
<div class="section-head"><div><div class="eyebrow">Restricted access</div><h1>Operations overview</h1><p class="muted">Aggregate service status only; household event payloads are not shown here.</p></div>
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        @if(auth()->user()->is_super_admin && config('nami.console.enabled'))
            <a class="button small" href="{{ route('super-admin.nami') }}">Open Nami console</a>
        @endif
        @if(config('nami.test_dashboard_url'))
            <a class="button secondary small" href="{{ config('nami.test_dashboard_url') }}" target="_blank" rel="noopener" title="Local tool for setup links and raw Nami API checks">Open Nami test dashboard ↗</a>
        @endif
        <span class="badge">Staff</span>
    </div></div>
<section class="grid grid-4" style="margin-bottom:18px">
    <article class="card"><div class="metric">{{ $householdCount }}</div><div class="metric-label">Households</div></article>
    <article class="card"><div class="metric">{{ $userCount }}</div><div class="metric-label">Accounts</div></article>
    <article class="card"><div class="metric">{{ $eventCount }}</div><div class="metric-label">Stored events</div></article>
    <article class="card"><div class="metric">{{ $offlineDeviceCount }}</div><div class="metric-label">Devices currently offline</div></article>
</section>
<section class="card" id="webhook" style="margin-bottom:18px">
    <div class="section-head"><div><h2 style="margin:0">Nami Push API (webhook)</h2><p class="muted" style="margin:4px 0 0">Events Nami pushes to <code>{{ $webhook['webhook_url'] }}</code>. Open or close a door sensor on a linked Place: a <strong>device_state</strong> delivery should appear below within seconds.</p></div>
        @if($webhook['status'] === 'working')
            <span class="badge">Working: delivery in the last 24 h</span>
        @elseif($webhook['status'] === 'quiet')
            <span class="badge warn">No delivery in the last 24 h</span>
        @else
            <span class="badge neutral">No verified deliveries yet</span>
        @endif
    </div>
    <div class="grid grid-4" style="margin-bottom:16px">
        <article class="card"><div class="metric">{{ $webhook['last_delivery']?->created_at->diffForHumans() ?? 'Never' }}</div><div class="metric-label">Last verified delivery</div></article>
        <article class="card"><div class="metric">{{ $webhook['recent_count'] }}</div><div class="metric-label">Deliveries in the last 24 h</div></article>
        <article class="card"><div class="metric">{{ count($webhook['rejections']) }}</div><div class="metric-label">Recent rejected requests</div></article>
        <article class="card"><div class="metric">{{ $webhook['client_id_set'] ? 'Yes' : 'No' }} / {{ $webhook['linked_places'] }}</div><div class="metric-label">Client ID set / linked Places</div></article>
    </div>
    @if($webhook['recent_outcomes']->isNotEmpty())
        <p class="muted" style="margin:0 0 12px">Last 24 h by outcome:
            @foreach($webhook['recent_outcomes'] as $outcome => $total)<span class="badge neutral" style="margin-left:6px">{{ $outcome }}: {{ $total }}</span>@endforeach
        </p>
    @endif
    <h3 style="margin:0 0 8px">Latest verified deliveries</h3>
    @if($webhook['receipts']->isEmpty())
        <p class="muted">None yet. Ask Nami support to register the URL above for this client and send a test event.</p>
    @else
        <div class="table-wrap"><table><thead><tr><th>Received</th><th>Event type</th><th>Place</th><th>Household</th><th>Outcome</th><th>Delay</th></tr></thead><tbody>
        @foreach($webhook['receipts'] as $receipt)
            <tr>
                <td>{{ $receipt->created_at->format('Y-m-d H:i:s') }}</td>
                <td>{{ $receipt->event_type }}</td>
                <td>{{ $receipt->place_id ?? '—' }}</td>
                <td>{{ $receipt->household?->name ?? 'Not linked' }}</td>
                <td><span class="badge {{ in_array($receipt->outcome, ['unknown_place', 'unknown_device', 'ignored_type', 'rest_insight_invalid'], true) ? 'warn' : '' }}">{{ $receipt->outcome }}</span></td>
                <td>{{ $receipt->event_time ? max(0, (int) $receipt->event_time->diffInSeconds($receipt->created_at)).' s' : '—' }}</td>
            </tr>
        @endforeach
        </tbody></table></div>
    @endif
    <h3 style="margin:16px 0 8px">Recent rejected requests</h3>
    @if($webhook['rejections'] === [])
        <p class="muted">None.</p>
    @else
        <p class="muted" style="margin:0 0 8px">Requests that were not a valid Nami event. Random bots and manual tests land here too; check the sender before acting on one.</p>
        <div class="table-wrap"><table><thead><tr><th>Time</th><th>Reply</th><th>Reason</th><th>Sender</th><th>Body</th></tr></thead><tbody>
        @foreach($webhook['rejections'] as $rejection)
            <tr>
                <td>{{ \Illuminate\Support\Carbon::parse($rejection['at'])->format('Y-m-d H:i:s') }}</td>
                <td>{{ $rejection['status'] }}</td>
                <td>{{ $rejection['reason'] }}</td>
                <td>{{ $rejection['user_agent'] ?: '—' }}</td>
                <td>{{ $rejection['content_type'] ?: '—' }}, {{ $rejection['bytes'] }} bytes</td>
            </tr>
        @endforeach
        </tbody></table></div>
    @endif
</section>
<section class="card" id="places" style="margin-bottom:18px">
    <div class="section-head"><div><h2 style="margin:0">Nami Places</h2><p class="muted" style="margin:4px 0 0">Register each customer's Nami Place ID and assign it to their LIVERN account. The user then selects it from a list on their household page, so they never type an ID.</p></div><span class="badge neutral">{{ $registrations->count() }} registered</span></div>
    <form method="post" action="{{ route('admin.places.store') }}">@csrf
        <div class="form-grid">
            <div><label for="reg_place_id">Nami Place ID</label><input id="reg_place_id" name="place_id" required maxlength="120" value="{{ old('place_id') }}" placeholder="e.g. 142"></div>
            <div><label for="reg_label">Name shown to the user</label><input id="reg_label" name="label" required maxlength="120" value="{{ old('label') }}" placeholder="e.g. Hansen family, Oslo"></div>
            <div><label for="reg_email">Assign to account (email)</label><input id="reg_email" name="email" type="email" list="account-emails" value="{{ old('email') }}" placeholder="Optional; can be set later"></div>
        </div>
        <div class="form-actions"><button class="button small" type="submit">Register place</button></div>
    </form>
    <datalist id="account-emails">@foreach($accountEmails as $email)<option value="{{ $email }}">@endforeach</datalist>
    @if($registrations->isNotEmpty())
        <div class="table-wrap" style="margin-top:16px"><table><thead><tr><th>Name</th><th>Place ID</th><th>Assigned to</th><th>Linked household</th><th></th></tr></thead><tbody>
        @foreach($registrations as $registration)
            <tr>
                <td>{{ $registration->label }}</td>
                <td>{{ $registration->place_id }}</td>
                <td>
                    <form method="post" action="{{ route('admin.places.assign', $registration) }}" style="display:flex;gap:6px;align-items:center;min-width:260px">@csrf @method('PATCH')
                        <input name="email" type="email" list="account-emails" value="{{ $registration->user?->email }}" placeholder="Not assigned" aria-label="Assigned account for {{ $registration->label }}" style="padding:7px 9px">
                        <button class="button small secondary" type="submit">Save</button>
                    </form>
                </td>
                <td>{{ $registration->linkedPlace?->household?->name ?? 'Not linked yet' }}</td>
                <td>
                    @unless($registration->linkedPlace)
                        <form method="post" action="{{ route('admin.places.destroy', $registration) }}" onsubmit="return confirm('Remove this place from the list?')">@csrf @method('DELETE')
                            <button class="button small secondary" type="submit">Remove</button>
                        </form>
                    @endunless
                </td>
            </tr>
        @endforeach
        </tbody></table></div>
    @endif
</section>
<section class="card">
    <h2>Household, device and integration status</h2><div class="table-wrap"><table><thead><tr><th>Name</th><th>Nami Place</th><th>Sync</th><th>Members</th><th>Devices</th><th>Offline</th><th>Events</th></tr></thead><tbody>
    @foreach($households as $household)
        <tr>
            <td>{{ $household->name }}</td>
            <td>{{ $household->namiPlace ? $household->namiPlace->place_id : 'Not linked' }}</td>
            <td>{{ $household->namiPlace?->last_sync_at?->diffForHumans() ?? '—' }}</td>
            <td>{{ $household->users_count }}</td><td>{{ $household->devices_count }}</td>
            <td>{{ $household->offline_devices_count }}</td><td>{{ $household->events_count }}</td>
        </tr>
    @endforeach
    </tbody></table></div>
</section>
<section class="card" style="margin-top:18px">
    <h2>Recent integration events</h2><div class="table-wrap"><table><thead><tr><th>Time</th><th>Household</th><th>Source</th><th>Event type</th></tr></thead><tbody>
    @foreach($recentEvents as $event)
        <tr><td>{{ $event->occurred_at->format('Y-m-d H:i') }}</td><td>{{ $event->household->name }}</td><td>{{ $event->source }}</td><td>{{ $event->event_type }}</td></tr>
    @endforeach
    </tbody></table></div>
</section>
@endsection
