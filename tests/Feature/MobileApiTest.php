<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\HouseholdEvent;
use App\Models\NamiPlace;
use App\Models\NamiPlaceRegistration;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_can_register_login_and_use_a_bearer_token(): void
    {
        Notification::fake();

        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'App User',
            'email' => 'App@Example.test',
            'household_name' => 'App Home',
            'password' => 'StrongPassword123',
            'password_confirmation' => 'StrongPassword123',
            'device_name' => 'Pixel 8',
        ])->assertCreated()->assertJsonPath('user.email_verified', false);
        $user = User::where('email', 'app@example.test')->firstOrFail();
        Notification::assertSentTo($user, VerifyEmail::class);

        // Unverified users can sign in but cannot read household data.
        $token = $register->json('token');
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.id', $user->id);
        $this->withToken($token)->getJson('/api/v1/households')->assertForbidden();

        $user->markEmailAsVerified();
        $this->app['auth']->forgetGuards(); // the test app otherwise reuses the user resolved above
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'app@example.test', 'password' => 'StrongPassword123', 'device_name' => 'iPhone',
        ])->assertOk();
        $this->withToken($login->json('token'))->getJson('/api/v1/households')
            ->assertOk()->assertJsonPath('data.0.name', 'App Home')->assertJsonPath('data.0.role', 'admin');

        $this->postJson('/api/v1/auth/login', [
            'email' => 'app@example.test', 'password' => 'wrong-password-1', 'device_name' => 'x',
        ])->assertStatus(422);
    }

    public function test_api_household_data_is_isolated_between_households(): void
    {
        [$owner, $household] = $this->userWithHousehold('Owner home');
        [$other] = $this->userWithHousehold('Other home');

        Sanctum::actingAs($other);
        foreach (['', '/events', '/summary', '/activity', '/alerts', '/alert-rules'] as $path) {
            $this->getJson("/api/v1/households/{$household->id}{$path}")->assertNotFound();
        }

        Sanctum::actingAs($owner);
        $this->getJson("/api/v1/households/{$household->id}")->assertOk()->assertJsonPath('household.name', 'Owner home');
    }

    public function test_viewer_cannot_change_alert_rules_but_admin_can(): void
    {
        [$admin, $household] = $this->userWithHousehold('Rules home');
        $viewer = User::factory()->create();
        $household->users()->attach($viewer, ['role' => 'viewer']);
        $payload = [
            'morning_inactivity_time' => '09:00', 'night_start' => '23:00', 'night_end' => '06:00',
            'prolonged_inactivity_minutes' => 90, 'push_enabled' => true, 'night_door_enabled' => true,
        ];

        Sanctum::actingAs($viewer);
        $this->putJson("/api/v1/households/{$household->id}/alert-rules", $payload)->assertForbidden();

        Sanctum::actingAs($admin);
        $this->putJson("/api/v1/households/{$household->id}/alert-rules", $payload)
            ->assertOk()
            ->assertJsonPath('rules.morning_inactivity_time', '09:00')
            ->assertJsonPath('rules.prolonged_inactivity_minutes', 90)
            ->assertJsonPath('rules.night_door_enabled', true)
            ->assertJsonPath('rules.low_battery_alerts', true) // not sent: keeps its value
            ->assertJsonPath('push_enabled', true);

        // Partial update from the app changes only the sent field.
        $this->putJson("/api/v1/households/{$household->id}/alert-rules", ['low_battery_alerts' => false])
            ->assertOk()
            ->assertJsonPath('rules.low_battery_alerts', false)
            ->assertJsonPath('rules.morning_inactivity_time', '09:00')
            ->assertJsonPath('push_enabled', true);
    }

    public function test_activity_endpoint_returns_chart_series(): void
    {
        [$user, $household] = $this->userWithHousehold('Chart home');
        $household->events()->create([
            'source' => 'test', 'external_id' => 'm1', 'event_type' => HouseholdEvent::MOTION,
            'occurred_at' => now()->subMinutes(5), 'payload' => [],
        ]);

        Sanctum::actingAs($user);
        $response = $this->getJson("/api/v1/households/{$household->id}/activity?days=7")->assertOk();
        $this->assertCount(24, $response->json('hourly_motion_today'));
        $this->assertCount(7, $response->json('daily_motion'));
        $this->assertSame(1, array_sum($response->json('hourly_motion_today')));
        $this->assertSame(1, $response->json('daily_motion.6.motion_count'));
    }

    public function test_push_token_registration_moves_token_between_users(): void
    {
        [$first] = $this->userWithHousehold('A');
        [$second] = $this->userWithHousehold('B');

        Sanctum::actingAs($first);
        $this->postJson('/api/v1/push-tokens', ['token' => 'fcm-token-1', 'platform' => 'android'])->assertCreated();
        Sanctum::actingAs($second);
        $this->postJson('/api/v1/push-tokens', ['token' => 'fcm-token-1', 'platform' => 'android'])->assertCreated();

        $this->assertSame(0, $first->pushTokens()->count());
        $this->assertSame('fcm-token-1', $second->pushTokens()->first()->token);
        $this->assertDatabaseMissing('push_tokens', ['token' => 'fcm-token-1']); // stored encrypted
    }

    public function test_verification_link_works_without_being_signed_in(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);

        $this->get($url)->assertRedirect(route('login'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        $other = User::factory()->unverified()->create();
        $bad = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $other->id, 'hash' => sha1('wrong')]);
        $this->get($bad)->assertForbidden();
    }

    public function test_admin_lists_only_their_unlinked_nami_places_and_viewers_cannot(): void
    {
        [$admin, $household] = $this->userWithHousehold('Places home');
        [, $otherHousehold] = $this->userWithHousehold('Other home');
        NamiPlaceRegistration::create(['place_id' => '700', 'label' => 'My cabin', 'user_id' => $admin->id]);
        NamiPlaceRegistration::create(['place_id' => '701', 'label' => 'Linked elsewhere', 'user_id' => $admin->id]);
        NamiPlaceRegistration::create(['place_id' => '702', 'label' => 'Someone else', 'user_id' => User::factory()->create()->id]);
        NamiPlace::create(['household_id' => $otherHousehold->id, 'place_id' => '701', 'access_token' => 'x']);
        $viewer = User::factory()->create();
        $household->users()->attach($viewer, ['role' => 'viewer']);

        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/households/{$household->id}/nami/places")
            ->assertOk()
            ->assertExactJson([
                'linked_place_id' => null,
                'can_link_any_place_id' => false,
                'data' => [['place_id' => '700', 'label' => 'My cabin']],
            ]);

        Sanctum::actingAs($viewer);
        $this->getJson("/api/v1/households/{$household->id}/nami/places")->assertForbidden();
    }

    public function test_admin_links_a_registered_nami_place_through_the_api(): void
    {
        Cache::flush();
        config(['nami.client_id' => 'id', 'nami.client_secret' => 'secret']);
        Http::fake([
            'https://app.nami.surf/oauth/token' => Http::response(['access_token' => 'svc', 'expires_in' => 3600]),
            'https://mangahume.nami.surf/commissioningv1/places/555' => Http::response([
                'place_id' => '555', 'access_token' => 'place-token', 'expires_in' => 86400,
            ]),
        ]);
        [$admin, $household] = $this->userWithHousehold('Link home');
        NamiPlaceRegistration::create(['place_id' => '555', 'label' => 'Home', 'user_id' => $admin->id]);

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/households/{$household->id}/nami", ['place_id' => '555'])
            ->assertOk()
            ->assertJsonPath('household.nami_connected', true)
            ->assertJsonPath('progress.linked', true);

        $this->assertSame('555', $household->namiPlace()->firstOrFail()->place_id);
    }

    public function test_linking_rejects_unregistered_places_and_viewers(): void
    {
        Http::fake();
        [$admin, $household] = $this->userWithHousehold('Guarded home');
        NamiPlaceRegistration::create(['place_id' => '800', 'label' => 'Not mine', 'user_id' => User::factory()->create()->id]);
        $viewer = User::factory()->create();
        $household->users()->attach($viewer, ['role' => 'viewer']);

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/households/{$household->id}/nami", ['place_id' => '800'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['place_id' => 'Choose a Nami Place registered for your account.']);

        Sanctum::actingAs($viewer);
        $this->postJson("/api/v1/households/{$household->id}/nami", ['place_id' => '800'])->assertForbidden();

        $this->assertNull($household->namiPlace()->first());
        Http::assertNothingSent();
    }

    public function test_live_poll_returns_a_version_and_progress_for_members_only(): void
    {
        [$user, $household] = $this->userWithHousehold('Live home');
        [$outsider] = $this->userWithHousehold('Outside home');

        Sanctum::actingAs($user);
        $this->postJson("/api/v1/households/{$household->id}/live")
            ->assertOk()
            ->assertJsonPath('reason', 'not_linked')
            ->assertJsonPath('progress.linked', false)
            ->assertJsonStructure(['version', 'synced', 'progress' => ['history_complete', 'devices']]);

        Sanctum::actingAs($outsider);
        $this->postJson("/api/v1/households/{$household->id}/live")->assertNotFound();
    }

    private function userWithHousehold(string $name): array
    {
        $user = User::factory()->create();
        $household = Household::create(['name' => $name, 'time_zone' => 'Europe/Oslo']);
        $household->users()->attach($user, ['role' => 'admin']);

        return [$user, $household];
    }
}
