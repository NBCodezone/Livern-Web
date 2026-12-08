@extends('layouts.app')
@section('title', 'Alert settings · '.$household->name)
@section('content')
@include('households.partials.page-head', ['title' => 'Alert settings', 'subtitle' => 'When LIVERN alerts the family, and how.'])

<section class="card">
    <div class="section-head"><h2 style="margin:0">Alert rules</h2>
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
@endsection
