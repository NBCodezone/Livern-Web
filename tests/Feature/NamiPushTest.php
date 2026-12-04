<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Household;
use App\Models\HouseholdEvent;
use App\Models\NamiPlace;
use App\Models\RestEvent;
use App\Models\RestInsight;
use App\Models\User;
use App\Services\InsightsService;
use App\Services\NamiIntegrationService;
use App\Services\NamiPushVerifier;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/** Nami Push API v1 (docs/nami/push-api-v1.md), rest insights and the loading screen. */
class NamiPushTest extends TestCase
{
    use RefreshDatabase;

    private const JWKS = 'https://app.nami.surf/auth/keys';

    private string $privateKey = '';

    private array $jwk;

    /** What the fake Nami key URL returns: a key list, or an HTTP status for failures. */
    private array|int $jwks = [];

    /** Fake Nami API answers by URL pattern (first match wins); anything else is 404. */
    private array $api = [];

    private Household $household;

    private Device $door;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['nami.client_id' => 'client-abc', 'nami.client_secret' => 's', 'nami.webhook_public_key_path' => null, 'nami.webhook_jwks_url' => self::JWKS]);

        // A P-256 key pair standing in for Nami's signing key (OPENSSL_CONF is needed on Windows).
        $conf = tempnam(sys_get_temp_dir(), 'livern-openssl-');
        file_put_contents($conf, "default_bits = 2048\n");
        $key = openssl_pkey_new(['config' => $conf, 'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($key, $this->privateKey, null, ['config' => $conf]);
        unlink($conf);
        $ec = openssl_pkey_get_details($key)['ec'];
        $this->jwk = ['kid' => 'test-kid', 'kty' => 'EC', 'crv' => 'P-256', 'use' => 'sig', 'alg' => 'ES256',
            'x' => $this->b64($ec['x']), 'y' => $this->b64($ec['y'])];
        $this->jwks = [$this->jwk];
        // One fake that each test can steer through $this->jwks and $this->api.
        Http::fake(function ($request) {
            if ($request->url() === self::JWKS) {
                return is_int($this->jwks) ? Http::response('down', $this->jwks) : Http::response(['keys' => $this->jwks]);
            }
            foreach ($this->api as $pattern => $body) {
                if (Str::is($pattern, $request->url())) {
                    return Http::response($body);
                }
            }

            return Http::response([], 404);
        });

        $this->household = Household::create(['name' => 'Home', 'time_zone' => 'Europe/Oslo',
            'nami_zones' => [['id' => 'zone-1', 'name' => 'Ground Floor', 'is_motion' => false, 'health' => 'healthy', 'motion_since' => null]]]);
        NamiPlace::create(['household_id' => $this->household->id, 'place_id' => '142', 'access_token' => 't',
            'token_expires_at' => now()->addDay(), 'last_sync_at' => now()]);
        $this->door = Device::create(['household_id' => $this->household->id, 'external_id' => 'dc3643fffeb2e6be', 'name' => 'Front door',
            'type' => 'surf.nami.device.types.ContactSwitch', 'online' => true, 'state' => ['open' => false, 'low_battery' => false]]);
    }

    private function b64(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    /** A token shaped like the Push API example, signed with the test key. */
    private function token(string $type, array $event, array $claims = [], string $kid = 'test-kid'): string
    {
        $claims = $claims + ['iss' => 'https://nami.surf', 'aud' => 'client-abc', 'exp' => time() + 60,
            'jti' => (string) Str::uuid(), 'place_id' => 142, 'event_type' => $type, 'event' => $event];
        $input = $this->b64(json_encode(['kid' => $kid, 'alg' => 'ES256'])).'.'.$this->b64(json_encode($claims));
        openssl_sign($input, $der, $this->privateKey, OPENSSL_ALGO_SHA256);
        // DER (r, s) -> raw 64-byte JOSE signature
        $pos = 3;
        $rLen = ord($der[$pos]);
        $r = substr($der, $pos + 1, $rLen);
        $pos += 1 + $rLen + 1;
        $sLen = ord($der[$pos]);
        $s = substr($der, $pos + 1, $sLen);
        $raw = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT).str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);

        return $input.'.'.$this->b64($raw);
    }

    private function push(string $token)
    {
        return $this->call('POST', route('api.nami.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/jwt', 'HTTP_ACCEPT' => 'application/json'], $token);
    }

    public function test_signature_of_the_example_from_nami_docs_verifies_with_the_example_keys(): void
    {
        // Example request and sample-environment keys from the Push API v1 page (the token has expired since).
        $this->jwks = [
            ['alg' => 'ES256', 'crv' => 'P-256', 'kid' => '1reE1p', 'kty' => 'EC', 'use' => 'sig', 'x' => '2wECNUK8Agi0AbbKV59aCaNPGj0suJ59fNRlQ7V4xDY', 'y' => 'JtyY9bo1P3OH7a5xtTEJabhGJUbxxb736Iksa6PHQ3k'],
            ['alg' => 'ES256', 'crv' => 'P-256', 'kid' => 'TOU0CP', 'kty' => 'EC', 'use' => 'sig', 'x' => 'iNC1YdnBQmeEy2shwtFYCr1CORg68IAMO8Wdrz45iG8', 'y' => 'd42iXvzBwxyY7muNW11NQcFCA2P_0Azv4i0Ndff3ZKk'],
        ];
        Cache::flush();
        config(['nami.client_id' => 'ssak8grPRB9kaJi']);
        $token = 'eyJraWQiOiIxcmVFMXAiLCJhbGciOiJFUzI1NiJ9.eyJpc3MiOiJodHRwczovL25hbWkuc3VyZiIsImF1ZCI6InNzYWs4Z3JQUkI5a2FKaSIsImV4cCI6MTc2MTU1NzY0MSwianRpIjoiNTJmZmU1Y2YtZmZkMC00MjJmLWE1M2YtNmU2MTE3MWY2YWViIiwicGxhY2VfaWQiOjEyLCJldmVudF90eXBlIjoiZGV2aWNlX3N0YXRlIiwiZXZlbnQiOnsiZGV2aWNlX2lkIjoiZGMzNjQzYjAwYzA1Iiwib25saW5lIjp0cnVlLCJzdGF0ZSI6eyJvbiI6dHJ1ZX0sInByZXZpb3VzX2RhdGEiOnsib25saW5lIjp0cnVlLCJzdGF0ZSI6eyJvbiI6ZmFsc2V9fSwiZXZlbnRfdGltZV9tcyI6MTY0NTA5MzI5OTAyNn19.A0QBR_ywn5p2hLJdsTkbXAeIsvjr-SOk0BmlXwwle_RlqJ1fnka-_lqEEVG5pt2mOCtTnarPYIi7nj8HuYHG2Q';

        try {
            app(NamiPushVerifier::class)->verify($token);
            $this->fail('An expired example token must not be accepted.');
        } catch (RuntimeException $e) {
            // Signature, issuer and audience passed; only the expiry (October 2025) stops it.
            $this->assertSame('Nami event has expired.', $e->getMessage());
        }
        $this->travelTo(Carbon::createFromTimestamp(1761557600));
        $this->assertSame('device_state', app(NamiPushVerifier::class)->verify($token)['event_type']);
    }

    public function test_door_open_and_close_are_recorded_once_with_nami_event_time(): void
    {
        $at = now()->subSeconds(5);
        $token = $this->token('device_state', ['device_id' => 'dc3643fffeb2e6be', 'online' => true, 'state' => ['open' => true, 'low_battery' => false],
            'previous_data' => ['online' => true, 'state' => ['open' => false, 'low_battery' => false]], 'event_time_ms' => $at->getTimestampMs()]);

        $this->push($token)->assertOk()->assertJson(['outcome' => 'recorded_door']);
        $this->push($token)->assertOk()->assertJson(['outcome' => 'duplicate']); // Nami retry

        $open = HouseholdEvent::where('event_type', 'door_open')->sole();
        $this->assertSame($at->getTimestamp(), $open->occurred_at->getTimestamp());
        $this->assertTrue($this->door->fresh()->state['open']);

        $this->push($this->token('device_state', ['device_id' => 'dc3643fffeb2e6be', 'online' => true, 'state' => ['open' => false, 'low_battery' => false],
            'previous_data' => ['online' => true, 'state' => ['open' => true]], 'event_time_ms' => now()->getTimestampMs()]))->assertJson(['outcome' => 'recorded_door']);
        $this->assertSame(1, HouseholdEvent::where('event_type', 'door_closed')->count());

        $day = app(InsightsService::class)->day($this->household, CarbonImmutable::now('Europe/Oslo')->startOfDay());
        $this->assertSame(1, $day['activity']['door_openings']);
    }

    public function test_battery_reports_are_not_door_openings_and_online_changes_are_history(): void
    {
        $this->push($this->token('device_state', ['device_id' => 'dc3643fffeb2e6be', 'online' => true, 'state' => ['open' => false, 'low_battery' => true],
            'previous_data' => ['online' => true, 'state' => ['open' => false, 'low_battery' => false]], 'event_time_ms' => now()->getTimestampMs()]))
            ->assertJson(['outcome' => 'state_updated']);
        $this->assertSame(0, HouseholdEvent::count());
        $this->assertTrue($this->door->fresh()->state['low_battery']);

        $this->push($this->token('device_state', ['device_id' => 'dc3643fffeb2e6be', 'online' => false, 'state' => ['open' => false],
            'previous_data' => ['online' => true, 'state' => ['open' => false]], 'event_time_ms' => now()->getTimestampMs()]))
            ->assertJson(['outcome' => 'recorded_online']);
        $this->assertSame('device_offline', HouseholdEvent::sole()->event_type);
        $this->assertFalse($this->door->fresh()->online);
    }

    public function test_an_older_retry_does_not_overwrite_a_newer_state(): void
    {
        $this->door->update(['state_checked_at' => now()]);
        $this->push($this->token('device_state', ['device_id' => 'dc3643fffeb2e6be', 'online' => true, 'state' => ['open' => true],
            'previous_data' => ['state' => ['open' => false]], 'event_time_ms' => now()->subMinutes(3)->getTimestampMs()]))->assertOk();

        $this->assertFalse($this->door->fresh()->state['open']);           // current state kept
        $this->assertSame(1, HouseholdEvent::where('event_type', 'door_open')->count()); // history still recorded
    }

    public function test_zone_motion_updates_the_zone_at_once(): void
    {
        $this->push($this->token('motion_state', ['zone_id' => 'zone-1', 'is_motion' => true, 'health' => 'healthy',
            'previous_data' => ['is_motion' => false, 'health' => 'healthy'], 'event_time_ms' => now()->getTimestampMs()]))
            ->assertOk()->assertJson(['outcome' => 'zone_updated']);

        $zone = $this->household->fresh()->nami_zones[0];
        $this->assertTrue($zone['is_motion']);
        $this->assertNotNull($zone['motion_since']);
        $this->assertSame(0, HouseholdEvent::count()); // the interval itself comes from the history API
    }

    public function test_rest_insight_push_is_stored_and_shown_as_nami_rest(): void
    {
        $this->push($this->token('rest_insight_alg_v2', ['algorithm' => 'v2', 'zone_id' => 'zone-1', 'day' => '2026-11-30',
            'total_rest_minutes' => 544, 'no_of_interruptions' => 1,
            'went_to_bed_time' => Carbon::parse('2026-11-29 22:28:00', 'UTC')->getTimestamp(),
            'out_of_bed_time' => Carbon::parse('2026-11-30 07:34:00', 'UTC')->getTimestamp()]))
            ->assertOk()->assertJson(['outcome' => 'rest_insight_stored']);

        $rest = app(InsightsService::class)->rest($this->household, CarbonImmutable::parse('2026-11-30', 'Europe/Oslo'), Carbon::parse('2026-12-01 10:00')->getTimestamp());
        $this->assertSame('nami', $rest['source']);
        $this->assertSame('9 hr 4 min', $rest['total']);
        $this->assertSame('23:28', $rest['bed_time']);
        $this->assertSame('08:34', $rest['out_of_bed_time']);
        $this->assertSame(1, $rest['interruptions']);
    }

    public function test_tokens_that_are_not_valid_nami_events_are_rejected(): void
    {
        $event = ['device_id' => 'dc3643fffeb2e6be', 'online' => true, 'state' => ['open' => true], 'event_time_ms' => now()->getTimestampMs()];

        $this->push($this->token('device_state', $event, ['aud' => 'other-client']))->assertStatus(401);
        $this->push($this->token('device_state', $event, ['iss' => 'https://evil.example']))->assertStatus(401);
        $this->push($this->token('device_state', $event, ['exp' => time() - 120]))->assertStatus(401);
        $this->push($this->token('device_state', $event, [], 'unknown-kid'))->assertStatus(401);
        $tampered = $this->token('device_state', $event);
        $this->push(substr($tampered, 0, -4).'AAAA')->assertStatus(401);
        $this->push('not-a-jwt')->assertStatus(401);
        $this->assertSame(0, HouseholdEvent::count());
    }

    public function test_unknown_places_are_acknowledged_without_storing_events(): void
    {
        $this->push($this->token('device_state', ['device_id' => 'x', 'online' => true, 'event_time_ms' => now()->getTimestampMs()], ['place_id' => 999]))
            ->assertOk()->assertJson(['outcome' => 'unknown_place']);
        $this->assertSame(0, HouseholdEvent::count());
    }

    public function test_operations_page_shows_webhook_deliveries_and_rejections(): void
    {
        $staff = User::factory()->create(['is_staff' => true]);
        $this->actingAs($staff)->get(route('admin.index'))->assertOk()
            ->assertSee('No verified deliveries yet');

        $this->push($this->token('device_state', ['device_id' => 'dc3643fffeb2e6be', 'event_time_ms' => now()->getTimestampMs(), 'state' => ['open' => true]]))->assertOk();
        $this->call('POST', route('api.nami.webhook'), [], [], [], ['CONTENT_TYPE' => 'text/plain', 'HTTP_USER_AGENT' => 'probe-bot/1.0'], 'not-a-jwt')->assertStatus(401);

        $this->actingAs($staff)->get(route('admin.index'))->assertOk()
            ->assertSee('Working: delivery in the last 24 h')
            ->assertSee('recorded_door')
            ->assertSee('Request body must be a compact signed JWT.')
            ->assertSee('probe-bot/1.0');
    }

    public function test_keys_that_cannot_be_loaded_give_503_so_nami_retries(): void
    {
        Cache::flush();
        $this->jwks = 500;

        $this->push($this->token('place_topology', ['event_time_ms' => now()->getTimestampMs()]))->assertStatus(503);
    }

    public function test_sync_loads_nami_rest_insights_and_rest_periods(): void
    {
        $this->api = [
            '*/v1/topology' => ['zones' => [['id' => 'zone-1', 'name' => 'Ground Floor', 'rooms' => []]]],
            '*/v1/place' => ['name' => 'Home', 'time_zone' => 'Europe/Oslo', 'zones' => []],
            '*/v1/devices*' => ['devices' => []],
            '*/v1/*motion-events*' => ['events' => []],
            '*/v1/rest-insights*' => ['rest_insights' => [['id' => 'ri-1', 'algorithm' => 'v2', 'zone_id' => 'zone-1', 'day' => '2026-11-30',
                'total_rest_minutes' => 544, 'no_of_interruptions' => 1, 'went_to_bed_time' => '2026-11-29T22:28:00.000Z', 'out_of_bed_time' => '2026-11-30T07:34:00.000Z']]],
            '*/v1/rest-events*' => ['events' => [
                ['id' => 're-1', 'algorithm' => 'v2', 'zone_id' => 'zone-1', 'started_at' => '2026-11-29T22:28:00.000Z', 'ended_at' => '2026-11-30T03:56:00.000Z'],
                ['id' => 're-2', 'algorithm' => 'v2', 'zone_id' => 'zone-1', 'started_at' => '2026-11-30T03:58:00.000Z', 'ended_at' => '2026-11-30T07:34:00.000Z'],
            ]],
        ];
        $this->travelTo(Carbon::parse('2026-12-01 10:00', 'UTC'));
        NamiPlace::where('household_id', $this->household->id)->update(['last_sync_at' => now()->subMinutes(5), 'history_from' => now()->subDays(40)]);

        app(NamiIntegrationService::class)->sync($this->household->fresh());

        $this->assertSame(544, RestInsight::sole()->total_rest_minutes);
        $this->assertSame(2, RestEvent::count());
        Http::assertSent(fn ($r) => str_contains($r->url(), '/v1/rest-insights') && $r['algorithm'] === 'v2' && isset($r['to']));
        $rest = app(InsightsService::class)->rest($this->household, CarbonImmutable::parse('2026-11-30', 'Europe/Oslo'));
        $this->assertSame('nami', $rest['source']);
        $this->assertCount(2, collect($rest['segments'])->where('kind', 'rest'));
    }

    public function test_loading_screen_shows_until_history_is_loaded(): void
    {
        $user = User::factory()->create();
        $this->household->users()->attach($user, ['role' => 'viewer']);
        $place = NamiPlace::where('household_id', $this->household->id)->first();

        $place->update(['history_from' => null, 'last_sync_at' => now()]);
        $this->actingAs($user)->get(route('households.show', $this->household))
            ->assertOk()->assertSee('Loading your home’s history', false)->assertSee('?fill=1', false);

        $place->update(['history_from' => now()->subDays(31), 'last_sync_at' => now()->subMinutes(30)]);
        $this->actingAs($user)->get(route('households.show', $this->household))->assertSee('Loading the latest data');

        $place->update(['last_sync_at' => now()]);
        $this->actingAs($user)->get(route('households.show', $this->household))->assertDontSee('id="ld"', false);

        $this->actingAs($user)->postJson(route('households.nami.live', $this->household).'?fill=1')
            ->assertOk()->assertJsonPath('progress.history_complete', true)
            ->assertJsonPath('progress.door_sensors.0.name', 'Front door');
    }
}
