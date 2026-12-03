<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\HouseholdInvitation;
use App\Models\NamiPlaceRegistration;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class HouseholdAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_a_private_household_and_requires_email_verification(): void
    {
        Notification::fake();

        $response = $this->post('/register', [
            'name' => 'A Livern User',
            'email' => 'family@example.test',
            'household_name' => 'Family Home',
            'password' => 'StrongPassword123',
            'password_confirmation' => 'StrongPassword123',
        ]);

        $user = User::where('email', 'family@example.test')->firstOrFail();
        $household = Household::where('name', 'Family Home')->firstOrFail();

        $response->assertRedirect(route('verification.notice'));
        $this->assertDatabaseHas('household_user', [
            'user_id' => $user->id,
            'household_id' => $household->id,
            'role' => 'admin',
        ]);
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->get(route('households.show', $household))->assertRedirect(route('verification.notice'));
    }

    public function test_users_cannot_open_another_households_dashboard(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $household = $this->createHouseholdFor($owner, 'Owner household');

        $this->actingAs($otherUser)
            ->get(route('households.show', $household))
            ->assertNotFound();
    }

    public function test_viewers_can_read_but_cannot_manage_household_settings(): void
    {
        Mail::fake();
        $admin = User::factory()->create();
        $viewer = User::factory()->create();
        $household = $this->createHouseholdFor($admin, 'Shared home');
        $household->users()->attach($viewer, ['role' => 'viewer']);

        $this->actingAs($viewer)->get(route('households.show', $household))->assertOk();
        $this->actingAs($viewer)->post(route('households.invite', $household), [
            'email' => 'new@example.test',
            'role' => 'viewer',
        ])->assertForbidden();
        $this->actingAs($viewer)->post(route('households.alerts', $household), [
            'morning_inactivity_time' => '08:00',
            'night_start' => '22:00',
            'night_end' => '06:00',
            'prolonged_inactivity_minutes' => 120,
        ])->assertForbidden();
        Mail::assertNothingSent();
    }

    public function test_household_admin_can_save_draft_alert_rules(): void
    {
        $admin = User::factory()->create();
        $household = $this->createHouseholdFor($admin, 'Alerts home');

        $this->actingAs($admin)
            ->post(route('households.alerts', $household), [
                'morning_inactivity_time' => '08:15',
                'night_start' => '22:30',
                'night_end' => '06:30',
                'prolonged_inactivity_minutes' => 180,
                'offline_alerts' => '1',
                'email_enabled' => '1',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('alert_rules', [
            'household_id' => $household->id,
            'email_enabled' => true,
        ]);
        $this->assertSame('08:15', $household->alertRule->rules['morning_inactivity_time']);
        $this->assertSame(180, $household->alertRule->rules['prolonged_inactivity_minutes']);
    }

    public function test_invitation_can_only_be_accepted_by_the_invited_email(): void
    {
        $admin = User::factory()->create();
        $invited = User::factory()->create(['email' => 'viewer@example.test']);
        $wrongUser = User::factory()->create(['email' => 'other@example.test']);
        $household = $this->createHouseholdFor($admin, 'Invited home');
        $token = Str::random(64);

        HouseholdInvitation::create([
            'household_id' => $household->id,
            'invited_by' => $admin->id,
            'email' => $invited->email,
            'role' => 'viewer',
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($wrongUser)
            ->post(route('invitations.accept', $token))
            ->assertForbidden();

        $this->actingAs($invited)
            ->post(route('invitations.accept', $token))
            ->assertRedirect(route('households.show', $household));

        $this->assertDatabaseHas('household_user', [
            'household_id' => $household->id,
            'user_id' => $invited->id,
            'role' => 'viewer',
        ]);
    }

    public function test_operations_panel_is_limited_to_staff_accounts(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('admin.index'))->assertNotFound();

        $user->forceFill(['is_staff' => true])->save();
        $this->actingAs($user)->get(route('admin.index'))->assertOk();
    }

    public function test_nami_credentials_are_only_saved_encrypted_on_the_server(): void
    {
        Cache::flush();
        config([
            'nami.client_id' => 'test-client-id',
            'nami.client_secret' => 'test-client-secret',
        ]);
        Http::fake([
            'https://app.nami.surf/oauth/token' => Http::response([
                'access_token' => 'service-token-secret',
                'expires_in' => 3600,
            ]),
            'https://mangahume.nami.surf/commissioningv1/places/142' => Http::response([
                'place_id' => '142',
                'access_token' => 'place-token-secret',
                'refresh_token' => 'refresh-token-secret',
                'expires_in' => 86400,
            ]),
        ]);

        $admin = User::factory()->create();
        $household = $this->createHouseholdFor($admin, 'Nami-linked home');
        NamiPlaceRegistration::create(['place_id' => '142', 'label' => 'Test home', 'user_id' => $admin->id]);

        $this->actingAs($admin)
            ->post(route('households.nami.link', $household), ['place_id' => '142'])
            ->assertRedirect();

        $place = $household->namiPlace()->firstOrFail();
        $this->assertSame('place-token-secret', $place->access_token);
        $this->assertNotSame('place-token-secret', DB::table('nami_places')->where('id', $place->id)->value('access_token'));
        $this->assertNotSame('refresh-token-secret', DB::table('nami_places')->where('id', $place->id)->value('refresh_token'));
        Http::assertSent(fn ($request) => $request->url() === 'https://mangahume.nami.surf/commissioningv1/places/142'
            && $request->hasHeader('Authorization', 'Bearer service-token-secret'));
    }

    // Webhook (Nami Push API) tests: tests/Feature/NamiPushTest.php

    private function createHouseholdFor(User $user, string $name): Household
    {
        $household = Household::create(['name' => $name, 'time_zone' => 'Europe/Oslo']);
        $household->users()->attach($user, ['role' => 'admin']);

        return $household;
    }

    private function signedJwt(array $claims, string $privateKey): string
    {
        $header = $this->base64Url(json_encode(['alg' => 'ES256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $payload = $this->base64Url(json_encode($claims, JSON_THROW_ON_ERROR));
        $signingInput = "{$header}.{$payload}";
        $this->assertTrue(openssl_sign($signingInput, $derSignature, $privateKey, OPENSSL_ALGO_SHA256));
        $position = 2;
        $this->assertSame(0x02, ord($derSignature[$position]));
        $rLength = ord($derSignature[$position + 1]);
        $r = substr($derSignature, $position + 2, $rLength);
        $position += 2 + $rLength;
        $this->assertSame(0x02, ord($derSignature[$position]));
        $sLength = ord($derSignature[$position + 1]);
        $s = substr($derSignature, $position + 2, $sLength);
        $rawSignature = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT)
            .str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);

        return "{$signingInput}.".$this->base64Url($rawSignature);
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
