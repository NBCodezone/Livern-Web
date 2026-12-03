<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Household;
use App\Models\HouseholdEvent;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Zone status, activity timeline lanes and door cards for one household.
 * Shared by the web dashboard and the mobile API. Built only from stored data
 * (Nami sync, webhook and recorded state changes), so it works for every member.
 */
class DeviceOverviewService
{
    public const RANGES = ['6h' => 6 * 3600, '24h' => 24 * 3600, '7d' => 7 * 86400];

    private const EVENT_TYPES = [
        HouseholdEvent::MOTION, 'motion_end', 'sensing_state',
        HouseholdEvent::DOOR_OPEN, HouseholdEvent::DOOR_CLOSED, 'device_online', 'device_offline',
    ];

    /** An open-ended motion older than this is shown as a short blip, not as "still moving". */
    private const ONGOING_LIMIT = 1800;

    public static function deviceKind(?string $type): string
    {
        $short = self::shortType($type);

        return match (true) {
            $short === 'ContactSwitch' => 'door',
            in_array($short, ['WiDAR', 'PassiveInfraRedSensor'], true) => 'motion',
            default => 'other',
        };
    }

    public static function shortType(?string $type): string
    {
        return str_replace('surf.nami.device.types.', '', $type ?: 'Device');
    }

    /** Zone cards: from the last Nami sync, or grouped from device locations when no snapshot exists. */
    public function zones(Household $household): array
    {
        $zones = $household->nami_zones;
        if (is_array($zones) && $zones !== []) {
            return $zones;
        }

        return $household->devices()->whereNotNull('zone_name')->pluck('zone_name')->unique()->values()
            ->map(fn (string $name) => [
                'id' => null, 'name' => $name, 'alert_mode' => null, 'is_motion' => null,
                'motion_since' => null, 'health' => 'unknown', 'sensitivity' => null, 'rooms' => [],
            ])->all();
    }

    /** Door cards (ContactSwitch) and the remaining devices. */
    public function doors(Household $household): array
    {
        $devices = $household->devices()->orderBy('zone_name')->orderBy('name')->get();
        $lastChange = HouseholdEvent::query()
            ->where('household_id', $household->id)
            ->whereIn('event_type', [HouseholdEvent::DOOR_OPEN, HouseholdEvent::DOOR_CLOSED])
            ->selectRaw('device_id, max(occurred_at) as changed_at')
            ->groupBy('device_id')
            ->pluck('changed_at', 'device_id');

        $card = fn (Device $d) => [
            'id' => $d->id,
            'external_id' => $d->external_id,
            'name' => $d->name ?: $d->external_id,
            'type' => self::shortType($d->type),
            'where' => collect([$d->zone_name, $d->room_name])->filter()->join(' › ') ?: null,
            'online' => $d->online,
            'open' => $d->state['open'] ?? null,
            'low_battery' => $d->state['low_battery'] ?? null,
            'state' => $d->state ?? [],
            'changed_at' => isset($lastChange[$d->id]) ? Carbon::parse($lastChange[$d->id], 'UTC')->toIso8601String() : null,
            'checked_at' => $d->state_checked_at?->toIso8601String(),
        ];

        return [
            'doors' => $devices->filter(fn ($d) => self::deviceKind($d->type) === 'door')->map($card)->values()->all(),
            'others' => $devices->reject(fn ($d) => self::deviceKind($d->type) === 'door')->map($card)->values()->all(),
        ];
    }

    /** Timeline lanes per zone for the chosen range ("6h", "24h" or "7d"), ending now. */
    public function timeline(Household $household, string $range = '24h', ?CarbonInterface $now = null): array
    {
        $span = self::RANGES[$range] ?? self::RANGES['24h'];
        $to = ($now ?? now())->getTimestamp();
        $from = $to - $span;
        $tz = $household->time_zone;

        $events = $household->events()
            ->whereIn('event_type', self::EVENT_TYPES)
            ->where('occurred_at', '>=', Carbon::createFromTimestampUTC($from - 86400)) // catch intervals that began earlier
            ->where('occurred_at', '<=', Carbon::createFromTimestampUTC($to))
            ->orderBy('occurred_at')
            ->get();
        $byKey = $events->groupBy(fn (HouseholdEvent $e) => $e->device_id
            ? 'd:'.$e->device_id
            : (isset($e->payload['zone_id']) ? 'z:'.$e->payload['zone_id'] : 'none'));

        // Within a zone: motion sensors first, then doors, then other devices (plugs etc.).
        $order = ['motion' => 0, 'door' => 1, 'other' => 2];
        $devices = $household->devices()->get()
            ->sortBy(fn (Device $d) => [$order[self::deviceKind($d->type)], mb_strtolower($d->name ?: $d->external_id)])
            ->values();
        $zones = $this->zones($household);
        $usedDevices = [];
        $groups = [];

        foreach ($zones as $zone) {
            $lanes = [];
            if ($zone['id'] !== null) {
                $zoneEvents = $byKey->get('z:'.$zone['id'], collect());
                [$motion, $health] = $this->motionIntervals($zoneEvents, $from, $to);
                $plugs = $devices->filter(fn ($d) => $this->inZone($d, $zone) && self::shortType($d->type) === 'Outlet')->count();
                $lanes[] = $this->lane('zone', 'Zone motion', 'Wi-Fi sensing mesh'.($plugs ? " of {$plugs} plug(s)" : ''),
                    $this->motionSummary($motion, $health), [...$this->mark($motion, 'motion', $from, $to, $tz), ...$this->mark($health, 'health', $from, $to, $tz)]);
            }
            foreach ($devices->filter(fn ($d) => $this->inZone($d, $zone)) as $device) {
                $usedDevices[] = $device->id;
                $lanes[] = $this->deviceLane($device, $byKey->get('d:'.$device->id, collect()), $from, $to, $tz);
            }
            $groups[] = ['name' => $zone['name'], 'lanes' => $lanes];
        }

        $rest = $devices->reject(fn ($d) => in_array($d->id, $usedDevices, true));
        if ($rest->isNotEmpty()) {
            $groups[] = ['name' => 'Other devices', 'lanes' => $rest->map(fn ($d) => $this->deviceLane($d, $byKey->get('d:'.$d->id, collect()), $from, $to, $tz))->values()->all()];
        }

        return [
            'range' => array_search($span, self::RANGES, true),
            'from' => Carbon::createFromTimestampUTC($from)->toIso8601String(),
            'to' => Carbon::createFromTimestampUTC($to)->toIso8601String(),
            'time_zone' => $tz,
            'groups' => $groups,
            'ticks' => $this->ticks($from, $to, $tz),
        ];
    }

    private function inZone(Device $device, array $zone): bool
    {
        return ($zone['id'] !== null && $device->zone_external_id === $zone['id'])
            || ($device->zone_external_id === null && $device->zone_name !== null && $device->zone_name === $zone['name']);
    }

    private function deviceLane(Device $device, Collection $events, int $from, int $to, string $tz): array
    {
        $kind = self::deviceKind($device->type);
        $sub = self::shortType($device->type).($device->room_name ? ' · '.$device->room_name : '');
        $offline = $this->pairIntervals($events, 'device_offline', 'device_online', $device->online === false, $from, $to);
        // Door and plug history only exists since LIVERN first saw the device (or its first stored event).
        $recordedSince = min(
            $device->created_at?->getTimestamp() ?? $from,
            $events->first()?->occurred_at->getTimestamp() ?? PHP_INT_MAX,
        );
        $notRecorded = $kind !== 'motion' && $recordedSince > $from
            ? [['a' => $from, 'b' => min($to, $recordedSince)]] : [];

        if ($kind === 'motion') {
            [$motion, $health] = $this->motionIntervals($events, $from, $to);
            $summary = $this->motionSummary($motion, $health);
            $marks = [...$this->mark($motion, 'motion', $from, $to, $tz), ...$this->mark($health, 'health', $from, $to, $tz)];
        } elseif ($kind === 'door') {
            $open = $this->pairIntervals($events, HouseholdEvent::DOOR_OPEN, HouseholdEvent::DOOR_CLOSED, ($device->state['open'] ?? null) === true, $from, $to);
            $opens = $events->where('event_type', HouseholdEvent::DOOR_OPEN)->filter(fn ($e) => $e->occurred_at->getTimestamp() >= $from)->count();
            $now = ($device->state['open'] ?? null) === true ? 'open' : (($device->state['open'] ?? null) === false ? 'closed' : 'unknown');
            $summary = sprintf('%d open(s) · open %s · now %s', $opens, $this->duration($this->total($open)), $now);
            $marks = [...$this->mark($notRecorded, 'nodata', $from, $to, $tz), ...$this->mark($open, 'open', $from, $to, $tz)];
        } else {
            $relay = is_bool($device->state['on'] ?? null) ? ' · relay '.($device->state['on'] ? 'on' : 'off') : '';
            $summary = ($device->online === null ? 'state unknown' : ($device->online ? 'online' : 'offline')).$relay;
            $marks = $this->mark($notRecorded, 'nodata', $from, $to, $tz);
            if (self::shortType($device->type) === 'Outlet') {
                $sub .= ' · senses as part of zone';
            }
        }
        if ($offline !== []) {
            $summary .= sprintf(' · %d offline period(s)', count($offline));
        }

        $lane = $this->lane($kind, $device->name ?: $device->external_id, $sub, $summary, [...$marks, ...$this->mark($offline, 'offline', $from, $to, $tz)]);
        $lane['device_id'] = $device->id;
        $lane['alert'] = $kind === 'door' && ($device->state['open'] ?? null) === true ? 'OPEN' : ($device->online === false ? 'OFFLINE' : null);

        return $lane;
    }

    /** Periods Nami reported as "no motion" (is_motion=false): sensing was running and nothing moved. */
    public function stillIntervals(Collection $events, int $from, int $to): array
    {
        $list = $events->values();
        $out = [];
        foreach ($list as $i => $event) {
            if ($event->event_type !== 'sensing_state') {
                continue;
            }
            $a = $event->occurred_at->getTimestamp();
            $out[] = ['a' => $a, 'b' => $this->intervalEnd($event, $list->slice($i + 1), $a, $to)];
        }

        return $this->clip($out, $from, $to);
    }

    /** @return array{0: list<array{a:int,b:int}>, 1: list<array{a:int,b:int,health:string}>} motion and unhealthy-sensing intervals */
    public function motionIntervals(Collection $events, int $from, int $to): array
    {
        $list = $events->values();
        $motion = [];
        $health = [];
        foreach ($list as $i => $event) {
            if (! in_array($event->event_type, [HouseholdEvent::MOTION, 'sensing_state'], true)) {
                continue;
            }
            $a = $event->occurred_at->getTimestamp();
            $b = $this->intervalEnd($event, $list->slice($i + 1), $a, $to);
            if ($event->event_type === HouseholdEvent::MOTION) {
                $motion[] = ['a' => $a, 'b' => $b];
            }
            $state = $event->payload['health'] ?? null;
            if (is_string($state) && $state !== 'healthy') {
                $health[] = ['a' => $a, 'b' => $b, 'health' => $state];
            }
        }

        return [$this->clip($motion, $from, $to), $this->clip($health, $from, $to)];
    }

    private function intervalEnd(HouseholdEvent $event, Collection $later, int $a, int $to): int
    {
        $ended = $event->payload['ended_at'] ?? null;
        if (is_string($ended) && ($t = strtotime($ended)) !== false) {
            return max($a, $t);
        }
        $end = $later->first(fn ($e) => $e->event_type === 'motion_end');
        if ($end) {
            return $end->occurred_at->getTimestamp();
        }
        // Nami reports one interval after another per sensor, so a newer interval from the same
        // sensor closes an "ongoing" one that was stored before Nami sent its end.
        $isCurrent = ($event->payload['is_current'] ?? false) === true;
        if ($isCurrent) {
            $next = $later->first(fn ($e) => in_array($e->event_type, [HouseholdEvent::MOTION, 'sensing_state'], true));
            if ($next) {
                return max($a, min($to, $next->occurred_at->getTimestamp()));
            }
        }

        return $isCurrent || $to - $a < self::ONGOING_LIMIT ? $to : $a + 60;
    }

    /** Pair start/stop events (door open→closed, offline→online) into intervals. */
    public function pairIntervals(Collection $events, string $startType, string $stopType, bool $activeNow, int $from, int $to): array
    {
        $out = [];
        $start = null;
        $seenAny = false;
        foreach ($events as $event) {
            $t = $event->occurred_at->getTimestamp();
            if ($event->event_type === $startType && $start === null) {
                $start = $t;
            } elseif ($event->event_type === $stopType) {
                if ($start === null && ! $seenAny) {
                    $start = $from; // it was already active when the loaded history begins
                }
                if ($start !== null) {
                    $out[] = ['a' => $start, 'b' => $t];
                }
                $start = null;
            }
            $seenAny = $seenAny || in_array($event->event_type, [$startType, $stopType], true);
        }
        if ($start !== null) {
            $out[] = ['a' => $start, 'b' => $activeNow ? $to : $start + 60];
        }

        return $this->clip($out, $from, $to);
    }

    private function clip(array $intervals, int $from, int $to): array
    {
        return array_values(array_filter(array_map(
            fn ($x) => ['a' => max($from, $x['a']), 'b' => min($to, $x['b'])] + $x,
            $intervals,
        ), fn ($x) => $x['b'] > $x['a']));
    }

    private function mark(array $intervals, string $kind, int $from, int $to, string $tz): array
    {
        $span = max(1, $to - $from);
        $label = ['motion' => 'Motion', 'open' => 'Open', 'offline' => 'Offline', 'nodata' => 'Not recorded yet', 'health' => 'Sensing'][$kind];

        return array_map(function ($x) use ($kind, $from, $to, $span, $tz, $label) {
            $a = Carbon::createFromTimestampUTC($x['a'])->timezone($tz);
            $b = Carbon::createFromTimestampUTC($x['b'])->timezone($tz);
            $title = $kind === 'nodata'
                ? 'Not recorded – device was not yet known to LIVERN'
                : sprintf('%s %s – %s (%s)', $kind === 'health' ? ucfirst($x['health']).' sensing' : $label,
                    $a->format('D H:i'), $x['b'] >= $to - 1 ? 'now' : $b->format('H:i'), $this->duration($x['b'] - $x['a']));

            return [
                'kind' => $kind === 'health' ? 'health-'.$x['health'] : $kind,
                'start' => $a->toIso8601String(),
                'end' => $b->toIso8601String(),
                'left' => round(($x['a'] - $from) / $span * 100, 3),
                'width' => round(max(0.25, ($x['b'] - $x['a']) / $span * 100), 3),
                'title' => $title,
            ];
        }, $intervals);
    }

    private function lane(string $kind, string $name, string $sub, string $summary, array $marks): array
    {
        return ['kind' => $kind, 'name' => $name, 'sub' => $sub, 'summary' => $summary, 'marks' => $marks];
    }

    private function motionSummary(array $motion, array $health): string
    {
        $text = sprintf('%d motion(s) · %s', count($motion), $this->duration($this->total($motion)));

        return $health ? $text.sprintf(' · %d sensing issue(s)', count($health)) : $text;
    }

    private function total(array $intervals): int
    {
        return array_sum(array_map(fn ($x) => $x['b'] - $x['a'], $intervals));
    }

    private function duration(int $seconds): string
    {
        return match (true) {
            $seconds < 60 => $seconds.' s',
            $seconds < 3600 => round($seconds / 60).' min',
            default => round($seconds / 3600, 1).' h',
        };
    }

    private function ticks(int $from, int $to, string $tz): array
    {
        $span = $to - $from;
        $step = $span <= 6 * 3600 ? 3600 : ($span <= 86400 ? 3 * 3600 : 86400);
        $t = Carbon::createFromTimestampUTC($from)->timezone($tz);
        $t = $step === 86400 ? $t->addDay()->startOfDay() : $t->startOfHour()->addHour();
        while ($step === 3 * 3600 && $t->hour % 3 !== 0) {
            $t->addHour();
        }
        $ticks = [['left' => 0, 'label' => Carbon::createFromTimestampUTC($from)->timezone($tz)->format('M j, H:i'), 'edge' => 'start']];
        for (; $t->getTimestamp() < $to - $span * 0.08; $t->addSeconds($step)) {
            if ($t->getTimestamp() - $from < $span * 0.16) {
                continue;
            }
            $ticks[] = [
                'left' => round(($t->getTimestamp() - $from) / $span * 100, 2),
                'label' => $step === 86400 ? $t->format('D j') : $t->format('H:i'),
                'edge' => null,
            ];
        }
        $ticks[] = ['left' => 100, 'label' => 'now', 'edge' => 'end'];

        return $ticks;
    }
}
