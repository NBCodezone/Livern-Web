<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\NamiPlace;
use App\Models\NamiPlaceRegistration;
use App\Models\User;
use App\Services\NamiIntegrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AutoSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Household $household;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['nami.client_id' => 'id', 'nami.client_secret' => 'secret']);
        $this->user = User::factory()->create(['email' => 'family@example.test', 'password' => 'Secret-pass-123']);
        $this->household = Household::create(['name' => 'Home', 'time_zone' => 'Europe/Oslo']);
        $this->household->users()->attach($this->user, ['role' => 'viewer']);
    }

    private function link(?string $lastSync = null): NamiPlace
    {
        return NamiPlace::create([
            'household_id' => $this->household->id, 'place_id' => '77', 'access_token' => 'tok',
            'token_expires_at' => now()->addDay(), 'last_sync_at' => $lastSync ? now()->sub($lastSync) : null,
        ]);
    }

    private function fakeNami(): void
    {
        Http::fake([
            'https://app.nami.surf/oauth/token' => Http::response(['access_token' => 'svc', 'expires_in' => 3600]),
            '*/commissioningv1/places/*' => Http::response(['place_id' => '77', 'access_token' => 'tok', 'expires_in' => 86400]),
            '*/v1/place' => Http::response(['name' => 'Home', 'time_zone' => 'Europe/Oslo', 'zones' => []]),
            '*/v1/sensing-configuration*' => Http::response([], 404),
            '*/v1/topology' => Http::response(['zones' => []]),
            '*/v1/devices*' => Http::response(['devices' => []]),
            '*/v1/*motion-events*' => Http::response(['events' => []]),
        ]);
    }

    private function namiCalls(): int
    {
        return Http::recorded(fn ($r) => str_contains($r->url(), '/v1/place'))->count();
    }

    public function test_sync_if_stale_skips_fresh_unlinked_and_busy_households(): void
    {
        $this->fakeNami();
        $sync = app(NamiIntegrationService::class);

        $this->assertSame('not_linked', $sync->syncIfStale($this->household)['reason']);

        $this->link('30 seconds');
        $this->assertSame('fresh', $sync->syncIfStale($this->household)['reason']);

        $this->household->namiPlace->update(['last_sync_at' => now()->subMinutes(10)]);
        $lock = Cache::lock('nami-sync:'.$this->household->id, 60);
        $lock->get();
        $this->assertSame('busy', $sync->syncIfStale($this->household)['reason']);
        $lock->release();

        $result = $sync->syncIfStale($this->household);
        $this->assertTrue($result['synced']);
        $this->assertNotNull($result['last_sync_at']);
        $this->assertSame(1, $this->namiCalls());
    }

    public function test_sync_failure_is_reported_not_thrown(): void
    {
        Http::fake(['*' => Http::response(['error' => 'down'], 500)]);
        $this->link('1 hour');

        $result = app(NamiIntegrationService::class)->syncIfStale($this->household);

        $this->assertFalse($result['synced']);
        $this->assertSame('failed', $result['reason']);
    }

    public function test_household_page_syncs_by_itself_when_data_is_stale_and_has_no_sync_button(): void
    {
        $place = $this->link('5 minutes');
        $place->update(['history_from' => now()->subDays(31)]); // history loaded: no loading screen
        $this->actingAs($this->user)->get(route('households.show', $this->household))
            ->assertOk()
            ->assertDontSee('Sync Nami now')
            ->assertDontSee('id="ld"', false)
            ->assertSee(route('households.nami.live', $this->household), false)
            ->assertSee('data-live="insights"', false)
            ->assertSee('var stale = true', false);

        $place->update(['last_sync_at' => now()]);
        $this->actingAs($this->user)->get(route('households.show', $this->household))->assertSee('var stale = false', false);

        // Data an hour old: the loading screen refreshes it instead of the background check.
        $place->update(['last_sync_at' => now()->subHour()]);
        $this->actingAs($this->user)->get(route('households.show', $this->household))
            ->assertSee('Loading the latest data')->assertSee('var stale = false', false);
    }

    public function test_any_member_can_trigger_the_background_sync_and_outsiders_cannot(): void
    {
        $this->fakeNami();
        $this->link('1 hour');

        $this->actingAs($this->user)->postJson(route('households.nami.auto-sync', $this->household))
            ->assertOk()->assertJson(['synced' => true, 'reason' => 'synced']);
        $this->actingAs($this->user)->postJson(route('households.nami.auto-sync', $this->household))
            ->assertOk()->assertJson(['synced' => false, 'reason' => 'fresh']);

        $this->actingAs(User::factory()->create())->postJson(route('households.nami.auto-sync', $this->household))->assertNotFound();
        $this->assertSame(1, $this->namiCalls());
    }

    public function test_dashboard_lists_auto_sync_for_linked_households(): void
    {
        $this->link('1 hour');
        $this->actingAs($this->user)->get(route('dashboard'))
            ->assertOk()->assertSee(route('households.nami.live', $this->household), false)->assertSee('data-live="glance"', false);
    }

    public function test_linking_a_place_syncs_straight_away(): void
    {
        $this->fakeNami();
        $this->household->users()->updateExistingPivot($this->user->id, ['role' => 'admin']);
        NamiPlaceRegistration::create(['place_id' => '77', 'label' => 'Home', 'user_id' => $this->user->id]);

        $this->actingAs($this->user)->post(route('households.nami.link', $this->household), ['place_id' => '77'])
            ->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'linked and synced'));

        $this->assertNotNull($this->household->namiPlace()->first()->last_sync_at);
    }

    public function test_app_sign_in_and_pull_to_refresh_sync_the_users_homes(): void
    {
        $this->fakeNami();
        $this->link('1 hour');
        $this->user->forceFill(['email_verified_at' => now()])->save();

        $this->postJson('/api/v1/auth/login', ['email' => 'family@example.test', 'password' => 'Secret-pass-123', 'device_name' => 'phone'])
            ->assertOk();
        $this->assertSame(1, $this->namiCalls());
        $this->assertTrue($this->household->namiPlace()->first()->last_sync_at->gt(now()->subMinute()));

        $this->app['auth']->forgetGuards();
        $token = $this->user->createToken('t')->plainTextToken;
        $this->withToken($token)->postJson("/api/v1/households/{$this->household->id}/sync")
            ->assertOk()->assertJson(['reason' => 'fresh']);
    }

    public function test_scheduled_sync_runs_every_minute_by_default(): void
    {
        config(['nami.sync_every_minutes' => 1]);
        $this->artisan('schedule:list')->expectsOutputToContain('*/1 * * * *')->assertSuccessful();
    }

    public function test_live_endpoint_syncs_stale_data_and_reports_a_version_that_follows_changes(): void
    {
        $this->fakeNami();
        $this->link('1 minute');

        $first = $this->actingAs($this->user)->postJson(route('households.nami.live', $this->household))
            ->assertOk()->assertJson(['synced' => true])->json('version');
        $this->assertSame($first, $this->actingAs($this->user)->postJson(route('households.nami.live', $this->household))
            ->assertJson(['reason' => 'fresh'])->json('version'));

        $this->household->events()->create(['source' => 'nami-webhook', 'external_id' => 'w1', 'event_type' => 'door_open',
            'occurred_at' => now(), 'payload' => ['open' => true]]);
        $this->assertNotSame($first, $this->actingAs($this->user)->postJson(route('households.nami.live', $this->household))->json('version'));

        $this->actingAs(User::factory()->create())->postJson(route('households.nami.live', $this->household))->assertNotFound();
    }

    public function test_sync_fetches_in_parallel_and_fills_past_history_step_by_step(): void
    {
        config(['nami.history_days' => 7]);
        $this->fakeNami();
        $place = $this->link();
        $sync = app(NamiIntegrationService::class);

        $sync->sync($this->household);
        $after1 = $place->fresh()->history_from;
        $this->assertTrue($after1->between(now()->subDays(5)->subMinute(), now()->subDays(5)->addMinute()), 'first sync: 48 h lookback + 3 history days');
        // One live window and one 3-day history window (not one request per day).
        $windows = Http::recorded(fn ($r) => str_contains($r->url(), '/v1/motion-events'))->map(fn ($p) => (int) $p[0]['to'] - (int) $p[0]['from'])->values();
        $this->assertSame(2, $windows->count());
        $this->assertSame(3 * 86400, $windows->max());

        $place->update(['last_sync_at' => now()->subMinutes(5)]);
        $sync->sync($this->household->fresh());
        $this->assertTrue($place->fresh()->history_from->between(now()->subDays(7)->subMinute(), now()->subDays(7)->addMinute()), 'stops at NAMI_HISTORY_DAYS');

        $place->update(['last_sync_at' => now()->subMinutes(5)]);
        $before = Http::recorded()->count();
        $sync->sync($this->household->fresh());
        $calls = Http::recorded()->slice($before);
        $this->assertSame(1, $calls->filter(fn ($p) => str_contains($p[0]->url(), '/v1/motion-events'))->count(), 'history complete: only the live window');
        $this->assertSame(0, $calls->filter(fn ($p) => str_contains($p[0]->url(), '/v1/topology'))->count(), 'topology is cached');
    }

    public function test_every_sync_rereads_48_hours_because_nami_delivers_some_data_late(): void
    {
        $this->fakeNami();
        $place = $this->link('2 minutes');
        $place->update(['history_from' => now()->subDays(40)]);

        app(NamiIntegrationService::class)->sync($this->household);

        $zone = Http::recorded(fn ($r) => str_contains($r->url(), '/v1/motion-events'))->first()[0];
        $this->assertLessThanOrEqual(now()->subHours(48)->getTimestamp(), (int) $zone['from']);
    }

    public function test_long_outage_is_caught_up_in_week_windows(): void
    {
        $this->fakeNami();
        $place = $this->link('10 days');
        $place->update(['history_from' => now()->subDays(30)]);

        app(NamiIntegrationService::class)->sync($this->household);

        $windows = Http::recorded(fn ($r) => str_contains($r->url(), '/v1/motion-events'))
            ->map(fn ($p) => (int) $p[0]['to'] - (int) $p[0]['from']);
        // 10 days offline: the last 7 days in one request, plus one history step behind them.
        $this->assertSame(2, $windows->count());
        $this->assertLessThanOrEqual(7 * 86400 + 15 * 60, $windows->max());
        $this->assertTrue($place->fresh()->history_from->lt(now()->subDays(7)), 'history fill continues behind the outage');
    }
}
