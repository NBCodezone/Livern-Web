<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\NamiPlace;
use App\Services\NamiIntegrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NamiSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_stores_motion_intervals_as_motion_without_duplicates(): void
    {
        $household = Household::create(['name' => 'Sync home', 'time_zone' => 'Europe/Oslo']);
        NamiPlace::create([
            'household_id' => $household->id,
            'place_id' => 'p1',
            'access_token' => 'place-token',
            'token_expires_at' => now()->addDay(),
        ]);
        $started = now()->subHour()->toIso8601String();
        $ended = false;

        Http::fake(function ($request) use ($started, &$ended) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            return match ($path) {
                '/v1/place' => Http::response(['name' => 'Test Place', 'time_zone' => 'Europe/Oslo']),
                '/v1/topology' => Http::response(['zones' => [['name' => 'Home', 'rooms' => [['name' => 'Living', 'devices' => [['id' => 'd1', 'name' => 'Radar', 'type' => 'WiDAR']]]]]]]),
                '/v1/devices' => Http::response(['devices' => ['d1' => ['success' => true, 'online' => true, 'state' => []]]]),
                '/v1/motion-events' => Http::response(['events' => []]),
                '/v1/device-motion-events' => Http::response(['events' => [
                    // Interval without is_motion; second sync returns it with ended_at.
                    array_filter(['device_id' => 'd1', 'started_at' => $started, 'ended_at' => $ended ? now()->toIso8601String() : null]),
                ]]),
            };
        });

        $service = app(NamiIntegrationService::class);
        $this->assertSame(1, $service->sync($household->fresh()));
        $ended = true;
        $this->assertSame(0, $service->sync($household->fresh()));

        $this->assertDatabaseCount('household_events', 1);
        $event = $household->events()->first();
        $this->assertSame('motion', $event->event_type);
        $this->assertArrayHasKey('ended_at', $event->payload);
        $this->assertNotNull($event->device_id);
    }
}
