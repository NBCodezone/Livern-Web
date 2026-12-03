<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Household;
use App\Models\HouseholdEvent;
use App\Models\NamiPlace;
use App\Models\NamiPushReceipt;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Handles verified Nami Push API v1 events (docs/nami/push-api-v1.md). The work here is
 * small database writes so Nami gets its 2xx well within 5 seconds; anything that needs
 * Nami's API (motion history, new topology) runs as a sync after the response.
 *
 * - device_state: door open/close and online/offline history (Nami has no history API for
 *   these), plus the device's current state.
 * - motion_state / device_motion_state: zone status is updated at once; the motion interval
 *   itself comes from the motion history API in the follow-up sync (no duplicates).
 * - place_topology: devices were added or removed: topology is reloaded.
 * - rest_insight / rest_insight_alg_v2: Nami's rest result for a night.
 */
class NamiPushService
{
    public function __construct(private readonly NamiIntegrationService $integration) {}

    /** @return array{outcome: string, household_id: ?int} */
    public function handle(array $claims): array
    {
        $type = (string) ($claims['event_type'] ?? 'unknown');
        $event = is_array($claims['event'] ?? null) ? $claims['event'] : [];
        $placeId = (string) ($claims['place_id'] ?? $claims['sub'] ?? '');
        $jti = (string) ($claims['jti'] ?? hash('sha256', json_encode($claims)));
        $place = $placeId !== '' ? NamiPlace::where('place_id', $placeId)->first() : null;
        $time = $this->eventTime($event);

        try {
            $receipt = NamiPushReceipt::create([
                'jti' => $jti, 'event_type' => $type, 'place_id' => $placeId ?: null, 'household_id' => $place?->household_id,
                'event_time' => $time, 'payload' => $claims, 'outcome' => 'received',
            ]);
        } catch (UniqueConstraintViolationException) {
            return ['outcome' => 'duplicate', 'household_id' => $place?->household_id]; // a retry of a delivered event
        }

        if (! $place) {
            $receipt->update(['outcome' => 'unknown_place']);

            return ['outcome' => 'unknown_place', 'household_id' => null];
        }
        $household = $place->household;

        $outcome = DB::transaction(fn () => match ($type) {
            'device_state' => $this->deviceState($household, $place, $event, $time ?? now(), $jti),
            'motion_state' => $this->zoneMotion($household, $event, $time ?? now()),
            'device_motion_state' => 'sync_requested',
            'place_topology' => $this->topologyChanged($place),
            'rest_insight', 'rest_insight_alg_v2' => $this->restInsight($household, $place, $type, $event),
            default => 'ignored_type',
        });
        $receipt->update(['outcome' => $outcome]);

        if (in_array($outcome, ['sync_requested', 'zone_updated', 'topology_changed', 'unknown_device'], true)) {
            // Fetch the motion interval / new devices from Nami once the reply has gone out.
            dispatch(fn () => app(NamiIntegrationService::class)->syncIfStale($household->fresh(), 15))->afterResponse();
        }

        return ['outcome' => $outcome, 'household_id' => $household->id];
    }

    private function deviceState(Household $household, NamiPlace $place, array $event, Carbon $time, string $jti): string
    {
        $device = Device::where('household_id', $household->id)->where('external_id', (string) ($event['device_id'] ?? ''))->first();
        if (! $device) {
            Cache::forget('nami-topology:'.$place->id); // a device LIVERN has not seen yet

            return 'unknown_device';
        }

        $state = is_array($event['state'] ?? null) ? $event['state'] : null;
        $previous = is_array($event['previous_data'] ?? null) ? $event['previous_data'] : null;
        $base = ['household_id' => $household->id, 'device_id' => $device->id, 'source' => 'nami-push', 'occurred_at' => $time];
        $recorded = [];

        // Door sensor: only a real change of `open` is an opening or a closing (battery reports are not).
        if ($state !== null && array_key_exists('open', $state)) {
            $before = $previous['state']['open'] ?? $device->state['open'] ?? null;
            if ($before === null || (bool) $before !== (bool) $state['open']) {
                HouseholdEvent::firstOrCreate(['household_id' => $household->id, 'source' => 'nami-push', 'external_id' => 'door:'.$jti], $base + [
                    'event_type' => $state['open'] ? HouseholdEvent::DOOR_OPEN : HouseholdEvent::DOOR_CLOSED,
                    'payload' => ['open' => (bool) $state['open'], 'low_battery' => $state['low_battery'] ?? null, 'detected_by' => 'push'],
                ]);
                $recorded[] = 'door';
            }
        }
        if (array_key_exists('online', $event)) {
            $before = $previous['online'] ?? $device->online;
            if ($before !== null && (bool) $before !== (bool) $event['online']) {
                HouseholdEvent::firstOrCreate(['household_id' => $household->id, 'source' => 'nami-push', 'external_id' => 'online:'.$jti], $base + [
                    'event_type' => $event['online'] ? 'device_online' : 'device_offline',
                    'payload' => ['online' => (bool) $event['online'], 'detected_by' => 'push'],
                ]);
                $recorded[] = 'online';
            }
        }

        // Keep the newest known state: a late retry must not overwrite a newer sync result.
        if (! $device->state_checked_at || $time->gte($device->state_checked_at)) {
            $device->update([
                'state' => $state ?? $device->state,
                'online' => array_key_exists('online', $event) ? (bool) $event['online'] : $device->online,
                'state_checked_at' => $time,
            ]);
        }

        return $recorded ? 'recorded_'.implode('_', $recorded) : 'state_updated';
    }

    private function zoneMotion(Household $household, array $event, Carbon $time): string
    {
        $zones = $household->nami_zones ?? [];
        foreach ($zones as $i => $zone) {
            if (($zone['id'] ?? null) === ($event['zone_id'] ?? null)) {
                $isMotion = (bool) ($event['is_motion'] ?? false);
                $zones[$i]['motion_since'] = ($zone['is_motion'] ?? null) === $isMotion ? ($zone['motion_since'] ?? $time->toIso8601String()) : $time->toIso8601String();
                $zones[$i]['is_motion'] = $isMotion;
                $zones[$i]['health'] = $event['health'] ?? ($zone['health'] ?? null);
                $household->update(['nami_zones' => $zones]);

                return 'zone_updated';
            }
        }

        return 'sync_requested';
    }

    private function topologyChanged(NamiPlace $place): string
    {
        Cache::forget('nami-topology:'.$place->id);

        return 'topology_changed';
    }

    private function restInsight(Household $household, NamiPlace $place, string $type, array $event): string
    {
        $insight = $this->integration->storeRestInsight($household, $event + ['algorithm' => $type === 'rest_insight' ? 'v1' : 'v2'], 'push');
        Cache::forget('nami-rest:'.$place->id); // the next sync loads the matching rest intervals

        return $insight ? 'rest_insight_stored' : 'rest_insight_invalid';
    }

    /** event_time_ms (device and zone events) or timestamp_ms (device motion), in milliseconds. */
    private function eventTime(array $event): ?Carbon
    {
        $ms = $event['event_time_ms'] ?? $event['timestamp_ms'] ?? null;

        return is_numeric($ms) ? Carbon::createFromTimestampMsUTC((int) $ms) : null;
    }
}
