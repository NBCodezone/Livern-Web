<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\HouseholdEvent;
use App\Models\NamiPlace;
use App\Models\User;
use App\Services\DeviceOverviewService;
use App\Services\NamiIntegrationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeviceOverviewTest extends TestCase
{
    use RefreshDatabase;

    private Household $household;

    protected function setUp(): void
    {
        parent::setUp();
        $this->household = Household::create(['name' => 'Overview home', 'time_zone' => 'Europe/Oslo']);
        $this->household->update(['nami_zones' => [[
            'id' => 'z1', 'name' => 'Ground Floor', 'alert_mode' => 'aware', 'is_motion' => true, 'motion_since' => null,
            'health' => 'healthy', 'sensitivity' => 7, 'rooms' => [['id' => 'r1', 'name' => 'Kitchen', 'type' => 'kitchen']],
        ]]]);
    }

    public function test_timeline_builds_motion_door_and_offline_intervals(): void
    {
        $now = Carbon::parse('2026-11-30 12:00:00', 'UTC');
        $door = $this->device('door-1', 'Front door', 'ContactSwitch', ['open' => true], true, $now->copy()->subDays(3));
        $plug = $this->device('plug-1', 'Sofa plug', 'Outlet', ['on' => true], false, $now->copy()->subDays(3));

        $this->event(null, HouseholdEvent::MOTION, $now->copy()->subHours(3), ['zone_id' => 'z1', 'ended_at' => $now->copy()->subHours(3)->addMinutes(30)->toIso8601String()]);
        $this->event($door, HouseholdEvent::DOOR_OPEN, $now->copy()->subHours(5));
        $this->event($door, HouseholdEvent::DOOR_CLOSED, $now->copy()->subHours(5)->addMinutes(10));
        $this->event($door, HouseholdEvent::DOOR_OPEN, $now->copy()->subMinutes(30)); // still open
        $this->event($plug, 'device_offline', $now->copy()->subHours(2));

        $timeline = app(DeviceOverviewService::class)->timeline($this->household, '24h', $now);
        $lanes = collect($timeline['groups'][0]['lanes'])->keyBy('name');

        $zone = $lanes['Zone motion'];
        $this->assertCount(1, $zone['marks']);
        $this->assertEqualsWithDelta(87.5, $zone['marks'][0]['left'], 0.01); // 21h of 24h
        $this->assertStringStartsWith('1 motion(s) · 30 min', $zone['summary']);

        $doorLane = $lanes['Front door'];
        $open = collect($doorLane['marks'])->where('kind', 'open')->values();
        $this->assertCount(2, $open);
        $this->assertSame('2 open(s) · open 40 min · now open', $doorLane['summary']);
        $this->assertSame('OPEN', $doorLane['alert']);

        $plugLane = $lanes['Sofa plug'];
        $offline = collect($plugLane['marks'])->where('kind', 'offline')->values();
        $this->assertCount(1, $offline);
        $this->assertEqualsWithDelta(100, $offline[0]['left'] + $offline[0]['width'], 0.01); // offline until now
        $this->assertSame('OFFLINE', $plugLane['alert']);

        $this->assertSame('now', last($timeline['ticks'])['label']);
    }

    public function test_doors_list_reports_state_and_last_change(): void
    {
        $door = $this->device('door-1', 'Back door', 'surf.nami.device.types.ContactSwitch', ['open' => false, 'low_battery' => true], true);
        $this->device('pir-1', 'Hallway', 'PassiveInfraRedSensor', ['low_battery' => false], true);
        $this->event($door, HouseholdEvent::DOOR_CLOSED, now()->subMinutes(5));

        $data = app(DeviceOverviewService::class)->doors($this->household);
        $this->assertCount(1, $data['doors']);
        $this->assertSame(false, $data['doors'][0]['open']);
        $this->assertSame(true, $data['doors'][0]['low_battery']);
        $this->assertNotNull($data['doors'][0]['changed_at']);
        $this->assertSame('Hallway', $data['others'][0]['name']);
    }

    public function test_household_page_and_api_show_the_overview_only_to_members(): void
    {
        $member = User::factory()->create();
        $stranger = User::factory()->create();
        $this->household->users()->attach($member, ['role' => 'viewer']);
        $this->device('door-1', 'Front door', 'ContactSwitch', ['open' => true], true);

        $this->actingAs($member)->get(route('households.show', [$this->household, 'range' => '7d']))
            ->assertOk()
            ->assertSee('Zones: live motion and health')
            ->assertSee('Activity timeline')
            ->assertSee('Doors &amp; devices', false)
            ->assertSee('7 / 12');

        Sanctum::actingAs($member);
        $this->getJson("/api/v1/households/{$this->household->id}/timeline?range=6h")
            ->assertOk()->assertJsonPath('range', '6h')->assertJsonPath('groups.0.name', 'Ground Floor');
        $this->getJson("/api/v1/households/{$this->household->id}/timeline?range=1y")->assertStatus(422);
        $this->getJson("/api/v1/households/{$this->household->id}")
            ->assertOk()->assertJsonPath('zones.0.sensitivity', 7)->assertJsonPath('doors.0.open', true);

        Sanctum::actingAs($stranger);
        $this->getJson("/api/v1/households/{$this->household->id}/timeline")->assertNotFound();
    }

    public function test_sync_saves_zones_sensitivity_and_records_door_and_online_changes(): void
    {
        NamiPlace::create([
            'household_id' => $this->household->id, 'place_id' => 'p1',
            'access_token' => 'place-token', 'token_expires_at' => now()->addDay(),
        ]);
        $doorState = ['success' => true, 'online' => true, 'state' => ['open' => false]];
        Http::fake(function ($request) use (&$doorState) {
            return match (parse_url($request->url(), PHP_URL_PATH)) {
                '/v1/place' => Http::response(['name' => 'P', 'zones' => [[
                    'id' => 'z9', 'name' => 'Ground', 'alert_mode' => 'aware',
                    'last_motion_status' => ['is_motion' => false, 'started_at' => '2026-11-30T10:00:00Z', 'health' => 'degraded'],
                    'rooms' => [['id' => 'r', 'name' => 'Hall', 'type' => 'hallway']],
                ]]]),
                '/v1/sensing-configuration' => Http::response(['z9' => ['sensitivity' => 9]]),
                '/v1/topology' => Http::response(['zones' => [['id' => 'z9', 'name' => 'Ground', 'rooms' => [['name' => 'Hall', 'devices' => [['id' => 'c1', 'name' => 'Door', 'type' => 'ContactSwitch']]]]]]]),
                '/v1/devices' => Http::response(['devices' => ['c1' => $doorState]]),
                default => Http::response(['events' => []]),
            };
        });

        $service = app(NamiIntegrationService::class);
        $service->sync($this->household->fresh());
        $household = $this->household->fresh();
        $this->assertSame('z9', $household->nami_zones[0]['id']);
        $this->assertSame(9, $household->nami_zones[0]['sensitivity']);
        $this->assertSame('degraded', $household->nami_zones[0]['health']);
        $this->assertSame('z9', $household->devices()->first()->zone_external_id);
        $this->assertSame(0, $household->events()->count()); // first sight: nothing to compare yet

        $doorState = ['success' => true, 'online' => false, 'state' => ['open' => true]];
        $service->sync($household->fresh());
        $types = $household->events()->pluck('event_type')->sort()->values()->all();
        $this->assertSame(['device_offline', 'door_open'], $types);

        // Nami cannot reach the device: keep the last known state, record nothing.
        $doorState = ['success' => false];
        $service->sync($household->fresh());
        $this->assertSame(2, $household->events()->count());
        $this->assertTrue($household->devices()->first()->state['open']);
    }

    public function test_sync_keeps_reading_known_doors_when_topology_returns_no_devices(): void
    {
        NamiPlace::create([
            'household_id' => $this->household->id, 'place_id' => 'p1',
            'access_token' => 'place-token', 'token_expires_at' => now()->addDay(),
        ]);
        $checkedAt = now()->subHours(5)->startOfSecond();
        $door = $this->device('c1', 'Front door', 'ContactSwitch', ['open' => false], true);
        $door->forceFill(['state_checked_at' => $checkedAt])->save();
        $doorState = ['success' => true, 'online' => true, 'state' => ['open' => true]];
        Http::fake(function ($request) use (&$doorState) {
            return match (parse_url($request->url(), PHP_URL_PATH)) {
                '/v1/place' => Http::response(['name' => 'P', 'zones' => []]),
                '/v1/topology' => Http::response(['zones' => [['id' => 'z1', 'name' => 'Ground Floor', 'devices' => [], 'rooms' => []]]]),
                '/v1/devices' => Http::response(['devices' => ['c1' => $doorState]]),
                default => Http::response(['events' => []]),
            };
        });

        $service = app(NamiIntegrationService::class);
        $service->sync($this->household->fresh());

        $door->refresh();
        $this->assertTrue($door->state['open']);
        $this->assertTrue($door->state_checked_at->isAfter($checkedAt));
        $this->assertSame(['door_open'], $this->household->events()->pluck('event_type')->all());

        // Nami cannot reach the door: the last check time stays, so the app does not show stale data as fresh.
        $lastChecked = $door->state_checked_at;
        $this->travel(10)->minutes();
        $doorState = ['success' => false];
        $service->sync($this->household->fresh());
        $this->assertTrue($door->fresh()->state_checked_at->equalTo($lastChecked));
    }

    public function test_demo_command_fills_every_section(): void
    {
        $user = User::factory()->create();
        $this->household->users()->attach($user, ['role' => 'admin']);

        $this->artisan('app:demo-events', ['email' => $user->email])->assertSuccessful();
        $timeline = app(DeviceOverviewService::class)->timeline($this->household->fresh());

        $this->assertSame(['Ground Floor', 'First Floor', 'Annex'], array_column($timeline['groups'], 'name'));
        $this->assertCount(3, app(DeviceOverviewService::class)->doors($this->household)['doors']); // front, back, bedroom window
    }

    private function device(string $id, string $name, string $type, array $state, ?bool $online, ?Carbon $created = null)
    {
        $device = $this->household->devices()->create([
            'external_id' => $id, 'name' => $name, 'type' => $type, 'zone_external_id' => 'z1',
            'zone_name' => 'Ground Floor', 'online' => $online, 'state' => $state,
        ]);
        if ($created) {
            $device->forceFill(['created_at' => $created])->save();
        }

        return $device;
    }

    private function event($device, string $type, Carbon $at, array $payload = []): void
    {
        $this->household->events()->create([
            'device_id' => $device?->id, 'source' => 'test', 'external_id' => uniqid('', true),
            'event_type' => $type, 'occurred_at' => $at, 'payload' => $payload,
        ]);
    }
}
