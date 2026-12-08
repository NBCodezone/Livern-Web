<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\NamiPlace;
use App\Models\NamiPlaceRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NamiPlaceSelectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_register_assign_and_remove_places(): void
    {
        $staff = User::factory()->create(['is_staff' => true]);
        $customer = User::factory()->create(['email' => 'family@example.test']);

        $this->actingAs($staff)->post(route('admin.places.store'), [
            'place_id' => '501', 'label' => 'Hansen, Oslo', 'email' => 'family@example.test',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $registration = NamiPlaceRegistration::where('place_id', '501')->firstOrFail();
        $this->assertSame($customer->id, $registration->user_id);

        $this->actingAs($staff)->post(route('admin.places.store'), ['place_id' => '501', 'label' => 'Dup'])
            ->assertSessionHasErrors('place_id');
        $this->actingAs($staff)->post(route('admin.places.store'), ['place_id' => '502', 'label' => 'X', 'email' => 'nobody@example.test'])
            ->assertSessionHasErrors('email');

        $this->actingAs($staff)->patch(route('admin.places.assign', $registration), ['email' => ''])->assertRedirect();
        $this->assertNull($registration->fresh()->user_id);

        $this->actingAs($staff)->get(route('admin.index'))->assertOk()->assertSee('Hansen, Oslo');

        $this->actingAs($staff)->delete(route('admin.places.destroy', $registration))->assertRedirect();
        $this->assertDatabaseMissing('nami_place_registrations', ['place_id' => '501']);
    }

    public function test_test_dashboard_link_only_shows_when_configured(): void
    {
        $staff = User::factory()->create(['is_staff' => true]);

        config(['nami.test_dashboard_url' => null]);
        $this->actingAs($staff)->get(route('admin.index'))->assertDontSee('Open Nami test dashboard');

        config(['nami.test_dashboard_url' => 'http://localhost:8080/nami-dashboard.html']);
        $this->actingAs($staff)->get(route('admin.index'))->assertSee('Open Nami test dashboard');
    }

    public function test_non_staff_cannot_manage_places(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('admin.places.store'), ['place_id' => '1', 'label' => 'x'])->assertNotFound();
        $this->assertDatabaseCount('nami_place_registrations', 0);
    }

    public function test_household_admin_sees_only_their_places_in_the_dropdown(): void
    {
        $admin = User::factory()->create();
        $other = User::factory()->create();
        $household = $this->household($admin);
        NamiPlaceRegistration::create(['place_id' => '700', 'label' => 'My cabin', 'user_id' => $admin->id]);
        NamiPlaceRegistration::create(['place_id' => '701', 'label' => 'Someone else', 'user_id' => $other->id]);

        $this->actingAs($admin)->get(route('households.manage.sensors', $household))
            ->assertOk()
            ->assertSee('Choose your Nami Place')
            ->assertSee('My cabin')
            ->assertDontSee('Someone else')
            ->assertDontSee('Staff: link by Place ID');
    }

    public function test_user_without_registered_places_gets_guidance(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->get(route('households.manage.sensors', $this->household($admin)))
            ->assertOk()->assertSee('No Nami Place is registered for your account yet');
    }

    public function test_user_cannot_link_a_place_that_is_not_assigned_to_them(): void
    {
        Http::fake();
        $admin = User::factory()->create();
        $household = $this->household($admin);
        NamiPlaceRegistration::create(['place_id' => '800', 'label' => 'Not mine', 'user_id' => User::factory()->create()->id]);

        $this->actingAs($admin)->post(route('households.nami.link', $household), ['place_id' => '800'])
            ->assertSessionHasErrors('place_id');
        $this->actingAs($admin)->post(route('households.nami.link', $household), ['place_id' => '999'])
            ->assertSessionHasErrors('place_id');

        $this->assertNull($household->namiPlace()->first());
        Http::assertNothingSent();
    }

    public function test_a_place_already_linked_elsewhere_is_hidden_and_rejected(): void
    {
        Http::fake();
        $admin = User::factory()->create();
        $first = $this->household($admin, 'First');
        $second = $this->household($admin, 'Second');
        NamiPlaceRegistration::create(['place_id' => '900', 'label' => 'Shared ID', 'user_id' => $admin->id]);
        NamiPlace::create(['household_id' => $first->id, 'place_id' => '900', 'access_token' => 'x']);

        $this->actingAs($admin)->get(route('households.manage.sensors', $second))->assertDontSee('Shared ID');
        $this->actingAs($admin)->post(route('households.nami.link', $second), ['place_id' => '900'])
            ->assertSessionHasErrors('place_id');
        Http::assertNothingSent();
    }

    public function test_selected_place_links_through_nami(): void
    {
        Cache::flush();
        config(['nami.client_id' => 'id', 'nami.client_secret' => 'secret']);
        Http::fake([
            'https://app.nami.surf/oauth/token' => Http::response(['access_token' => 'svc', 'expires_in' => 3600]),
            'https://mangahume.nami.surf/commissioningv1/places/555' => Http::response([
                'place_id' => '555', 'access_token' => 'place-token', 'expires_in' => 86400,
            ]),
        ]);
        $admin = User::factory()->create();
        $household = $this->household($admin);
        NamiPlaceRegistration::create(['place_id' => '555', 'label' => 'Home', 'user_id' => $admin->id]);

        $this->actingAs($admin)->post(route('households.nami.link', $household), ['place_id' => '555'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('555', $household->namiPlace()->firstOrFail()->place_id);
    }

    public function test_staff_can_still_link_any_place_id(): void
    {
        Cache::flush();
        config(['nami.client_id' => 'id', 'nami.client_secret' => 'secret']);
        Http::fake([
            'https://app.nami.surf/oauth/token' => Http::response(['access_token' => 'svc', 'expires_in' => 3600]),
            'https://mangahume.nami.surf/commissioningv1/places/42' => Http::response([
                'place_id' => '42', 'access_token' => 'place-token', 'expires_in' => 86400,
            ]),
        ]);
        $staff = User::factory()->create(['is_staff' => true]);
        $household = $this->household($staff);

        $this->actingAs($staff)->get(route('households.manage.sensors', $household))->assertSee('Staff: link by Place ID');
        $this->actingAs($staff)->post(route('households.nami.link', $household), ['place_id' => '42'])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    private function household(User $admin, string $name = 'Home'): Household
    {
        $household = Household::create(['name' => $name, 'time_zone' => 'Europe/Oslo']);
        $household->users()->attach($admin, ['role' => 'admin']);

        return $household;
    }
}
