<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Household;
use App\Models\HouseholdEvent;
use App\Models\NamiPlace;
use App\Models\NamiPlaceRegistration;
use App\Models\RestEvent;
use App\Models\RestInsight;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class NamiIntegrationService
{
    public function __construct(private readonly NamiClient $client) {}

    public function linkPlace(Household $household, string $placeId): NamiPlace
    {
        $credentials = $this->client->linkPlace($placeId);

        return NamiPlace::updateOrCreate(
            ['household_id' => $household->id],
            [
                'place_id' => (string) ($credentials['place_id'] ?? $placeId),
                'access_token' => $credentials['access_token'],
                'refresh_token' => $credentials['refresh_token'] ?? null,
                'token_expires_at' => now()->addSeconds((int) ($credentials['expires_in'] ?? 86400)),
            ],
        );
    }

    /**
     * Create a new Nami Place for the household, link it, and register it to the user who created it.
     *
     * @param  array{place_name: string, zone_name: string, room_name: string}  $details
     */
    public function createPlace(Household $household, User $user, array $details): NamiPlace
    {
        $credentials = $this->client->createPlace($details + ['time_zone' => $household->time_zone]);
        $placeId = $credentials['place_id'] ?? $credentials['id'] ?? null;
        if ($placeId === null || $placeId === '') {
            $place = $this->client->place($credentials['access_token']);
            $placeId = $place['id'] ?? $place['place_id'] ?? null;
        }
        if ($placeId === null || $placeId === '') {
            throw new RuntimeException('Nami created the Place but did not return its Place ID.');
        }
        $placeId = (string) $placeId;

        return DB::transaction(function () use ($household, $user, $details, $credentials, $placeId): NamiPlace {
            NamiPlaceRegistration::updateOrCreate(
                ['place_id' => $placeId],
                ['label' => $details['place_name'], 'user_id' => $user->id, 'created_by' => $user->id],
            );

            return NamiPlace::updateOrCreate(
                ['household_id' => $household->id],
                [
                    'place_id' => $placeId,
                    'name' => $details['place_name'],
                    'time_zone' => $household->time_zone,
                    'access_token' => $credentials['access_token'],
                    'refresh_token' => $credentials['refresh_token'] ?? null,
                    'token_expires_at' => now()->addSeconds((int) ($credentials['expires_in'] ?? 86400)),
                ],
            );
        });
    }

    /**
     * A Nami Setup App link and code for pairing devices with the household's Place. Valid about 5 minutes.
     *
     * @return array{code: ?string, url: ?string, expires_at: string, expires_in: int}
     */
    public function pairingLink(Household $household): array
    {
        $place = $household->namiPlace;
        if (! $place) {
            throw new RuntimeException('This household has no linked Nami Place.');
        }
        $this->refreshTokenIfDue($place);

        $config = $this->client->commissioningConfig();
        $profiles = collect($config['profiles'] ?? [])->filter(fn ($profile): bool => is_array($profile) && ! empty($profile['id']));
        $customerProfile = $profiles->first(
            fn (array $profile): bool => (bool) preg_match('/customer|end.?user|consumer/i', $profile['id'].' '.($profile['name'] ?? '')),
        );
        $profileId = config('nami.setup_profile_id') ?: ($customerProfile ?? $profiles->first())['id'] ?? null;
        $redirectUri = config('nami.setup_redirect_uri')
            ?: collect($config['redirect_uris'] ?? [])->first(fn ($uri): bool => is_string($uri) && $uri !== '');
        if (! $profileId || ! $redirectUri) {
            throw new RuntimeException('Nami returned no Setup App profile or return link for this client.');
        }

        $session = $this->client->sessionCode($place->access_token, (string) $profileId, (string) $redirectUri);
        $url = $session['setup_app_url'] ?? $session['url'] ?? null;
        if (empty($session['code']) && ! is_string($url)) {
            throw new RuntimeException('Nami did not return a setup code.');
        }
        $expiresIn = max(60, (int) ($session['expires_in'] ?? 300));

        // Newly paired devices must show on the next sync: read the topology again instead of the cached one.
        Cache::forget('nami-topology:'.$place->id);

        return [
            'code' => isset($session['code']) ? (string) $session['code'] : null,
            'url' => is_string($url) ? $url : null,
            'expires_at' => now()->addSeconds($expiresIn)->toIso8601String(),
            'expires_in' => $expiresIn,
        ];
    }

    /** Place tokens last about a day: get a new one when it ends within 10 minutes (one request at a time). */
    private function refreshTokenIfDue(NamiPlace $place): void
    {
        if ($place->token_expires_at && $place->token_expires_at->gt(now()->addMinutes(10))) {
            return;
        }

        Cache::lock('nami-place-refresh:'.$place->id, 30)->block(10, function () use ($place): void {
            $place->refresh();
            if ($place->token_expires_at && $place->token_expires_at->gt(now()->addMinutes(10))) {
                return;
            }

            $credentials = $this->client->linkPlace($place->place_id);
            $place->update([
                'access_token' => $credentials['access_token'],
                'refresh_token' => $credentials['refresh_token'] ?? $place->refresh_token,
                'token_expires_at' => now()->addSeconds((int) ($credentials['expires_in'] ?? 86400)),
            ]);
        });
        $place->refresh();
    }

    /** Data older than this is refreshed automatically when someone signs in or opens a page. */
    public const AUTO_SYNC_AFTER_SECONDS = 120;

    /** Every sync re-reads this much recent history, because Nami delivers some intervals late. */
    private const LATE_DATA_LOOKBACK = 48 * 3600;

    /** Longest time one automatic sync may hold its household's lock (and may run). */
    private const SYNC_LOCK_SECONDS = 180;

    /** While a page is open in live mode, data is refreshed when older than this. */
    public const LIVE_SYNC_AFTER_SECONDS = 30;

    /** After an outage, a normal sync catches up at most this many recent days (older ones via history fill). */
    private const CATCH_UP_DAYS = 7;

    /** Older days of motion history pulled per sync until NAMI_HISTORY_DAYS is reached. */
    private const HISTORY_DAYS_PER_SYNC = 3;

    /**
     * Which rest data to load: v2 (zone Wi-Fi sensing) when the place has zones, v1 when it has a
     * WiDAR. Returns null when nothing is due (loaded at most every 15 minutes unless $force).
     */
    private function restPlan(NamiPlace $place, array $topology, array $deviceMap, array $windows, bool $force, int $now): ?array
    {
        $algorithms = [];
        if (! empty($topology['zones'])) {
            $algorithms[] = 'v2';
        }
        if (collect($deviceMap)->contains(fn ($d) => DeviceOverviewService::shortType($d['type'] ?? null) === 'WiDAR')) {
            $algorithms[] = 'v1';
        }
        if ($algorithms === [] || (! $force && ! Cache::add('nami-rest:'.$place->id, true, now()->addMinutes(15)))) {
            return null;
        }

        // The last 36 hours (Nami updates the night until noon) plus the motion windows of this sync,
        // merged and cut into pieces of at most 3 days (the Rest Events API limit). The first time a
        // home has no rest data yet, the whole 30 days Nami keeps for insights are loaded at once.
        $ranges = [[$now - 36 * 3600, $now], ...$windows];
        if (! RestInsight::where('household_id', $place->household_id)->exists()
            && ! RestEvent::where('household_id', $place->household_id)->exists()
            && Cache::add('nami-rest-history:'.$place->id, true, now()->addHours(6))) {
            $ranges[] = [$now - 29 * 86400, $now];
        }
        usort($ranges, fn ($x, $y) => $x[0] <=> $y[0]);
        $merged = [];
        foreach ($ranges as [$a, $b]) {
            $last = count($merged) - 1;
            if ($last >= 0 && $a <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $b);
            } else {
                $merged[] = [$a, $b];
            }
        }
        $pieces = [];
        foreach ($merged as [$a, $b]) {
            for ($x = $a; $x < $b; $x += 3 * 86400) {
                $pieces[] = [$x, min($b, $x + 3 * 86400)];
            }
        }
        // Rest insights accept at most 30 days back, and Nami wants `from` at least 2 days before `to`.
        $oldest = max($now - 29 * 86400, min($now - 2 * 86400, min(array_column($pieces, 0))));

        return [
            'algorithms' => $algorithms, 'windows' => $pieces,
            'from_date' => gmdate('Y-m-d', $oldest), 'to_date' => gmdate('Y-m-d', $now + 86400),
        ];
    }

    /** Save rest insights and rest intervals; Nami replaces a night's intervals when it recalculates. */
    private function storeRest(Household $household, array $rest, array $windows): void
    {
        foreach ($rest['insights'] as $insight) {
            if (in_array($insight['algorithm'] ?? 'v1', $rest['loaded'], true)) {
                $this->storeRestInsight($household, $insight, 'api');
            }
        }
        $kept = [];
        foreach ($rest['events'] as $event) {
            $alg = $event['algorithm'] ?? 'v1';
            if (! in_array($alg, $rest['loaded'], true) || empty($event['id']) || empty($event['started_at'])) {
                continue;
            }
            RestEvent::updateOrCreate(
                ['household_id' => $household->id, 'nami_id' => (string) $event['id']],
                [
                    'algorithm' => $alg,
                    'source_key' => (string) ($event['zone_id'] ?? $event['device_id'] ?? ''),
                    'started_at' => Carbon::parse($event['started_at'])->utc(),
                    'ended_at' => ! empty($event['ended_at']) ? Carbon::parse($event['ended_at'])->utc() : null,
                ],
            );
            $kept[] = (string) $event['id'];
        }
        foreach ($windows as [$a, $b]) {
            RestEvent::where('household_id', $household->id)
                ->whereIn('algorithm', $rest['loaded'])
                ->whereBetween('started_at', [Carbon::createFromTimestampUTC($a), Carbon::createFromTimestampUTC($b)])
                ->whereNotIn('nami_id', $kept)
                ->delete();
        }
    }

    /**
     * Store one rest insight from the Rest Insights API (ISO times) or a rest_insight push
     * (unix seconds). The latest version for a night replaces the earlier one.
     */
    public function storeRestInsight(Household $household, array $insight, string $via): ?RestInsight
    {
        $algorithm = (string) ($insight['algorithm'] ?? 'v1');
        $key = (string) ($insight['zone_id'] ?? $insight['device_id'] ?? '');
        if (empty($insight['day']) || $key === '' || ! isset($insight['total_rest_minutes'])) {
            return null;
        }
        $time = fn ($v) => $v === null || $v === '' ? null
            : (is_numeric($v) ? Carbon::createFromTimestampUTC((int) $v) : Carbon::parse((string) $v)->utc());

        return RestInsight::updateOrCreate(
            ['household_id' => $household->id, 'day' => substr((string) $insight['day'], 0, 10), 'algorithm' => $algorithm, 'source_key' => $key],
            [
                'room_id' => $insight['room_id'] ?? null,
                'total_rest_minutes' => (int) $insight['total_rest_minutes'],
                'interruptions' => (int) ($insight['no_of_interruptions'] ?? 0),
                'went_to_bed_at' => $time($insight['went_to_bed_time'] ?? null),
                'out_of_bed_at' => $time($insight['out_of_bed_time'] ?? null),
                'nami_id' => $insight['id'] ?? $insight['nami_id'] ?? null,
                'received_via' => $via,
            ],
        );
    }

    /** Days of history loaded per sync on the loading screen (bigger steps than in the background). */
    public const LOADING_HISTORY_DAYS = 7;

    /**
     * What has been loaded for a household, for the loading screen and the API:
     * history days so far, devices and door sensors, rest nights, and since when door history exists.
     */
    public function progress(Household $household): array
    {
        $place = $household->namiPlace()->first();
        $target = max(0, (int) config('nami.history_days', 30));
        $loaded = $place?->history_from
            ? min($target, (int) floor((now()->getTimestamp() - $place->history_from->getTimestamp()) / 86400))
            : ($place?->last_sync_at ? 1 : 0);
        $devices = $household->devices()->get(['id', 'name', 'external_id', 'type', 'state', 'online', 'created_at']);
        $doors = $devices->filter(fn ($d) => DeviceOverviewService::deviceKind($d->type) === 'door')->values();
        $firstDoorEvent = $household->events()->whereIn('event_type', [HouseholdEvent::DOOR_OPEN, HouseholdEvent::DOOR_CLOSED])->min('occurred_at');
        $doorSince = collect([$firstDoorEvent ? Carbon::parse($firstDoorEvent, 'UTC') : null, $doors->min('created_at')])->filter()->min();

        return [
            'linked' => (bool) $place,
            'last_sync_at' => $place?->last_sync_at?->toIso8601String(),
            'history_days_loaded' => $loaded,
            'history_days_target' => $target,
            'history_complete' => $place !== null && $place->last_sync_at !== null && $loaded >= $target,
            'devices' => $devices->count(),
            'door_sensors' => $doors->map(fn ($d) => [
                'name' => $d->name ?: $d->external_id,
                'open' => $d->state['open'] ?? null,
                'low_battery' => $d->state['low_battery'] ?? null,
                'online' => $d->online,
            ])->all(),
            'door_history_since' => $doorSince?->toIso8601String(),
            'rest_nights' => RestInsight::where('household_id', $household->id)->distinct()->count('day'),
            'events' => $household->events()->count(),
        ];
    }

    /**
     * Split [from, to] into windows of at most 7 days. One 7-day request is much faster than seven
     * one-day requests (Nami slows down with many parallel device-motion calls, and times out on 30 days).
     */
    private function dayWindows(int $from, int $to): array
    {
        $windows = [];
        for ($b = $to; $b > $from; $b -= self::MAX_WINDOW) {
            $windows[] = [max($from, $b - self::MAX_WINDOW), $b];
        }

        return $windows ?: [[$from, $to]];
    }

    private const MAX_WINDOW = 7 * 86400;

    /** The next older history days to load, and where history will reach after this sync. */
    private function historyWindows(int $historyFrom, int $now, int $days = self::HISTORY_DAYS_PER_SYNC): array
    {
        $target = $now - max(0, (int) config('nami.history_days', 30)) * 86400;
        if ($historyFrom <= $target || $days < 1) {
            return [[], $historyFrom];
        }
        // One window for all days of this step (at most 7 days per request).
        $a = max($target, $historyFrom - min($days, 7) * 86400);

        return [[[$a, $historyFrom]], $a];
    }

    /**
     * Automatic sync used on sign-in, page views and after linking. Skips households
     * without a Nami Place, data synced in the last $maxAge seconds, and households
     * another sync is already updating. Never throws: failures are logged and the
     * stored data stays as it was.
     *
     * @return array{synced: bool, new_events: int, last_sync_at: ?string, reason: string}
     */
    public function syncIfStale(Household $household, int $maxAge = self::AUTO_SYNC_AFTER_SECONDS, int $historyDays = self::HISTORY_DAYS_PER_SYNC): array
    {
        $place = $household->namiPlace()->first();
        $result = fn (bool $synced, int $new, string $reason) => [
            'synced' => $synced,
            'new_events' => $new,
            'last_sync_at' => $household->namiPlace()->value('last_sync_at')
                ? \Illuminate\Support\Carbon::parse($household->namiPlace()->value('last_sync_at'), 'UTC')->toIso8601String() : null,
            'reason' => $reason,
        ];
        if (! $place) {
            return $result(false, 0, 'not_linked');
        }
        if ($place->last_sync_at && $place->last_sync_at->gt(now()->subSeconds($maxAge))) {
            return $result(false, 0, 'fresh');
        }

        $lock = Cache::lock('nami-sync:'.$household->id, self::SYNC_LOCK_SECONDS);
        if (! $lock->get()) {
            return $result(false, 0, 'busy');
        }
        // Nami can be slow (a history week may take 30 s): allow more than PHP's default 30 s, and
        // free the lock even if PHP stops the request, so other pages are not told "busy" for minutes.
        @set_time_limit(self::SYNC_LOCK_SECONDS - 30);
        $released = false;
        register_shutdown_function(function () use ($lock, &$released): void {
            if (! $released) {
                $lock->release();
            }
        });
        try {
            $household->unsetRelation('namiPlace');
            $new = $this->sync($household, historyDays: $historyDays);

            return $result(true, $new, 'synced');
        } catch (\Throwable $e) {
            Log::warning('Automatic Nami sync failed', ['household_id' => $household->id, 'error' => $e->getMessage()]);

            return $result(false, 0, 'failed');
        } finally {
            $lock->release();
            $released = true;
        }
    }

    /**
     * Pull topology, device state and motion history from Nami.
     * $from/$to (unix seconds) allow a history backfill; by default it continues
     * from the last sync with a 15-minute overlap (duplicates are ignored).
     */
    public function sync(Household $household, ?int $from = null, ?int $to = null, int $historyDays = self::HISTORY_DAYS_PER_SYNC): int
    {
        $place = $household->namiPlace;
        if (! $place) {
            throw new RuntimeException('This household has no linked Nami Place.');
        }

        $this->refreshTokenIfDue($place);

        $accessToken = $place->access_token;
        $isBackfill = $from !== null;
        $now = now()->timestamp;
        $to ??= $now;

        // Topology (zones › rooms › devices) and sensitivity rarely change: reuse them for 10 minutes.
        $topologyKey = 'nami-topology:'.$place->id;
        $topology = $isBackfill ? null : Cache::get($topologyKey);
        if (! is_array($topology)) {
            $topology = $this->client->topology($accessToken);
            Cache::put($topologyKey, $topology, now()->addMinutes(10));
        }
        $deviceMap = $this->flattenDevices($topology);
        if ($deviceMap === []) {
            $deviceMap = $this->knownDevices($household, $topologyKey);
        }
        $sensingKey = 'nami-sensing:'.$place->id;
        $cachedSensing = Cache::get($sensingKey);

        $historyFrom = $place->history_from?->getTimestamp();
        $historyWindows = [];
        if ($isBackfill) {
            $windows = [[$from, $to]];
        } else {
            // Continue from the last sync (15 min overlap). After a long outage only the most recent
            // days are caught up here; the history fill below then walks back over the rest.
            // Nami can add intervals to its history hours after they happened (seen on 1 Dec 2026:
            // motion at 14:21 appeared only later), so every sync re-reads the last 48 hours.
            $from = min($place->last_sync_at?->copy()->subMinutes(15)->getTimestamp() ?? $now - 86400, $now - self::LATE_DATA_LOOKBACK);
            if ($from < $now - self::CATCH_UP_DAYS * 86400) {
                $from = $now - self::CATCH_UP_DAYS * 86400;
                $historyFrom = null;
            }
            $windows = $this->dayWindows($from, $now);
            [$historyWindows, $historyFrom] = $this->historyWindows($historyFrom ?? min(array_column($windows, 0)), $now, $historyDays);
            $windows = [...$windows, ...$historyWindows];
        }

        // Nami's own rest tracking: every 15 minutes, and together with backfill / history days.
        $rest = $this->restPlan($place, $topology, $deviceMap, $windows, $isBackfill || $historyWindows !== [], $now);

        // All Nami calls at once (place, sensitivity, device states, zone and device motion, rest).
        $data = $this->client->snapshot($accessToken, array_keys($deviceMap), $windows, ! is_array($cachedSensing), $rest);
        $placeData = $data['place'];
        $sensing = is_array($cachedSensing) ? $cachedSensing : $data['sensing'];
        if (! is_array($cachedSensing) && is_array($data['sensing'])) {
            Cache::put($sensingKey, $data['sensing'], now()->addMinutes(10));
        }
        $states = $data['states'];
        $motion = $data['motion'];
        $deviceMotion = $data['device_motion'];
        if ($data['device_motion_error'] !== null) {
            // WiDAR/PIR history is extra detail: keep the zone, door and state data from this sync.
            Log::warning('Nami device motion history unavailable', ['household_id' => $household->id, 'error' => $data['device_motion_error']]);
        }
        // A device Nami reports that the cached topology does not know yet: reload topology next time.
        foreach ($deviceMotion as $event) {
            if (! empty($event['device_id']) && ! isset($deviceMap[$event['device_id']])) {
                Cache::forget($topologyKey);
                break;
            }
        }
        $saved = 0;

        DB::transaction(function () use ($household, $place, $placeData, $sensing, $deviceMap, $states, $motion, $deviceMotion, $isBackfill, $historyFrom, $rest, $data, &$saved): void {
            if ($rest !== null && is_array($data['rest'] ?? null)) {
                $this->storeRest($household, $data['rest'], $rest['windows']);
            }

            $place->update([
                'name' => $placeData['name'] ?? $place->name,
                'time_zone' => $placeData['time_zone'] ?? $place->time_zone,
                'last_sync_at' => $isBackfill ? $place->last_sync_at : now(),
                'history_from' => $isBackfill || $historyFrom === null
                    ? $place->history_from
                    : \Illuminate\Support\Carbon::createFromTimestampUTC($historyFrom),
            ]);
            $household->update([
                'nami_zones' => $this->zoneSnapshot($placeData, $sensing),
                'nami_zones_synced_at' => now(),
            ]);

            foreach ($deviceMap as $externalId => $data) {
                $state = $states[$externalId] ?? [];
                $device = Device::firstOrNew(['household_id' => $household->id, 'external_id' => (string) $externalId]);
                $online = ! empty($state['success']) ? (bool) ($state['online'] ?? false) : null;
                $newState = $state['state'] ?? null;
                $before = $device->exists ? ['online' => $device->online, 'state' => $device->state] : null;
                $device->fill([
                    'name' => $data['name'] ?? null,
                    'type' => $data['type'] ?? null,
                    'zone_external_id' => isset($data['zone_id']) ? (string) $data['zone_id'] : null,
                    'zone_name' => $data['zone_name'] ?? null,
                    'room_name' => $data['room_name'] ?? null,
                    // Keep the last known state when Nami could not report it this time.
                    'online' => $online ?? $device->online,
                    'state' => $newState ?? $device->state,
                    // "Checked" only when Nami really reported this device, so stale data never looks fresh.
                    'state_checked_at' => ! empty($state['success']) ? now() : $device->state_checked_at,
                ])->save();
                if ($before !== null && ! empty($state['success'])) {
                    $this->recordStateChanges($device, $before, $online, $newState);
                }
            }

            foreach ([['zone-motion', $motion], ['device-motion', $deviceMotion]] as [$source, $events]) {
                foreach ($events as $event) {
                    if (! is_array($event) || empty($event['started_at'])) {
                        continue;
                    }
                    // Stable key: an ongoing interval is re-fetched later with an ended_at,
                    // so hashing the whole payload would store the same motion twice.
                    $externalId = (string) ($event['id'] ?? hash('sha256', implode('|', [
                        $event['device_id'] ?? '',
                        $event['zone_id'] ?? '',
                        $event['started_at'],
                    ])));
                    $device = ! empty($event['device_id'])
                        ? Device::where('household_id', $household->id)->where('external_id', (string) $event['device_id'])->first()
                        : null;
                    $record = HouseholdEvent::firstOrNew(
                        ['household_id' => $household->id, 'source' => $source, 'external_id' => $externalId],
                    );
                    $saved += (int) ! $record->exists;
                    // Both history endpoints return motion intervals. An interval Nami marks
                    // is_motion=false only reports sensing health, not movement.
                    $record->fill([
                        'device_id' => $device?->id,
                        'event_type' => ($event['is_motion'] ?? true) === false ? 'sensing_state' : HouseholdEvent::MOTION,
                        'occurred_at' => Carbon::parse($event['started_at'])->utc(),
                        'payload' => $event,
                    ])->save();
                }
            }

            $this->closeSupersededIntervals($household);
        });

        return $saved;
    }

    /**
     * An interval stored while Nami still marked it is_current is not fetched again once a
     * later sync window starts after it. Nami reports one interval after another per sensor,
     * so the next interval from the same zone or device marks where the stored one ended.
     */
    private function closeSupersededIntervals(Household $household): void
    {
        $open = HouseholdEvent::where('household_id', $household->id)
            ->whereIn('source', ['zone-motion', 'device-motion'])
            ->where('payload', 'like', '%"is_current":true%')
            ->get();

        foreach ($open as $event) {
            $payload = $event->payload;
            $next = HouseholdEvent::where('household_id', $household->id)
                ->where('source', $event->source)
                ->where('occurred_at', '>', $event->occurred_at)
                ->when(! empty($payload['device_id']),
                    fn ($q) => $q->where('device_id', $event->device_id),
                    fn ($q) => $q->where('payload', 'like', '%"zone_id":'.json_encode((string) ($payload['zone_id'] ?? '')).'%'))
                ->orderBy('occurred_at')
                ->first();
            if ($next && ($payload['ended_at'] ?? null) === null) {
                $payload['is_current'] = false;
                $payload['ended_at'] = $next->payload['started_at'] ?? $next->occurred_at->toIso8601String();
                $event->forceFill(['payload' => $payload])->save();
            }
        }
    }

    /**
     * Door and online/offline history: Nami keeps no history for these, so every change
     * seen between syncs is stored as an event (the webhook adds the changes in between).
     */
    private function recordStateChanges(Device $device, array $before, ?bool $online, ?array $state): void
    {
        $changes = [];
        if ($online !== null && $before['online'] !== null && $online !== $before['online']) {
            $changes[] = $online ? 'device_online' : 'device_offline';
        }
        $wasOpen = $before['state']['open'] ?? null;
        $isOpen = $state['open'] ?? null;
        if (is_bool($wasOpen) && is_bool($isOpen) && $wasOpen !== $isOpen) {
            $changes[] = $isOpen ? HouseholdEvent::DOOR_OPEN : HouseholdEvent::DOOR_CLOSED;
        }

        foreach ($changes as $type) {
            HouseholdEvent::create([
                'household_id' => $device->household_id,
                'device_id' => $device->id,
                'source' => 'state-change',
                'external_id' => $type.':'.$device->id.':'.now()->getTimestampMs(),
                'event_type' => $type,
                'occurred_at' => now(),
                'payload' => ['online' => $online, 'state' => $state, 'detected_by' => 'sync'],
            ]);
        }
    }

    /** Zone list for the dashboard: status, alert mode, rooms and sensitivity (1–12). */
    private function zoneSnapshot(array $placeData, ?array $sensing): array
    {
        $sensitivity = [];
        foreach (($sensing['zones'] ?? $sensing ?? []) as $key => $value) {
            if (is_array($value) && isset($value['sensitivity'])) {
                $sensitivity[(string) ($value['zone_id'] ?? $value['id'] ?? $key)] = (int) $value['sensitivity'];
            }
        }

        return collect($placeData['zones'] ?? [])->filter(fn ($z) => is_array($z) && isset($z['id']))->map(fn (array $z) => [
            'id' => (string) $z['id'],
            'name' => $z['name'] ?? 'Zone',
            'alert_mode' => $z['alert_mode'] ?? null,
            'is_motion' => $z['last_motion_status']['is_motion'] ?? null,
            'motion_since' => $z['last_motion_status']['started_at'] ?? null,
            'health' => $z['last_motion_status']['health'] ?? 'unknown',
            'sensitivity' => $sensitivity[(string) $z['id']] ?? null,
            'rooms' => collect($z['rooms'] ?? [])->map(fn ($r) => ['id' => (string) ($r['id'] ?? ''), 'name' => $r['name'] ?? 'Room', 'type' => $r['type'] ?? null])->values()->all(),
        ])->values()->all();
    }

    /**
     * Nami sometimes returns a topology without devices. Door and online history depends on
     * reading every device's state each sync, so keep reading the devices this household
     * already has (with their saved zone and room) instead of silently skipping them.
     * The empty topology is not cached, so the next sync asks Nami again.
     *
     * @return array<string, array{id: string, name: ?string, type: ?string, zone_id: ?string, zone_name: ?string, room_name: ?string}>
     */
    private function knownDevices(Household $household, string $topologyKey): array
    {
        $devices = $household->devices()->get();
        if ($devices->isEmpty()) {
            return [];
        }
        Cache::forget($topologyKey);
        Log::warning('Nami topology returned no devices; reading the known devices instead', [
            'household_id' => $household->id,
            'known_devices' => $devices->count(),
        ]);

        return $devices->mapWithKeys(fn (Device $device): array => [(string) $device->external_id => [
            'id' => (string) $device->external_id,
            'name' => $device->name,
            'type' => $device->type,
            'zone_id' => $device->zone_external_id,
            'zone_name' => $device->zone_name,
            'room_name' => $device->room_name,
        ]])->all();
    }

    private function flattenDevices(array $topology): array
    {
        $result = [];
        foreach ($topology['zones'] ?? [] as $zone) {
            foreach ($zone['devices'] ?? [] as $device) {
                if (! empty($device['id'])) {
                    $result[(string) $device['id']] = $device + ['zone_id' => $zone['id'] ?? null, 'zone_name' => $zone['name'] ?? null, 'room_name' => null];
                }
            }
            foreach ($zone['rooms'] ?? [] as $room) {
                foreach ($room['devices'] ?? [] as $device) {
                    if (! empty($device['id'])) {
                        $result[(string) $device['id']] = $device + [
                            'zone_id' => $zone['id'] ?? null,
                            'zone_name' => $zone['name'] ?? null,
                            'room_name' => $room['name'] ?? null,
                        ];
                    }
                }
            }
        }

        return $result;
    }
}
