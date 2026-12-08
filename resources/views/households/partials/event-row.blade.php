{{-- One activity row. Needs $event, $household, $zoneNames (zone id => name). --}}
<div class="list-row">
    <div><div class="list-main">{{ str_replace(['-', '_'], ' ', ucfirst($event->event_type)) }}@if($event->device) · {{ $event->device->name ?: $event->device->external_id }}@elseif(isset($event->payload['zone_id']) && ($zoneName = $zoneNames[$event->payload['zone_id']] ?? null)) · {{ $zoneName }}@endif</div>
        <div class="list-sub">{{ $event->source }}@if(!empty($event->payload['zone_name'])) · {{ $event->payload['zone_name'] }}@endif</div></div>
    <time class="event-time">{{ $event->occurred_at->timezone($household->time_zone)->format('M j, H:i') }}</time>
</div>
