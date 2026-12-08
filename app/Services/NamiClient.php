<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class NamiClient
{
    public function linkPlace(string $placeId): array
    {
        $response = $this->request()
            ->withToken($this->serviceToken())
            ->get($this->apiUrl('/commissioningv1/places/'.rawurlencode($placeId)))
            ->throw()
            ->json();

        if (! is_array($response) || empty($response['access_token'])) {
            throw new RuntimeException('Nami did not return a Place access token.');
        }

        return $response;
    }

    /**
     * Create a new Place owned by this LIVERN client. Nami answers with the Place's access token.
     *
     * @param  array{place_name: string, zone_name: string, room_name: string, time_zone: string}  $place
     * @return array{access_token: string, expires_in?: int, refresh_token?: string, place_id?: int|string, id?: int|string}
     */
    public function createPlace(array $place): array
    {
        $response = $this->request()
            ->withToken($this->serviceToken())
            ->post($this->apiUrl('/commissioningv1/places'), $place)
            ->throw()
            ->json();

        if (! is_array($response) || empty($response['access_token'])) {
            throw new RuntimeException('Nami did not return an access token for the new Place.');
        }

        return $response;
    }

    /**
     * Setup App profiles and allowed return links. They rarely change, so they are kept for an hour.
     *
     * @return array{profiles?: list<array{id: string, name?: string}>, redirect_uris?: list<string>}
     */
    public function commissioningConfig(): array
    {
        return Cache::remember('nami.commissioning_config', now()->addHour(), fn (): array => (array) $this->request()
            ->withToken($this->serviceToken())
            ->get($this->apiUrl('/commissioningv1/config'))
            ->throw()
            ->json());
    }

    /**
     * A short-lived (about 5 minutes) code and link that opens the Nami Setup App to pair devices with the Place.
     *
     * @return array{code?: string, setup_app_url?: string, url?: string, expires_in?: int}
     */
    public function sessionCode(string $accessToken, string $profileId, string $redirectUri): array
    {
        return (array) $this->placeRequest($accessToken)
            ->post($this->apiUrl('/commissioningv1/session-codes'), ['profile_id' => $profileId, 'redirect_uri' => $redirectUri])
            ->throw()
            ->json();
    }

    public function place(string $accessToken): array
    {
        return $this->placeRequest($accessToken)->get($this->apiUrl('/v1/place'))->throw()->json();
    }

    /** Sensitivity per zone. Returns null when the endpoint is unavailable for this client. */
    public function sensingConfiguration(string $accessToken): ?array
    {
        try {
            $response = $this->placeRequest($accessToken)->get($this->apiUrl('/v1/sensing-configuration'));

            return $response->successful() && is_array($response->json()) ? $response->json() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function topology(string $accessToken): array
    {
        return $this->placeRequest($accessToken)->get($this->apiUrl('/v1/topology'))->throw()->json();
    }

    public function deviceStates(string $accessToken, array $ids): array
    {
        $result = [];
        foreach (array_chunk($ids, 25) as $chunk) {
            $response = $this->placeRequest($accessToken)
                ->get($this->apiUrl('/v1/devices?'.implode('&', array_map(
                    fn (string $id): string => 'id='.rawurlencode($id),
                    $chunk,
                ))))
                ->throw()
                ->json();
            $result = array_replace($result, $response['devices'] ?? []);
        }

        return $result;
    }

    /** Nami rejects /v1/device-motion-events windows shorter than 24 h (param_out_of_range). */
    public const DEVICE_MOTION_MIN_WINDOW = 86400;

    public function motionEvents(string $accessToken, string $path, int $from, int $to): array
    {
        if (str_contains($path, 'device-motion-events') && $to - $from < self::DEVICE_MOTION_MIN_WINDOW) {
            $from = $to - self::DEVICE_MOTION_MIN_WINDOW; // duplicates are ignored by the stable event keys
        }

        $events = [];
        $url = $this->apiUrl($path);
        $query = ['from' => $from, 'to' => $to];
        $pages = 0;

        while ($url && $pages < 20) {
            $response = $this->placeRequest($accessToken)->get($url, $query)->throw()->json();
            $events = array_merge($events, $response['events'] ?? []);
            $url = ! empty($response['next_page_cursor'])
                ? $this->apiUrl($path).'?cursor='.rawurlencode($response['next_page_cursor'])
                : null;
            $query = [];
            $pages++;
        }

        if ($url) {
            throw new RuntimeException('Nami event history exceeded the sync page limit; retry with a shorter range.');
        }

        return $events;
    }

    /**
     * Everything one sync needs, fetched at the same time instead of one call after another.
     *
     * @param  list<string>  $deviceIds
     * @param  list<array{0:int,1:int}>  $windows  motion history windows (unix seconds)
     * @param  ?array{from_date: string, to_date?: string, windows: list<array{0:int,1:int}>, algorithms: list<string>}  $rest  Nami rest tracking to load as well
     * @return array{place: array, sensing: ?array, states: array, states_ok: bool, motion: array, device_motion: array, device_motion_error: ?string, rest: ?array{insights: array, events: array}}
     */
    public function snapshot(string $accessToken, array $deviceIds, array $windows, bool $withSensing, ?array $rest = null): array
    {
        $requests = ['place' => '/v1/place'];
        if ($withSensing) {
            $requests['sensing'] = '/v1/sensing-configuration';
        }
        foreach (array_chunk($deviceIds, 25) as $i => $chunk) {
            $requests["devices:{$i}"] = '/v1/devices?'.implode('&', array_map(fn ($id) => 'id='.rawurlencode((string) $id), $chunk));
        }
        foreach ($windows as $i => [$from, $to]) {
            $requests["motion:{$i}"] = '/v1/motion-events?'.http_build_query(['from' => $from, 'to' => $to]);
            $requests["dmotion:{$i}"] = '/v1/device-motion-events?'.http_build_query(['from' => min($from, $to - self::DEVICE_MOTION_MIN_WINDOW), 'to' => $to]);
        }

        foreach ($rest['algorithms'] ?? [] as $alg) {
            // Rest insights: one per night, at most 30 days back. Rest events: windows of up to 3 days.
            $requests["rinsights:{$alg}"] = '/v1/rest-insights?'.http_build_query(['algorithm' => $alg, 'from' => $rest['from_date'], 'to' => $rest['to_date'] ?? gmdate('Y-m-d', time() + 86400)]);
            foreach ($rest['windows'] as $i => [$from, $to]) {
                $requests["revents:{$alg}:{$i}"] = '/v1/rest-events?'.http_build_query(['algorithm' => $alg, 'from' => $from, 'to' => $to]);
            }
        }

        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn (string $key) => $pool->as($key)->acceptJson()->timeout(30)->withToken($accessToken)->get($this->apiUrl($requests[$key])),
            array_keys($requests),
        ));
        $json = function (string $key, bool $required) use ($responses): ?array {
            $response = $responses[$key] ?? null;
            if ($response instanceof Response && $response->successful() && is_array($response->json())) {
                return $response->json();
            }
            if ($required) {
                throw new RuntimeException("Nami {$key} request failed: ".($response instanceof \Throwable
                    ? $response->getMessage() : 'HTTP '.($response?->status() ?? 'none')));
            }

            return null;
        };

        $states = [];
        $statesOk = true;
        foreach (array_keys($requests) as $key) {
            if (str_starts_with($key, 'devices:')) {
                $page = $json($key, false);
                $statesOk = $statesOk && $page !== null;
                $states = array_replace($states, $page['devices'] ?? []);
            }
        }

        $motion = [];
        $deviceMotion = [];
        $deviceMotionError = null;
        foreach ($windows as $i => [$from, $to]) {
            $motion = [...$motion, ...$this->allPages($accessToken, '/v1/motion-events', $json("motion:{$i}", true), $from)];
            try {
                $deviceMotion = [...$deviceMotion, ...$this->allPages($accessToken, '/v1/device-motion-events', $json("dmotion:{$i}", true), $from)];
            } catch (\Throwable $e) {
                $deviceMotionError = $e->getMessage();
            }
        }

        return [
            'place' => $json('place', true),
            'sensing' => $withSensing ? $json('sensing', false) : null,
            'states' => $states,
            'states_ok' => $statesOk,
            'motion' => $motion,
            'device_motion' => $deviceMotion,
            'device_motion_error' => $deviceMotionError,
            'rest' => $rest === null ? null : $this->restResults($accessToken, $rest, $json),
        ];
    }

    /** Rest insights and rest events from the pooled first pages (failures leave them out). */
    private function restResults(string $accessToken, array $rest, \Closure $json): array
    {
        $insights = [];
        $events = [];
        $loaded = [];
        foreach ($rest['algorithms'] as $alg) {
            try {
                $first = $json("rinsights:{$alg}", true);
                $insights = [...$insights, ...$this->cursorPages($accessToken, '/v1/rest-insights', $first, 'rest_insights')];
                foreach ($rest['windows'] as $i => $window) {
                    $events = [...$events, ...$this->cursorPages($accessToken, '/v1/rest-events', $json("revents:{$alg}:{$i}", true), 'events')];
                }
                $loaded[] = $alg;
            } catch (\Throwable $e) {
                Log::info('Nami rest tracking unavailable', ['algorithm' => $alg, 'error' => $e->getMessage()]);
            }
        }

        // 'loaded': algorithms whose insights and events all arrived (only those may replace stored data).
        return ['insights' => $insights, 'events' => $events, 'loaded' => $loaded];
    }

    private function cursorPages(string $accessToken, string $path, array $first, string $key): array
    {
        $items = $first[$key] ?? [];
        $cursor = $first['next_page_cursor'] ?? null;
        for ($pages = 1; $cursor && $pages < 20; $pages++) {
            $page = $this->placeRequest($accessToken)->get($this->apiUrl($path), ['cursor' => $cursor])->throw()->json();
            $items = [...$items, ...($page[$key] ?? [])];
            $cursor = $page['next_page_cursor'] ?? null;
        }

        return $items;
    }

    /**
     * Follow next_page_cursor after a first page. Nami lists newest first, so paging stops
     * once a page reaches intervals that ended before $from.
     */
    private function allPages(string $accessToken, string $path, array $first, int $from): array
    {
        $events = $first['events'] ?? [];
        $cursor = $first['next_page_cursor'] ?? null;
        $pages = 1;
        while ($cursor && $pages < 100 && ! $this->reachedOlderThan($events, $from)) {
            $page = $this->placeRequest($accessToken)->get($this->apiUrl($path), ['cursor' => $cursor])->throw()->json();
            $events = [...$events, ...($page['events'] ?? [])];
            $cursor = $page['next_page_cursor'] ?? null;
            $pages++;
        }
        if ($cursor && ! $this->reachedOlderThan($events, $from)) {
            throw new RuntimeException('Nami event history exceeded the sync page limit; retry with a shorter range.');
        }

        return $events;
    }

    private function reachedOlderThan(array $events, int $from): bool
    {
        $last = end($events);
        if (! is_array($last)) {
            return false;
        }
        $end = $last['ended_at'] ?? $last['started_at'] ?? null;

        return is_string($end) && strtotime($end) !== false && strtotime($end) < $from;
    }

    private function serviceToken(): string
    {
        $cached = Cache::get('nami.service_token');
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $clientId = config('nami.client_id');
        $clientSecret = config('nami.client_secret');
        if (! $clientId || ! $clientSecret) {
            throw new RuntimeException('Nami API credentials are not configured on the server.');
        }

        $response = $this->request()->asForm()->post(
            rtrim(config('nami.oauth_url'), '/').'/oauth/token',
            [
                'grant_type' => 'client_credentials',
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
            ],
        )->throw()->json();

        if (! is_array($response) || empty($response['access_token'])) {
            throw new RuntimeException('Nami did not return a service access token.');
        }

        $expiresIn = max(120, (int) ($response['expires_in'] ?? 3600));
        Cache::put('nami.service_token', $response['access_token'], now()->addSeconds($expiresIn - 60));

        return $response['access_token'];
    }

    private function placeRequest(string $accessToken): PendingRequest
    {
        return $this->request()->withToken($accessToken);
    }

    private function request(): PendingRequest
    {
        return Http::acceptJson()->timeout(20);
    }

    private function apiUrl(string $path): string
    {
        return rtrim(config('nami.api_url'), '/').'/'.ltrim($path, '/');
    }
}
