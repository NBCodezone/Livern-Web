<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Household;
use App\Models\HouseholdEvent;
use App\Models\NamiPlace;
use App\Models\User;
use App\Services\InsightsService;
use App\Services\NamiClient;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InsightsTest extends TestCase
{
    use RefreshDatabase;

    private const ZONE = 'zone-1';

    private User $user;

    private Household $household;

    private Device $pir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->household = Household::create([
            'name' => 'Test home', 'time_zone' => 'Europe/Oslo',
            'nami_zones' => [['id' => self::ZONE, 'name' => 'Ground Floor', 'alert_mode' => null, 'is_motion' => false,
                'motion_since' => null, 'health' => 'healthy', 'sensitivity' => 6, 'rooms' => []]],
        ]);
        $this->household->users()->attach($this->user, ['role' => 'admin']);
        $this->pir = Device::create(['household_id' => $this->household->id, 'external_id' => 'pir-1', 'name' => 'PIR',
            'type' => 'surf.nami.device.types.PassiveInfraRedSensor', 'zone_external_id' => self::ZONE, 'zone_name' => 'Ground Floor']);
        Device::create(['household_id' => $this->household->id, 'external_id' => 'door-1', 'name' => 'Front door',
            'type' => 'surf.nami.device.types.ContactSwitch', 'zone_external_id' => self::ZONE, 'zone_name' => 'Ground Floor', 'state' => ['open' => false]]);
    }

    /** Store a Nami interval in Oslo local time ("2026-11-30 08:34"). */
    private function interval(string $from, string $to, bool $motion = true, ?Device $device = null, string $source = 'zone-motion'): HouseholdEvent
    {
        $a = Carbon::parse($from, 'Europe/Oslo')->utc();
        $b = Carbon::parse($to, 'Europe/Oslo')->utc();

        return HouseholdEvent::create([
            'household_id' => $this->household->id,
            'device_id' => $device?->id,
            'source' => $device ? 'device-motion' : $source,
            'external_id' => uniqid('', true),
            'event_type' => $motion ? 'motion' : 'sensing_state',
            'occurred_at' => $a,
            'payload' => array_filter([
                'zone_id' => $device ? null : self::ZONE, 'device_id' => $device?->external_id,
                'is_motion' => $motion, 'health' => 'healthy', 'is_current' => false,
                'started_at' => $a->toIso8601String(), 'ended_at' => $b->toIso8601String(),
            ], fn ($v) => $v !== null),
        ]);
    }

    /** A typical night: evening activity, bed 23:28, one short wake at 05:00, up at 08:34. */
    private function seedNight(): void
    {
        $this->interval('2026-11-29 18:00', '2026-11-29 22:00', false);
        $this->interval('2026-11-29 22:00', '2026-11-29 22:20');
        $this->interval('2026-11-29 22:20', '2026-11-29 23:10', false);
        $this->interval('2026-11-29 23:10', '2026-11-29 23:28');
        $this->interval('2026-11-29 23:28', '2026-11-30 05:00', false);
        $this->interval('2026-11-30 05:00', '2026-11-30 05:05');           // interruption
        $this->interval('2026-11-30 05:05', '2026-11-30 08:34', false);
        $this->interval('2026-11-30 08:34', '2026-11-30 09:00');           // up
        $this->interval('2026-11-30 09:00', '2026-11-30 12:00', false);
        $this->interval('2026-11-30 10:00', '2026-11-30 10:20', true, $this->pir); // PIR only, not zone
    }

    private function service(): InsightsService
    {
        return app(InsightsService::class);
    }

    public function test_rest_finds_bed_time_out_of_bed_and_interruptions(): void
    {
        $this->seedNight();
        $now = Carbon::parse('2026-11-30 20:00', 'Europe/Oslo');
        $rest = $this->service()->rest($this->household, CarbonImmutable::parse('2026-11-30', 'Europe/Oslo'), $now->getTimestamp());

        $this->assertSame('ok', $rest['status']);
        $this->assertSame('23:28', $rest['bed_time']);
        $this->assertSame('08:34', $rest['out_of_bed_time']);
        $this->assertSame(1, $rest['interruptions']);
        $this->assertSame((5 * 60 + 32 + 3 * 60 + 29) * 60, $rest['total_seconds']); // 23:28–05:00 + 05:05–08:34
        $this->assertSame('9 hr 1 min', $rest['total']);
        $this->assertFalse($rest['in_progress']);
    }

    public function test_day_activity_counts_zone_motion_and_shows_sensor_lanes(): void
    {
        $this->seedNight();
        $now = Carbon::parse('2026-11-30 20:00', 'Europe/Oslo');
        $day = $this->service()->day($this->household, CarbonImmutable::parse('2026-11-30', 'Europe/Oslo'), $now);

        $this->assertSame((5 + 26) * 60, $day['activity']['total_seconds']); // zone: 05:00–05:05 + 08:34–09:00
        $this->assertSame(['zone', 'motion', 'door'], array_column($day['lanes'], 'kind'));
        $pirMotion = collect($day['lanes'][1]['segments'])->where('kind', 'motion');
        $this->assertCount(1, $pirMotion);
        $this->assertSame('10:00:00 – 10:20:00', $pirMotion->first()['range']);
        $this->assertSame('No motion', collect($day['lanes'][0]['segments'])->firstWhere('kind', 'still')['label']);
        $this->assertSame('2026-11-29', $day['previous']);
    }

    public function test_door_openings_are_counted_for_the_day(): void
    {
        $door = Device::where('external_id', 'door-1')->first();
        foreach (['07:00', '12:00', '18:30'] as $t) {
            $at = Carbon::parse("2026-11-30 {$t}", 'Europe/Oslo')->utc();
            HouseholdEvent::create(['household_id' => $this->household->id, 'device_id' => $door->id, 'source' => 'state-change',
                'external_id' => uniqid('', true), 'event_type' => 'door_open', 'occurred_at' => $at, 'payload' => ['open' => true]]);
            HouseholdEvent::create(['household_id' => $this->household->id, 'device_id' => $door->id, 'source' => 'state-change',
                'external_id' => uniqid('', true), 'event_type' => 'door_closed', 'occurred_at' => $at->copy()->addMinutes(2), 'payload' => ['open' => false]]);
        }
        $day = $this->service()->day($this->household, CarbonImmutable::parse('2026-11-30', 'Europe/Oslo'), Carbon::parse('2026-12-01 10:00', 'Europe/Oslo'));

        $this->assertSame(3, $day['activity']['door_openings']);
        $this->assertCount(3, collect($day['lanes'][2]['segments'])->where('kind', 'open'));
    }

    private function doorEvent(Device $door, string $type, string $at, string $source = 'state-change'): void
    {
        HouseholdEvent::create(['household_id' => $this->household->id, 'device_id' => $door->id, 'source' => $source,
            'external_id' => uniqid('', true), 'event_type' => $type, 'occurred_at' => Carbon::parse($at, 'Europe/Oslo')->utc(),
            'payload' => ['open' => $type === 'door_open']]);
    }

    public function test_door_history_lists_each_opening_of_the_day(): void
    {
        $door = Device::where('external_id', 'door-1')->first();
        $this->doorEvent($door, 'door_open', '2026-11-29 23:50');           // crosses midnight
        $this->doorEvent($door, 'door_closed', '2026-11-30 00:10');
        $this->doorEvent($door, 'door_open', '2026-11-30 07:00', 'nami-push');
        $this->doorEvent($door, 'door_open', '2026-11-30 07:00:40');        // same change seen again by the sync
        $this->doorEvent($door, 'door_closed', '2026-11-30 07:03', 'nami-push');
        $this->doorEvent($door, 'door_open', '2026-12-01 09:00');           // another day: not listed

        $day = $this->service()->day($this->household, CarbonImmutable::parse('2026-11-30', 'Europe/Oslo'), Carbon::parse('2026-12-01 10:00', 'Europe/Oslo'));
        $history = $day['door_history'];

        $this->assertCount(2, $history);
        $this->assertSame(['Front door', 'Sun 29 Nov 23:50:00', '00:10:00', '20 min', 'sync'],
            [$history[0]['door'], $history[0]['opened'], $history[0]['closed'], $history[0]['duration'], $history[0]['recorded_by']]);
        $this->assertSame(['07:00:00', '07:03:00', 180, 'webhook'],
            [$history[1]['opened'], $history[1]['closed'], $history[1]['duration_seconds'], $history[1]['recorded_by']]);
        $this->assertNotNull($day['door_history_since']);
    }

    public function test_door_history_shows_a_door_that_is_still_open(): void
    {
        $door = Device::where('external_id', 'door-1')->first();
        $door->update(['state' => ['open' => true]]);
        $this->doorEvent($door, 'door_open', '2026-11-30 09:15');

        $history = $this->service()->day($this->household, CarbonImmutable::parse('2026-11-30', 'Europe/Oslo'), Carbon::parse('2026-11-30 10:00', 'Europe/Oslo'))['door_history'];

        $this->assertCount(1, $history);
        $this->assertTrue($history[0]['open_now']);
        $this->assertNull($history[0]['closed']);

        $this->actingAs($this->user)->get(route('households.show', ['household' => $this->household, 'date' => '2026-11-30']))
            ->assertOk()->assertSee('Door history')->assertSee('09:15:00')->assertSee('Still open');
    }

    public function test_empty_home_is_not_reported_as_a_long_rest(): void
    {
        $this->interval('2026-11-30 17:00', '2026-11-30 18:44');
        $this->interval('2026-11-30 18:44', '2026-12-01 20:00', false);
        $rest = $this->service()->rest($this->household, CarbonImmutable::parse('2026-12-01', 'Europe/Oslo'), Carbon::parse('2026-12-01 20:00', 'Europe/Oslo')->getTimestamp());

        $this->assertSame('no_wake', $rest['status']);
        $this->assertNull($rest['out_of_bed_time']);
        $week = $this->service()->weekRest($this->household, CarbonImmutable::parse('2026-12-01', 'Europe/Oslo'), Carbon::parse('2026-12-01 20:00', 'Europe/Oslo'));
        $this->assertNull($week['average_seconds']);
    }

    public function test_an_interval_left_ongoing_ends_at_the_sensors_next_interval(): void
    {
        $stale = $this->interval('2026-11-30 18:07', '2026-11-30 18:08', true, $this->pir);
        $payload = $stale->payload;
        unset($payload['ended_at']);
        $stale->forceFill(['payload' => ['is_current' => true] + $payload])->save();
        $this->interval('2026-11-30 18:44', '2026-11-30 19:00', false, $this->pir);

        $day = $this->service()->day($this->household, CarbonImmutable::parse('2026-11-30', 'Europe/Oslo'), Carbon::parse('2026-12-01 12:00', 'Europe/Oslo'));
        $motion = collect($day['lanes'][1]['segments'])->firstWhere('kind', 'motion');

        $this->assertSame('18:07:00 – 18:44:00', $motion['range']);
    }

    public function test_week_views_and_overview_row(): void
    {
        $this->seedNight();
        $now = Carbon::parse('2026-11-30 20:00', 'Europe/Oslo');
        $week = $this->service()->weekActivity($this->household, CarbonImmutable::parse('2026-11-30', 'Europe/Oslo'), $now);
        $this->assertCount(7, $week['days']);
        $this->assertSame('2026-11-24', $week['from']);
        $this->assertSame(31 * 60, end($week['days'])['total_seconds']);
        $this->assertNull($week['next']);

        $rest = $this->service()->weekRest($this->household, CarbonImmutable::parse('2026-11-30', 'Europe/Oslo'), $now);
        $this->assertCount(7, $rest['nights']);
        $this->assertSame(1, $rest['nights_counted']);

        $row = $this->service()->overviewRow($this->household, $now);
        $this->assertSame('08:34', $row['out_of_bed_today']);
        $this->assertSame('9 hr 1 min', $row['last_night_rest']);
    }

    public function test_dates_are_validated_and_never_in_the_future(): void
    {
        $now = Carbon::parse('2026-11-30 20:00', 'Europe/Oslo');
        $this->assertSame('2026-11-30', $this->service()->date($this->household, '2027-01-01', $now)->toDateString());
        $this->assertSame('2026-11-30', $this->service()->date($this->household, 'nonsense', $now)->toDateString());
        $this->assertSame('2026-11-20', $this->service()->date($this->household, '2026-11-20', $now)->toDateString());
    }

    public function test_household_page_renders_every_view(): void
    {
        $this->seedNight();
        foreach (['day' => 'Night-time rest', 'week-activity' => 'Weekly activity', 'week-rest' => 'Weekly rest'] as $view => $text) {
            $this->actingAs($this->user)
                ->get(route('households.show', ['household' => $this->household, 'view' => $view, 'date' => '2026-11-30']))
                ->assertOk()->assertSee('Activity &amp; rest', false)->assertSee($text)
                ->assertSee('Activity timeline'); // existing sections stay
        }
        $this->actingAs($this->user)->get(route('households.show', ['household' => $this->household, 'view' => 'bogus', 'date' => 'x']))->assertOk();
    }

    public function test_dashboard_shows_today_at_a_glance(): void
    {
        $this->actingAs($this->user)->get(route('dashboard'))
            ->assertOk()->assertSee('Today at a glance')->assertSee('Test home')->assertSee('Rest average');
    }

    public function test_insights_api_returns_each_view_and_is_isolated(): void
    {
        $this->seedNight();
        $this->user->forceFill(['email_verified_at' => now()])->save();
        $token = $this->user->createToken('test')->plainTextToken;
        $url = "/api/v1/households/{$this->household->id}/insights";

        $this->withToken($token)->getJson($url.'?date=2026-11-30')->assertOk()->assertJsonPath('rest.bed_time', '23:28')->assertJsonStructure(['activity', 'lanes', 'door_history', 'door_history_since', 'ticks', 'rest']);
        $this->withToken($token)->getJson($url.'?view=week-activity&date=2026-11-30')->assertOk()->assertJsonCount(7, 'days');
        $this->withToken($token)->getJson($url.'?view=week-rest&date=2026-11-30')->assertOk()->assertJsonCount(7, 'nights');
        $this->withToken($token)->getJson($url.'?view=overview')->assertOk()->assertJsonStructure(['today_activity', 'rest_average']);
        $this->withToken($token)->getJson($url.'?view=nope')->assertUnprocessable();

        $this->app['auth']->forgetGuards();
        $other = User::factory()->create(['email_verified_at' => now()]);
        $this->withToken($other->createToken('t')->plainTextToken)->getJson($url)->assertNotFound();
    }

    public function test_device_motion_history_is_requested_with_a_24_hour_window(): void
    {
        Http::fake(['*' => Http::response(['events' => []])]);
        app(NamiClient::class)->motionEvents('token', '/v1/device-motion-events', 1_000_000, 1_000_900);
        app(NamiClient::class)->motionEvents('token', '/v1/motion-events', 1_000_000, 1_000_900);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'device-motion-events') && $r['from'] == 1_000_900 - 86400 && $r['to'] == 1_000_900);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/v1/motion-events') && ! str_contains($r->url(), 'device') && $r['from'] == 1_000_000);
    }

    public function test_sync_keeps_zone_data_when_device_history_fails_and_closes_stale_intervals(): void
    {
        config(['nami.client_id' => 'id', 'nami.client_secret' => 'secret']);
        NamiPlace::create(['household_id' => $this->household->id, 'place_id' => '1', 'access_token' => 'tok',
            'token_expires_at' => now()->addDay(), 'last_sync_at' => now()->subMinutes(15)]);
        $stale = $this->interval('2026-11-30 18:07', '2026-11-30 18:08', true, null);
        $p = $stale->payload;
        unset($p['ended_at']);
        $stale->forceFill(['payload' => ['is_current' => true] + $p])->save();

        $started = now()->subMinutes(5)->toIso8601String();
        Http::fake([
            '*/v1/place' => Http::response(['name' => 'Test home', 'time_zone' => 'Europe/Oslo', 'zones' => [['id' => self::ZONE, 'name' => 'Ground Floor', 'rooms' => []]]]),
            '*/v1/sensing-configuration*' => Http::response([], 404),
            '*/v1/topology' => Http::response(['zones' => []]),
            '*/v1/device-motion-events*' => Http::response(['error_code' => 'param_out_of_range'], 400),
            '*/v1/motion-events*' => Http::response(['events' => [['id' => 'z-new', 'zone_id' => self::ZONE, 'is_motion' => true, 'is_current' => true, 'started_at' => $started]]]),
        ]);

        $this->artisan('app:nami-sync', ['--household' => $this->household->id])->assertSuccessful();

        $this->assertDatabaseHas('household_events', ['household_id' => $this->household->id, 'external_id' => 'z-new']);
        $this->assertSame($started, $stale->fresh()->payload['ended_at']);
        $this->assertFalse($stale->fresh()->payload['is_current']);
    }
}
