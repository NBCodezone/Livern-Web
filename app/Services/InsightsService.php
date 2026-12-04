<?php

namespace App\Services;

use App\Models\AlertRule;
use App\Models\Device;
use App\Models\Household;
use App\Models\HouseholdEvent;
use App\Models\RestEvent;
use App\Models\RestInsight;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Day activity, night rest and 7-day trends for one household, built only from
 * stored Nami data (zone and device motion, "no motion" periods, door history).
 * Shared by the web dashboard and the mobile API.
 *
 * Rest is estimated from motion: still periods of 30+ minutes that overlap the
 * household's night-time, joined across short awake moments (interruptions).
 */
class InsightsService
{
    public const VIEWS = ['day', 'week-activity', 'week-rest'];

    /** A still period this long counts as rest. */
    public const REST_MIN_GAP = 1800;

    /** Awake moments up to 10 minutes inside a rest period are interruptions, not getting up. */
    public const MAX_INTERRUPTION = 600;

    /** The rest chart runs from 18:00 the evening before to 12:00 on the day. */
    private const REST_WINDOW_START_HOUR = 18;

    private const REST_WINDOW_END_HOUR = 12;

    /** The same door change stored twice (sync and webhook) lands within this many seconds. */
    private const DOOR_REPEAT_SECONDS = 120;

    private const EVENT_TYPES = [HouseholdEvent::MOTION, 'motion_end', 'sensing_state', HouseholdEvent::DOOR_OPEN, HouseholdEvent::DOOR_CLOSED];

    public function __construct(private readonly DeviceOverviewService $overview) {}

    /** Household-local date from user input; invalid or future dates become today. */
    public function date(Household $household, ?string $input, ?CarbonInterface $now = null): CarbonImmutable
    {
        $today = CarbonImmutable::instance($now ?? now())->timezone($household->time_zone)->startOfDay();
        if (! is_string($input) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $input)) {
            return $today;
        }
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $input, $household->time_zone);
        } catch (\Throwable) {
            return $today;
        }

        return $date && $date->lte($today) && $date->gte($today->subYear()) ? $date : $today;
    }

    /** Activity, chart lanes and the night before, for one household-local day. */
    public function day(Household $household, CarbonImmutable $date, ?CarbonInterface $now = null): array
    {
        $now = ($now ?? now())->getTimestamp();
        $start = $date->startOfDay()->getTimestamp();
        $end = $date->addDay()->startOfDay()->getTimestamp();
        $until = min($end, $now);
        $data = $this->intervals($household, $start, $until, $now);

        $activity = $this->union($data['activity']);
        $lanes = array_map(fn (array $lane) => [
            'kind' => $lane['kind'],
            'name' => $lane['name'],
            'sub' => $lane['sub'],
            'device_id' => $lane['device_id'],
            'segments' => [
                ...$this->segments($lane['still'], 'still', $start, $end, $household),
                ...$this->segments($lane['motion'], 'motion', $start, $end, $household),
                ...$this->segments($lane['open'], 'open', $start, $end, $household),
                ...$this->segments($lane['nodata'] ?? [], 'nodata', $start, $end, $household),
            ],
        ], $data['lanes']);

        return [
            'date' => $date->toDateString(),
            'label' => $this->dayLabel($date, $now, $household),
            'is_today' => $until < $end,
            'previous' => $date->subDay()->toDateString(),
            'next' => $until < $end ? null : $date->addDay()->toDateString(),
            'time_zone' => $household->time_zone,
            'activity' => [
                'total_seconds' => $this->total($activity),
                'total' => $this->human($this->total($activity)),
                'door_openings' => $data['door_openings'],
                'first_at' => $activity ? $this->iso($activity[0]['a'], $household) : null,
                'last_at' => $activity ? $this->iso(end($activity)['b'], $household) : null,
                'has_sensing' => $data['has_sensing'],
            ],
            'lanes' => $lanes,
            'door_history' => $this->doorHistoryRows($data['door_history'], $start, $household),
            'door_history_since' => $data['door_history_since'] !== null ? $this->iso($data['door_history_since'], $household) : null,
            'ticks' => array_map(fn ($h) => ['left' => round($h / 24 * 100, 3), 'label' => sprintf('%02d', $h)], range(0, 23)),
            'now_left' => $until < $end ? round(($now - $start) / 86400 * 100, 3) : null,
            'rest' => $this->rest($household, $date, $now),
        ];
    }

    /** Night rest that ends on the morning of $date (window: 18:00 the evening before to 12:00). */
    public function rest(Household $household, CarbonImmutable $date, ?int $now = null, ?array $data = null): array
    {
        $now ??= now()->getTimestamp();
        [$w0, $w1] = $this->restWindow($date);
        $until = min($w1, $now);
        $base = [
            'date' => $date->toDateString(),
            'window_start' => $this->iso($w0, $household),
            'window_end' => $this->iso($w1, $household),
            'status' => 'no_data',
            'source' => null, // 'nami' (Nami rest insights) or 'estimate' (LIVERN, from motion)
            'total_seconds' => null, 'total' => null, 'interruptions' => null,
            'bed_at' => null, 'out_of_bed_at' => null, 'bed_time' => null, 'out_of_bed_time' => null,
            'in_progress' => false,
            'segments' => [],
            'ticks' => $this->restTicks($w0, $w1, $household),
            'now_left' => $now < $w1 && $now > $w0 ? round(($now - $w0) / ($w1 - $w0) * 100, 3) : null,
        ];
        if ($until <= $w0) {
            return ['status' => 'not_started'] + $base;
        }

        $data ??= $this->intervals($household, $w0, $until, $now);
        $motion = $this->clipAll($this->union($data['motion']), $w0, $until);
        $coverage = $this->clipAll($this->union([...$data['motion'], ...$data['still']]), $w0, $until);

        // Nami's own rest insight for this night wins over the LIVERN estimate.
        $nami = $this->namiRest($household, $date, $w0, $w1, $until, $coverage);
        if ($nami !== null) {
            return $nami + $base;
        }

        if ($coverage === [] || $motion === []) {
            return ['status' => $coverage === [] ? 'no_data' : 'no_activity'] + $base;
        }

        // Rest candidates: still periods (no motion while sensing ran) of 30+ minutes.
        $still = $this->intersect($this->complement($motion, $w0, $until), $coverage);
        $candidates = array_values(array_filter($still, fn ($x) => $x['b'] - $x['a'] >= self::REST_MIN_GAP));

        $episodes = [];
        foreach ($candidates as $gap) {
            $last = count($episodes) - 1;
            if ($last >= 0 && $gap['a'] - $episodes[$last]['b'] <= self::MAX_INTERRUPTION) {
                $episodes[$last]['b'] = $gap['b'];
                $episodes[$last]['parts'][] = $gap;
            } else {
                $episodes[] = ['a' => $gap['a'], 'b' => $gap['b'], 'parts' => [$gap]];
            }
        }

        [$core0, $core1] = $this->nightCore($household, $date);
        $best = null;
        foreach ($episodes as $episode) {
            if ($episode['b'] <= $core0 || $episode['a'] >= $core1) {
                continue; // does not touch night-time
            }
            $episode['rest'] = $this->total($episode['parts']);
            if ($best === null || $episode['rest'] > $best['rest']) {
                $best = $episode;
            }
        }
        $awake = $this->segments($coverage, 'awake', $w0, $w1, $household);
        if ($best === null) {
            return ['status' => 'no_rest', 'segments' => $awake] + $base;
        }

        $inProgress = $until < $w1 && $best['b'] >= $until - 60;
        $outOfBed = $inProgress || $best['b'] >= $w1 - 60 ? null : $best['b'];
        $awakeParts = $this->complement($best['parts'], $w0, $w1);

        return [
            // No motion after resting by noon: nobody got up (or the home is empty). Shown, not averaged.
            'status' => ! $inProgress && $outOfBed === null ? 'no_wake' : 'ok',
            'source' => 'estimate',
            'total_seconds' => $best['rest'],
            'total' => $this->human($best['rest']),
            'interruptions' => count($best['parts']) - 1,
            'bed_at' => $this->iso($best['a'], $household),
            'out_of_bed_at' => $outOfBed ? $this->iso($outOfBed, $household) : null,
            'bed_time' => $this->local($best['a'], $household)->format('H:i'),
            'out_of_bed_time' => $outOfBed ? $this->local($outOfBed, $household)->format('H:i') : null,
            'in_progress' => $inProgress,
            'segments' => [
                ...$this->segments($this->intersect($awakeParts, $coverage), 'awake', $w0, $w1, $household),
                ...$this->segments($best['parts'], 'rest', $w0, $w1, $household),
            ],
        ] + $base;
    }

    /**
     * Nami's rest insight for the night ending on $date (zone algorithm v2 preferred, then WiDAR v1),
     * with its rest intervals for the chart. Null when Nami has no insight for this night.
     */
    private function namiRest(Household $household, CarbonImmutable $date, int $w0, int $w1, int $until, array $coverage): ?array
    {
        $insight = RestInsight::where('household_id', $household->id)
            ->whereDate('day', $date->toDateString())
            ->orderByRaw("case when algorithm = 'v2' then 0 else 1 end")
            ->orderByDesc('total_rest_minutes')
            ->first();
        if (! $insight) {
            return null;
        }

        $rest = RestEvent::where('household_id', $household->id)
            ->where('algorithm', $insight->algorithm)
            ->where('source_key', $insight->source_key)
            ->where('started_at', '<', CarbonImmutable::createFromTimestampUTC($w1))
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', CarbonImmutable::createFromTimestampUTC($w0)))
            ->orderBy('started_at')
            ->get()
            ->map(fn (RestEvent $e) => ['a' => $e->started_at->getTimestamp(), 'b' => $e->ended_at?->getTimestamp() ?? $until])
            ->all();
        $bed = $insight->went_to_bed_at?->getTimestamp();
        $out = $insight->out_of_bed_at?->getTimestamp();
        // Awake: the rest of the sensed time in the window (or the bed-to-up span when only Nami data exists).
        $sensed = $coverage ?: ($bed && $out ? [['a' => $bed, 'b' => $out]] : []);
        $awake = $this->intersect($this->complement($rest, $w0, $w1), $sensed);
        $seconds = $insight->total_rest_minutes * 60;

        return [
            'status' => 'ok',
            'source' => 'nami',
            'total_seconds' => $seconds,
            'total' => $this->human($seconds),
            'interruptions' => $insight->interruptions,
            'bed_at' => $bed ? $this->iso($bed, $household) : null,
            'out_of_bed_at' => $out ? $this->iso($out, $household) : null,
            'bed_time' => $bed ? $this->local($bed, $household)->format('H:i') : null,
            'out_of_bed_time' => $out ? $this->local($out, $household)->format('H:i') : null,
            'in_progress' => ! $out && $until < $w1,
            'segments' => [
                ...$this->segments($awake, 'awake', $w0, $w1, $household),
                ...$this->segments($rest, 'rest', $w0, $w1, $household),
            ],
        ];
    }

    /** Seven days ending on $date: activity and door openings per day. */
    public function weekActivity(Household $household, CarbonImmutable $date, ?CarbonInterface $now = null): array
    {
        $now = ($now ?? now())->getTimestamp();
        $first = $date->subDays(6);
        $start = $first->startOfDay()->getTimestamp();
        $until = min($date->addDay()->startOfDay()->getTimestamp(), $now);
        $data = $this->intervals($household, $start, $until, $now);
        $activity = $this->union($data['activity']);

        $days = [];
        for ($d = $first; $d->lte($date); $d = $d->addDay()) {
            $a = $d->startOfDay()->getTimestamp();
            $b = min($d->addDay()->startOfDay()->getTimestamp(), $until);
            $part = $b > $a ? $this->clipAll($activity, $a, $b) : [];
            $days[] = [
                'date' => $d->toDateString(),
                'label' => $d->format('D j'),
                'total_seconds' => $this->total($part),
                'total' => $this->human($this->total($part)),
                'door_openings' => count(array_filter($data['door_opens'], fn ($t) => $t >= $a && $t < $b)),
                'first_at' => $part ? $this->local($part[0]['a'], $household)->format('H:i') : null,
                'last_at' => $part ? $this->local(end($part)['b'], $household)->format('H:i') : null,
            ];
        }
        $active = array_filter($days, fn ($d) => $d['total_seconds'] > 0);

        return [
            'from' => $first->toDateString(),
            'to' => $date->toDateString(),
            'previous' => $date->subWeek()->toDateString(),
            'next' => $date->addWeek()->startOfDay()->getTimestamp() <= $now ? $date->addWeek()->toDateString() : null,
            'days' => $days,
            'average_seconds' => $active ? intdiv(array_sum(array_column($active, 'total_seconds')), count($active)) : null,
            'average' => $active ? $this->human(intdiv(array_sum(array_column($active, 'total_seconds')), count($active))) : null,
            'door_openings' => array_sum(array_column($days, 'door_openings')),
        ];
    }

    /** Seven nights ending on the morning of $date. */
    public function weekRest(Household $household, CarbonImmutable $date, ?CarbonInterface $now = null): array
    {
        $now = ($now ?? now())->getTimestamp();
        $first = $date->subDays(6);
        [$from] = $this->restWindow($first);
        [, $to] = $this->restWindow($date);
        $data = $this->intervals($household, $from, min($to, $now), $now);

        $nights = [];
        for ($d = $first; $d->lte($date); $d = $d->addDay()) {
            $nights[] = $this->rest($household, $d, $now, $data);
        }
        $ok = array_filter($nights, fn ($n) => $n['status'] === 'ok' && ! $n['in_progress']);
        $avg = $ok ? intdiv(array_sum(array_column($ok, 'total_seconds')), count($ok)) : null;

        return [
            'from' => $first->toDateString(),
            'to' => $date->toDateString(),
            'previous' => $date->subWeek()->toDateString(),
            'next' => $date->addWeek()->startOfDay()->getTimestamp() <= $now ? $date->addWeek()->toDateString() : null,
            'nights' => $nights,
            'average_seconds' => $avg,
            'average' => $avg !== null ? $this->human($avg) : null,
            'nights_counted' => count($ok),
            'ticks' => $nights[0]['ticks'] ?? [],
        ];
    }

    /** One row for the households overview: like a profile line in a care dashboard. */
    public function overviewRow(Household $household, ?CarbonInterface $now = null): array
    {
        $today = $this->date($household, null, $now);
        $day = $this->weekActivity($household, $today, $now)['days'];
        $week = $this->weekRest($household, $today, $now);
        $lastNight = end($week['nights']);

        return [
            'today_activity_seconds' => end($day)['total_seconds'],
            'today_activity' => end($day)['total'],
            'out_of_bed_today' => $lastNight['out_of_bed_time'] ?? null,
            'resting_now' => (bool) ($lastNight['in_progress'] ?? false),
            'last_night_rest_seconds' => $lastNight['total_seconds'] ?? null,
            'last_night_rest' => $lastNight['total'] ?? null,
            'last_night_status' => $lastNight['status'] ?? 'no_data',
            'rest_average_seconds' => $week['average_seconds'],
            'rest_average' => $week['average'],
            'nights_counted' => $week['nights_counted'],
        ];
    }

    /**
     * Motion, still and door-open intervals per lane between $from and $to (unix seconds).
     * Events from a day earlier are loaded so intervals that began before $from are included.
     */
    private function intervals(Household $household, int $from, int $to, int $now): array
    {
        $loadUntil = min($now, $to + 86400);
        $events = $household->events()
            ->whereIn('event_type', self::EVENT_TYPES)
            ->where('occurred_at', '>=', CarbonImmutable::createFromTimestampUTC($from - 86400))
            ->where('occurred_at', '<=', CarbonImmutable::createFromTimestampUTC($loadUntil))
            ->orderBy('occurred_at')
            ->get();
        $byKey = $events->groupBy(fn (HouseholdEvent $e) => $e->device_id
            ? 'd:'.$e->device_id
            : (isset($e->payload['zone_id']) ? 'z:'.$e->payload['zone_id'] : 'none'));

        $order = ['motion' => 0, 'door' => 1];
        $devices = $household->devices()->get()
            ->filter(fn (Device $d) => isset($order[DeviceOverviewService::deviceKind($d->type)]))
            ->sortBy(fn (Device $d) => [$order[DeviceOverviewService::deviceKind($d->type)], mb_strtolower($d->name ?: $d->external_id)])
            ->values();

        $lanes = [];
        $used = [];
        foreach ($this->overview->zones($household) as $zone) {
            if ($zone['id'] !== null) {
                $lanes[] = $this->sensingLane('zone', $zone['name'], 'Zone', null, $byKey->get('z:'.$zone['id'], collect()), $from, $to);
            }
            foreach ($devices as $device) {
                if (($zone['id'] !== null && $device->zone_external_id === $zone['id'])
                    || ($device->zone_external_id === null && $device->zone_name === $zone['name'])) {
                    $used[] = $device->id;
                    $lanes[] = $this->deviceLane($device, $byKey->get('d:'.$device->id, collect()), $from, $to, $loadUntil);
                }
            }
        }
        foreach ($devices->reject(fn ($d) => in_array($d->id, $used, true)) as $device) {
            $lanes[] = $this->deviceLane($device, $byKey->get('d:'.$device->id, collect()), $from, $to, $loadUntil);
        }

        $sensing = array_filter($lanes, fn ($l) => $l['kind'] !== 'door');
        $zones = array_filter($lanes, fn ($l) => $l['kind'] === 'zone');
        $merge = fn (array $list, string $key) => array_merge(...array_values(array_map(fn ($l) => $l[$key], $list)) ?: [[]]);

        return [
            'lanes' => $lanes,
            // Activity time follows the zone (Wi-Fi sensing) motion, like the Nami app; homes
            // without zones use their motion sensors. Rest uses every motion source.
            'activity' => $merge($zones ?: $sensing, 'motion'),
            'motion' => $merge($sensing, 'motion'),
            'still' => array_merge(...array_values(array_map(fn ($l) => $l['still'], $sensing)) ?: [[]]),
            'has_sensing' => $sensing !== [],
            'door_openings' => array_sum(array_map(fn ($l) => count(array_filter($l['opens'], fn ($t) => $t >= $from && $t < $to)), $lanes)),
            'door_opens' => array_merge(...array_values(array_map(fn ($l) => $l['opens'], $lanes)) ?: [[]]),
            'door_history' => $merge($lanes, 'history'),
            'door_history_since' => collect($lanes)->where('kind', 'door')->min('recorded_since'),
        ];
    }

    private function sensingLane(string $kind, string $name, string $sub, ?int $deviceId, Collection $events, int $from, int $to): array
    {
        [$motion] = $this->overview->motionIntervals($events, $from, $to);

        return [
            'kind' => $kind, 'name' => $name, 'sub' => $sub, 'device_id' => $deviceId,
            'motion' => $motion,
            'still' => $this->overview->stillIntervals($events, $from, $to),
            'open' => [], 'opens' => [], 'history' => [],
        ];
    }

    private function deviceLane(Device $device, Collection $events, int $from, int $to, int $loadUntil): array
    {
        $name = $device->name ?: $device->external_id;
        $sub = DeviceOverviewService::shortType($device->type).($device->room_name ? ' · '.$device->room_name : '');
        if (DeviceOverviewService::deviceKind($device->type) === 'motion') {
            return $this->sensingLane('motion', $name, $sub, $device->id, $events, $from, $to);
        }

        // Pair over everything loaded so a door that closed after $to is still shown as open until then.
        $open = $this->overview->pairIntervals($events, HouseholdEvent::DOOR_OPEN, HouseholdEvent::DOOR_CLOSED,
            ($device->state['open'] ?? null) === true, $from - 86400, $loadUntil);

        // Nami keeps no door history: before LIVERN first saw this sensor nothing is known.
        $firstEvent = $events->first(fn ($e) => in_array($e->event_type, [HouseholdEvent::DOOR_OPEN, HouseholdEvent::DOOR_CLOSED], true));
        $recordedSince = min($device->created_at?->getTimestamp() ?? $from, $firstEvent?->occurred_at->getTimestamp() ?? PHP_INT_MAX);

        return [
            'kind' => 'door', 'name' => $name, 'sub' => $sub, 'device_id' => $device->id,
            'motion' => [], 'still' => [],
            'nodata' => $recordedSince > $from ? [['a' => $from, 'b' => min($to, $recordedSince)]] : [],
            'open' => $this->clipAll($open, $from, $to),
            'opens' => $events->where('event_type', HouseholdEvent::DOOR_OPEN)->map(fn ($e) => $e->occurred_at->getTimestamp())->values()->all(),
            'history' => $this->doorHistory($device, $events, $from, $to, $loadUntil),
            'recorded_since' => $recordedSince,
        ];
    }

    /**
     * Each recorded opening of one door that touches [$from, $to): when it opened, when it closed.
     * A repeated open or close within DOOR_REPEAT_SECONDS is the same change seen twice (sync and webhook).
     *
     * @return list<array{device_id: int, door: string, opened: ?int, closed: ?int, open_now: bool, recorded_by: string}>
     */
    private function doorHistory(Device $device, Collection $events, int $from, int $to, int $loadUntil): array
    {
        $doorEvents = $events->filter(fn (HouseholdEvent $e) => in_array($e->event_type, [HouseholdEvent::DOOR_OPEN, HouseholdEvent::DOOR_CLOSED], true))->values();
        $isOpenNow = ($device->state['open'] ?? null) === true;
        $entry = fn (?int $opened, ?int $closed, HouseholdEvent $by) => [
            'device_id' => $device->id, 'door' => $device->name ?: $device->external_id,
            'opened' => $opened, 'closed' => $closed, 'open_now' => false,
            'recorded_by' => $by->source === 'nami-push' ? 'webhook' : ($by->source === 'demo' ? 'demo' : 'sync'),
        ];

        $rows = [];
        $pending = null;
        $previous = null;
        foreach ($doorEvents as $event) {
            $t = $event->occurred_at->getTimestamp();
            $repeat = $previous !== null && $previous->event_type === $event->event_type
                && $t - $previous->occurred_at->getTimestamp() <= self::DOOR_REPEAT_SECONDS;
            if (! $repeat) {
                if ($event->event_type === HouseholdEvent::DOOR_OPEN) {
                    if ($pending !== null) {
                        $rows[] = $pending; // the close in between was not recorded
                    }
                    $pending = $entry($t, null, $event);
                } elseif ($pending !== null) {
                    $rows[] = ['closed' => $t] + $pending;
                    $pending = null;
                } else {
                    $rows[] = $entry(null, $t, $event); // opened before the loaded history
                }
            }
            $previous = $event;
        }
        if ($pending !== null) {
            $rows[] = ['open_now' => $isOpenNow] + $pending;
        }

        return array_values(array_filter($rows, function (array $row) use ($from, $to, $loadUntil): bool {
            $start = $row['opened'] ?? $row['closed'];
            $end = $row['closed'] ?? ($row['open_now'] ? $loadUntil : $row['opened']);

            return $start < $to && $end >= $from;
        }));
    }

    /** Door history rows for display: local times, the date when it is not $dayStart's, and how long it stood open. */
    private function doorHistoryRows(array $rows, int $dayStart, Household $household): array
    {
        usort($rows, fn ($x, $y) => ($x['opened'] ?? $x['closed']) <=> ($y['opened'] ?? $y['closed']));
        $dayEnd = $dayStart + 86400;
        $time = fn (?int $t) => $t === null ? null
            : $this->local($t, $household)->format($t >= $dayStart && $t < $dayEnd ? 'H:i:s' : 'D j M H:i:s');

        return array_map(fn (array $row) => [
            'device_id' => $row['device_id'],
            'door' => $row['door'],
            'opened_at' => $row['opened'] !== null ? $this->iso($row['opened'], $household) : null,
            'closed_at' => $row['closed'] !== null ? $this->iso($row['closed'], $household) : null,
            'opened' => $time($row['opened']),
            'closed' => $time($row['closed']),
            'open_now' => $row['open_now'],
            'duration_seconds' => $row['opened'] !== null && $row['closed'] !== null ? $row['closed'] - $row['opened'] : null,
            'duration' => $row['opened'] !== null && $row['closed'] !== null ? $this->human($row['closed'] - $row['opened']) : null,
            'recorded_by' => $row['recorded_by'],
        ], $rows);
    }

    private function restWindow(CarbonImmutable $date): array
    {
        $day = $date->startOfDay();

        return [
            $day->subDay()->setTime(self::REST_WINDOW_START_HOUR, 0)->getTimestamp(),
            $day->setTime(self::REST_WINDOW_END_HOUR, 0)->getTimestamp(),
        ];
    }

    /** Night-time from the alert settings (default 22:00–06:00), for the night ending on $date. */
    private function nightCore(Household $household, CarbonImmutable $date): array
    {
        $rules = $household->alertRule?->settings() ?? AlertRule::DEFAULTS;
        [$sh, $sm] = array_map('intval', explode(':', $rules['night_start'] ?? '22:00'));
        [$eh, $em] = array_map('intval', explode(':', $rules['night_end'] ?? '06:00'));
        $day = $date->startOfDay();
        $start = $sh >= 12 ? $day->subDay()->setTime($sh, $sm) : $day->setTime($sh, $sm);

        return [$start->getTimestamp(), $day->setTime($eh, $em)->getTimestamp()];
    }

    private function restTicks(int $w0, int $w1, Household $household): array
    {
        $ticks = [];
        for ($t = $w0; $t <= $w1; $t += 3600) {
            $ticks[] = ['left' => round(($t - $w0) / ($w1 - $w0) * 100, 3), 'label' => $this->local($t, $household)->format('H')];
        }

        return $ticks;
    }

    /** Positioned chart segments with a readable range and duration for the tooltip. */
    private function segments(array $intervals, string $kind, int $from, int $to, Household $household): array
    {
        $span = max(1, $to - $from);
        $labels = ['motion' => 'Motion', 'still' => 'No motion', 'open' => 'Door open', 'rest' => 'Rest', 'awake' => 'Awake', 'nodata' => 'Not recorded yet'];

        return array_map(fn ($x) => [
            'kind' => $kind,
            'label' => $labels[$kind],
            'start' => $this->iso($x['a'], $household),
            'end' => $this->iso($x['b'], $household),
            'range' => $this->local($x['a'], $household)->format('H:i:s').' – '.$this->local($x['b'], $household)->format('H:i:s'),
            'duration' => $this->human($x['b'] - $x['a']),
            'left' => round(($x['a'] - $from) / $span * 100, 3),
            'width' => round(max(0.15, ($x['b'] - $x['a']) / $span * 100), 3),
        ], $this->clipAll($intervals, $from, $to));
    }

    private function union(array $intervals): array
    {
        usort($intervals, fn ($x, $y) => $x['a'] <=> $y['a']);
        $out = [];
        foreach ($intervals as $x) {
            $last = count($out) - 1;
            if ($last >= 0 && $x['a'] <= $out[$last]['b']) {
                $out[$last]['b'] = max($out[$last]['b'], $x['b']);
            } else {
                $out[] = ['a' => $x['a'], 'b' => $x['b']];
            }
        }

        return $out;
    }

    /** Parts of [$from, $to] not covered by the (merged) intervals. */
    private function complement(array $intervals, int $from, int $to): array
    {
        $out = [];
        $cursor = $from;
        foreach ($this->union($intervals) as $x) {
            if ($x['a'] > $cursor) {
                $out[] = ['a' => $cursor, 'b' => min($x['a'], $to)];
            }
            $cursor = max($cursor, $x['b']);
        }
        if ($cursor < $to) {
            $out[] = ['a' => $cursor, 'b' => $to];
        }

        return array_values(array_filter($out, fn ($x) => $x['b'] > $x['a']));
    }

    private function intersect(array $left, array $right): array
    {
        $out = [];
        foreach ($this->union($left) as $x) {
            foreach ($this->union($right) as $y) {
                $a = max($x['a'], $y['a']);
                $b = min($x['b'], $y['b']);
                if ($b > $a) {
                    $out[] = ['a' => $a, 'b' => $b];
                }
            }
        }

        return $out;
    }

    private function clipAll(array $intervals, int $from, int $to): array
    {
        $out = [];
        foreach ($intervals as $x) {
            $a = max($from, $x['a']);
            $b = min($to, $x['b']);
            if ($b > $a) {
                $out[] = ['a' => $a, 'b' => $b] + $x;
            }
        }

        return $out;
    }

    private function total(array $intervals): int
    {
        return (int) array_sum(array_map(fn ($x) => $x['b'] - $x['a'], $intervals));
    }

    /** "1 hr 3 min", "45 min", "40 sec". */
    public function human(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.' sec';
        }
        $minutes = (int) round($seconds / 60); // nearest minute, as the Nami app shows durations
        if ($minutes < 60) {
            return $minutes.' min';
        }

        return intdiv($minutes, 60).' hr'.($minutes % 60 ? ' '.($minutes % 60).' min' : '');
    }

    private function dayLabel(CarbonImmutable $date, int $now, Household $household): string
    {
        $today = CarbonImmutable::createFromTimestamp($now, $household->time_zone)->startOfDay();
        $prefix = match (true) {
            $date->equalTo($today) => 'Today, ',
            $date->equalTo($today->subDay()) => 'Yesterday, ',
            default => '',
        };

        return $prefix.$date->format('l j F Y');
    }

    private function local(int $timestamp, Household $household): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestamp($timestamp, $household->time_zone);
    }

    private function iso(int $timestamp, Household $household): string
    {
        return $this->local($timestamp, $household)->toIso8601String();
    }
}
