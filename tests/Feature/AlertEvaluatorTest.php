<?php

namespace Tests\Feature;

use App\Models\AlertRule;
use App\Models\Device;
use App\Models\Household;
use App\Models\HouseholdEvent;
use App\Models\User;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\HouseholdAlertNotification;
use App\Services\AlertEvaluator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AlertEvaluatorTest extends TestCase
{
    use RefreshDatabase;

    private Household $household;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->user = User::factory()->create();
        $this->household = Household::create(['name' => 'Alert home', 'time_zone' => 'Europe/Oslo']);
        $this->household->users()->attach($this->user, ['role' => 'admin']);
    }

    public function test_no_rules_means_no_alerts(): void
    {
        $this->assertSame([], $this->evaluate('2026-11-30 10:00'));
    }

    public function test_morning_inactivity_fires_once_and_is_emailed(): void
    {
        $this->rules(['email_enabled' => true]);
        $this->motion('2026-11-29 18:00'); // proves sensors work

        $this->assertNotContains('morning_inactivity', $this->types('2026-11-30 07:59'));
        $this->assertContains('morning_inactivity', $this->types('2026-11-30 08:01'));
        $this->assertNotContains('morning_inactivity', $this->types('2026-11-30 08:05')); // deduplicated

        Notification::assertSentTo($this->user, HouseholdAlertNotification::class,
            fn ($n, array $channels) => $n->alert->type === 'morning_inactivity' && $channels === ['mail']);
    }

    public function test_morning_motion_prevents_the_alert(): void
    {
        $this->rules();
        $this->motion('2026-11-30 07:10');

        $this->assertNotContains('morning_inactivity', $this->types('2026-11-30 08:01'));
    }

    public function test_door_opened_at_night_alerts_but_daytime_does_not(): void
    {
        $this->rules();
        $door = $this->device(['type' => 'ContactSwitch', 'name' => 'Front door']);
        $this->event(HouseholdEvent::DOOR_OPEN, '2026-11-30 13:00', $door);
        $this->assertNotContains('night_door', $this->types('2026-11-30 13:01'));

        $this->event(HouseholdEvent::DOOR_OPEN, '2026-11-30 23:30', $door);
        $alerts = collect($this->evaluate('2026-11-30 23:31'))->where('type', 'night_door')->values();
        $this->assertCount(1, $alerts);
        $this->assertStringContainsString('Front door', $alerts[0]->body);
    }

    public function test_prolonged_inactivity_during_the_day(): void
    {
        $this->rules(['prolonged_inactivity_minutes' => 120]);
        $this->motion('2026-11-30 10:00');

        $this->assertNotContains('prolonged_inactivity', $this->types('2026-11-30 11:30'));
        $this->assertContains('prolonged_inactivity', $this->types('2026-11-30 12:05'));
        $this->assertNotContains('prolonged_inactivity', $this->types('2026-11-30 13:00'));
    }

    public function test_a_normal_night_does_not_count_as_prolonged_inactivity(): void
    {
        $this->rules(['prolonged_inactivity_minutes' => 120, 'night_end' => '06:00', 'morning_inactivity_enabled' => false]);
        $this->motion('2026-11-29 22:00');

        $this->assertNotContains('prolonged_inactivity', $this->types('2026-11-30 06:05'));
        $this->assertNotContains('prolonged_inactivity', $this->types('2026-11-30 07:55'));
        $this->assertContains('prolonged_inactivity', $this->types('2026-11-30 08:01'));
    }

    public function test_morning_check_and_prolonged_inactivity_do_not_double_alert(): void
    {
        $this->rules(['prolonged_inactivity_minutes' => 120, 'morning_inactivity_time' => '08:00']);
        $this->motion('2026-11-29 22:00');

        $types = $this->types('2026-11-30 08:01');
        $this->assertContains('morning_inactivity', $types);
        $this->assertNotContains('prolonged_inactivity', $types);
    }

    public function test_offline_then_reconnect_and_low_battery(): void
    {
        $this->rules();
        $device = $this->device(['online' => false, 'state' => ['low_battery' => true]]);

        $types = $this->types('2026-11-30 12:00');
        $this->assertContains('device_offline', $types);
        $this->assertContains('low_battery', $types);
        $this->assertSame([], array_values(array_diff($this->types('2026-11-30 12:01'), ['prolonged_inactivity'])));

        $device->update(['online' => true, 'state' => ['low_battery' => false]]);
        $this->assertContains('device_reconnected', $this->types('2026-11-30 12:30'));
        $this->assertSame(0, $this->household->alerts()->whereIn('type', ['device_offline', 'low_battery'])->whereNull('resolved_at')->count());
    }

    public function test_daily_summary_is_sent_once_after_the_configured_time(): void
    {
        $this->rules(['daily_summary_time' => '20:00', 'push_enabled' => true]);
        $this->motion('2026-11-30 09:00');

        $this->assertNotContains('daily_summary', $this->types('2026-11-30 19:59'));
        $this->assertContains('daily_summary', $this->types('2026-11-30 20:00'));
        $this->assertNotContains('daily_summary', $this->types('2026-11-30 21:00'));

        $summary = $this->household->alerts()->where('type', 'daily_summary')->first();
        $this->assertSame(1, $summary->data['motion_count']);
        Notification::assertSentTo($this->user, HouseholdAlertNotification::class,
            fn ($n, array $channels) => $n->alert->type === 'daily_summary' && $channels === [FcmChannel::class]);
    }

    public function test_scheduled_command_runs(): void
    {
        $this->rules();
        $this->artisan('app:evaluate-alerts')->assertSuccessful();
    }

    private function rules(array $overrides = []): void
    {
        $this->household->alertRule()->create([
            'rules' => array_replace(AlertRule::DEFAULTS, array_diff_key($overrides, ['email_enabled' => 1, 'push_enabled' => 1])),
            'email_enabled' => $overrides['email_enabled'] ?? false,
            'web_push_enabled' => $overrides['push_enabled'] ?? false,
        ]);
    }

    private function local(string $time): Carbon
    {
        return Carbon::parse($time, 'Europe/Oslo')->utc();
    }

    private function evaluate(string $time): array
    {
        return app(AlertEvaluator::class)->evaluate($this->household->fresh(['alertRule', 'devices', 'users']), $this->local($time));
    }

    private function types(string $time): array
    {
        return array_map(fn ($a) => $a->type, $this->evaluate($time));
    }

    private function motion(string $time): void
    {
        $this->event(HouseholdEvent::MOTION, $time);
    }

    private function event(string $type, string $time, ?Device $device = null): void
    {
        $this->household->events()->create([
            'device_id' => $device?->id, 'source' => 'test', 'external_id' => uniqid('', true),
            'event_type' => $type, 'occurred_at' => $this->local($time), 'payload' => [],
        ]);
    }

    private function device(array $attributes): Device
    {
        return $this->household->devices()->create($attributes + ['external_id' => uniqid('d', true), 'name' => 'Sensor', 'online' => true]);
    }
}
