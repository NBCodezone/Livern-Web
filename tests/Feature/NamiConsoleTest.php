<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NamiConsoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'nami.client_id' => 'client-123',
            'nami.client_secret' => 'server-secret',
            'nami.console.enabled' => true,
            'nami.console.allowed_hosts' => ['app.nami.surf', 'mangahume.nami.surf'],
        ]);
    }

    private function superAdmin(): User
    {
        return User::factory()->create(['is_staff' => true, 'is_super_admin' => true]);
    }

    public function test_console_is_hidden_from_guests_users_and_staff(): void
    {
        $this->get(route('super-admin.nami'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('super-admin.nami'))->assertNotFound();
        $this->actingAs(User::factory()->create(['is_staff' => true]))->get(route('super-admin.nami'))->assertNotFound();
    }

    public function test_super_admin_sees_console_without_the_secret(): void
    {
        $response = $this->actingAs($this->superAdmin())->get(route('super-admin.nami'))
            ->assertOk()
            ->assertSee('Nami console')
            ->assertSee('client-123')
            ->assertSee(route('super-admin.nami.proxy'), false)
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertStringNotContainsString('server-secret', $response->getContent());
        $this->assertStringNotContainsString('proxy.php', $response->getContent());
    }

    public function test_console_can_be_switched_off(): void
    {
        config(['nami.console.enabled' => false]);
        $this->actingAs($this->superAdmin())->get(route('super-admin.nami'))->assertNotFound();
    }

    public function test_super_admin_lands_on_console_after_login(): void
    {
        User::factory()->create(['email' => 'root@example.test', 'password' => 'Secret-pass-123', 'is_staff' => true, 'is_super_admin' => true]);

        $this->post('/login', ['email' => 'root@example.test', 'password' => 'Secret-pass-123'])
            ->assertRedirect(route('super-admin.nami'));
    }

    public function test_proxy_rejects_other_hosts_and_plain_http(): void
    {
        Http::fake();
        $admin = $this->superAdmin();

        foreach (['https://evil.example.com/x', 'http://mangahume.nami.surf/v1/place', 'https://mangahume.nami.surf:8443/v1/place', 'not a url'] as $url) {
            $this->actingAs($admin)->getJson(route('super-admin.nami.proxy', ['url' => $url]))->assertStatus(400);
        }
        Http::assertNothingSent();
    }

    public function test_proxy_needs_super_admin(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create(['is_staff' => true]))
            ->getJson(route('super-admin.nami.proxy', ['url' => 'https://mangahume.nami.surf/v1/place']))
            ->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_proxy_forwards_method_body_and_token_and_returns_status(): void
    {
        Http::fake(['https://mangahume.nami.surf/*' => Http::response(['ok' => true], 201)]);

        $this->actingAs($this->superAdmin())
            ->call('POST', route('super-admin.nami.proxy', ['url' => 'https://mangahume.nami.surf/commissioningv1/session-codes']), [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer place-token',
                'HTTP_ACCEPT' => 'application/json',
            ], json_encode(['profile_id' => 'end_user']))
            ->assertStatus(201)
            ->assertJson(['ok' => true]);

        Http::assertSent(fn (ClientRequest $r) => $r->method() === 'POST'
            && $r->url() === 'https://mangahume.nami.surf/commissioningv1/session-codes'
            && $r->hasHeader('Authorization', 'Bearer place-token')
            && $r['profile_id'] === 'end_user');
    }

    public function test_proxy_adds_the_server_secret_for_the_service_token(): void
    {
        Http::fake(['https://app.nami.surf/oauth/token' => Http::response(['access_token' => 'svc', 'expires_in' => 43199])]);

        $this->actingAs($this->superAdmin())
            ->call('POST', route('super-admin.nami.proxy', ['url' => 'https://app.nami.surf/oauth/token']), [], [], [], [
                'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
                'HTTP_ACCEPT' => 'application/json',
            ], 'grant_type=client_credentials&client_id=client-123&client_secret=')
            ->assertOk()
            ->assertJson(['access_token' => 'svc']);

        Http::assertSent(function (ClientRequest $r) {
            parse_str($r->body(), $form);

            return $form['client_secret'] === 'server-secret' && $form['client_id'] === 'client-123';
        });
    }

    public function test_server_secret_is_not_added_for_a_different_client_id(): void
    {
        Http::fake(['https://app.nami.surf/oauth/token' => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->actingAs($this->superAdmin())
            ->call('POST', route('super-admin.nami.proxy', ['url' => 'https://app.nami.surf/oauth/token']), [], [], [], [
                'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
            ], 'grant_type=client_credentials&client_id=someone-else&client_secret=')
            ->assertStatus(400);

        Http::assertSent(fn (ClientRequest $r) => ! str_contains($r->body(), 'server-secret'));
    }

    public function test_make_super_admin_command_creates_a_verified_account(): void
    {
        $this->artisan('app:make-super-admin', ['email' => 'Boss@Example.test'])
            ->expectsOutputToContain('Super admin access granted')
            ->expectsOutputToContain('Password (shown once)')
            ->assertSuccessful();

        $user = User::where('email', 'boss@example.test')->firstOrFail();
        $this->assertTrue($user->is_super_admin && $user->is_staff && $user->hasVerifiedEmail());

        $this->artisan('app:make-super-admin', ['email' => 'boss@example.test', '--revoke' => true])->assertSuccessful();
        $this->assertFalse($user->fresh()->is_super_admin);
    }
}
