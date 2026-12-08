<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\HouseholdEvent;
use App\Models\NamiPlace;
use App\Models\NamiPlaceRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HouseholdManageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $viewer;

    private Household $household;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['nami.client_id' => 'id', 'nami.client_secret' => 'secret']);
        $this->admin = User::factory()->create();
        $this->viewer = User::factory()->create();
        $this->household = Household::create(['name' => 'Hansen home', 'time_zone' => 'Europe/Oslo']);
        $this->household->users()->attach($this->admin, ['role' => 'admin']);
        $this->household->users()->attach($this->viewer, ['role' => 'viewer']);
    }

    public function test_admin_creates_a_place_and_it_is_linked_and_registered_to_them(): void
    {
        $this->fakeNami();

        $this->actingAs($this->admin)->post(route('households.nami.create', $this->household), [
            'place_name' => 'Hansen home', 'zone_name' => 'Ground floor', 'room_name' => '',
        ])->assertRedirect(route('households.manage.sensors', $this->household))->assertSessionHasNoErrors();

        $place = $this->household->namiPlace()->firstOrFail();
        $this->assertSame('321', $place->place_id);
        $this->assertSame('new-place-token', $place->access_token);
        $registration = NamiPlaceRegistration::where('place_id', '321')->firstOrFail();
        $this->assertSame($this->admin->id, $registration->user_id);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/commissioningv1/places')
            && $request['place_name'] === 'Hansen home' && $request['zone_name'] === 'Ground floor'
            && $request['room_name'] === 'Living room' && $request['time_zone'] === 'Europe/Oslo');
    }

    public function test_creating_a_place_is_refused_for_viewers_and_for_a_household_that_has_one(): void
    {
        Http::fake();

        $this->actingAs($this->viewer)->post(route('households.nami.create', $this->household), ['place_name' => 'X'])->assertForbidden();

        NamiPlace::create(['household_id' => $this->household->id, 'place_id' => '9', 'access_token' => 'x']);
        $this->actingAs($this->admin)->post(route('households.nami.create', $this->household), ['place_name' => 'X'])
            ->assertSessionHasErrors('place_name');
        Http::assertNothingSent();
    }

    public function test_a_nami_failure_while_creating_stores_nothing(): void
    {
        Http::fake([
            'https://app.nami.surf/oauth/token' => Http::response(['access_token' => 'svc', 'expires_in' => 3600]),
            '*' => Http::response(['error' => 'nope'], 500),
        ]);

        $this->actingAs($this->admin)->from(route('households.manage.sensors', $this->household))
            ->post(route('households.nami.create', $this->household), ['place_name' => 'Hansen home'])
            ->assertRedirect(route('households.manage.sensors', $this->household))->assertSessionHas('error');

        $this->assertNull($this->household->namiPlace()->first());
        $this->assertDatabaseCount('nami_place_registrations', 0);
    }

    public function test_admin_gets_a_pairing_link_for_the_customer_profile(): void
    {
        $this->linkPlace();
        $this->fakeNami();

        $this->actingAs($this->admin)->post(route('households.nami.pair', $this->household))
            ->assertRedirect(route('households.manage.sensors', $this->household))
            ->assertSessionHas('pairing', fn (array $pairing): bool => $pairing['code'] === 'ABC123'
                && $pairing['url'] === 'https://setup.nami.surf/s/ABC123' && $pairing['expires_in'] === 300);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/commissioningv1/session-codes')
            && $request['profile_id'] === 'customer' && $request['redirect_uri'] === 'https://livern.example/return'
            && $request->hasHeader('Authorization', 'Bearer place-token'));

        $this->actingAs($this->admin)->get(route('households.manage.sensors', $this->household))
            ->assertOk()->assertSee('ABC123')->assertSee('Open setup link');
    }

    public function test_pairing_needs_an_admin_and_a_linked_place(): void
    {
        Http::fake();

        $this->actingAs($this->admin)->post(route('households.nami.pair', $this->household))->assertSessionHas('error');
        $this->linkPlace();
        $this->actingAs($this->viewer)->post(route('households.nami.pair', $this->household))->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_mobile_api_creates_a_place_and_pairing_link(): void
    {
        $this->fakeNami();
        Sanctum::actingAs($this->viewer);
        $this->postJson("/api/v1/households/{$this->household->id}/nami/create", ['place_name' => 'Home'])->assertForbidden();
        $this->postJson("/api/v1/households/{$this->household->id}/nami/pairing-link")->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/households/{$this->household->id}/nami/pairing-link")->assertUnprocessable();
        $this->postJson("/api/v1/households/{$this->household->id}/nami/create", [])->assertJsonValidationErrors('place_name');
        $this->postJson("/api/v1/households/{$this->household->id}/nami/create", ['place_name' => 'Home'])
            ->assertCreated()->assertJsonPath('household.id', $this->household->id);
        $this->assertSame('321', $this->household->namiPlace()->firstOrFail()->place_id);

        $this->postJson("/api/v1/households/{$this->household->id}/nami/pairing-link")
            ->assertOk()->assertJsonPath('code', 'ABC123')->assertJsonPath('url', 'https://setup.nami.surf/s/ABC123');
    }

    public function test_dashboard_lists_show_five_rows_and_the_full_list_shows_all(): void
    {
        foreach (range(1, 7) as $minute) {
            $this->household->events()->create([
                'source' => 'test', 'external_id' => "m{$minute}", 'event_type' => HouseholdEvent::MOTION,
                'occurred_at' => now()->subMinutes($minute), 'payload' => [],
            ]);
        }

        $this->actingAs($this->viewer)->get(route('households.show', $this->household))
            ->assertOk()->assertSee('Show more (7)')->assertSee(route('households.all.activity', $this->household), false);
        $page = $this->actingAs($this->viewer)->get(route('households.all.activity', $this->household))->assertOk();
        $this->assertSame(7, substr_count($page->getContent(), 'class="list-row"'));
    }

    public function test_management_and_list_pages_are_limited_to_members(): void
    {
        $outsider = User::factory()->create();
        foreach (['manage.sensors', 'manage.family', 'manage.alerts', 'all.activity', 'all.alerts', 'all.devices', 'all.door-history'] as $name) {
            $this->actingAs($this->viewer)->get(route("households.{$name}", $this->household))->assertOk();
            $this->actingAs($outsider)->get(route("households.{$name}", $this->household))->assertNotFound();
        }
        $this->actingAs($this->viewer)->get(route('households.manage.family', $this->household))->assertDontSee('Send invitation');
        $this->actingAs($this->admin)->get(route('households.manage.family', $this->household))->assertSee('Send invitation');
    }

    private function linkPlace(): void
    {
        NamiPlace::create([
            'household_id' => $this->household->id, 'place_id' => '321',
            'access_token' => 'place-token', 'token_expires_at' => now()->addDay(),
        ]);
    }

    private function fakeNami(): void
    {
        Http::fake(function (Request $request) {
            return match (parse_url($request->url(), PHP_URL_PATH)) {
                '/oauth/token' => Http::response(['access_token' => 'svc', 'expires_in' => 3600]),
                '/commissioningv1/places' => Http::response(['access_token' => 'new-place-token', 'expires_in' => 86400]),
                '/commissioningv1/config' => Http::response([
                    'profiles' => [['id' => 'installer', 'name' => 'Installer'], ['id' => 'customer', 'name' => 'End Customer']],
                    'redirect_uris' => ['https://livern.example/return'],
                ]),
                '/commissioningv1/session-codes' => Http::response([
                    'code' => 'ABC123', 'setup_app_url' => 'https://setup.nami.surf/s/ABC123', 'expires_in' => 300,
                ]),
                '/v1/place' => Http::response(['id' => 321, 'name' => 'Hansen home', 'zones' => []]),
                '/v1/topology' => Http::response(['zones' => []]),
                default => Http::response(['events' => []]),
            };
        });
    }
}
