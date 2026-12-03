<?php

use App\Models\Device;
use App\Models\Household;
use App\Models\HouseholdEvent;
use App\Models\NamiPushReceipt;
use App\Models\User;
use App\Services\AlertEvaluator;
use App\Services\NamiIntegrationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('app:make-staff {email}', function (string $email): void {
    $user = User::where('email', strtolower($email))->firstOrFail();
    $user->forceFill(['is_staff' => true])->save();
    $this->info("Staff access granted to {$user->email}.");
})->purpose('Grant restricted LIVERN operations access to an existing user');

Artisan::command('app:make-super-admin {email} {--name=LIVERN Super Admin} {--revoke}', function (string $email): int {
    $email = strtolower($email);
    $user = User::where('email', $email)->first();

    if ($this->option('revoke')) {
        if (! $user) {
            $this->error("No account uses {$email}.");

            return 1;
        }
        $user->forceFill(['is_super_admin' => false])->save();
        $this->info("Super admin access removed from {$email} (staff access kept).");

        return 0;
    }

    $password = null;
    if (! $user) {
        // New account: generated password, shown once. Change it after the first sign-in.
        $password = Str::password(16, symbols: false);
        $user = new User(['name' => $this->option('name'), 'email' => $email, 'password' => $password]);
    }

    $user->forceFill([
        'is_staff' => true,
        'is_super_admin' => true,
        'email_verified_at' => $user->email_verified_at ?? now(),
    ])->save();

    $this->info("Super admin access granted to {$email}. Sign in at ".route('login').'; you land on the Nami console.');
    if ($password) {
        $this->warn("Password (shown once): {$password}");
    }

    return 0;
})->purpose('Create or promote a super admin (Nami console + operations access)');

Artisan::command('app:demo-events {email}', function (string $email): int {
    if (! app()->environment(['local', 'testing'])) {
        $this->error('Demo events may only be created in the local environment.');

        return self::FAILURE;
    }

    $user = User::where('email', strtolower($email))->firstOrFail();
    $household = $user->households()->first();
    if (! $household instanceof Household) {
        $this->error('The user does not belong to a household.');

        return self::FAILURE;
    }

    $tz = $household->time_zone;
    $now = now();

    // Zones as Nami's /v1/place reports them (status, alert mode, rooms) plus sensitivity.
    $household->update([
        'nami_zones' => [
            ['id' => 'demo-ground', 'name' => 'Ground Floor', 'alert_mode' => 'aware', 'is_motion' => true,
                'motion_since' => $now->copy()->subMinutes(5)->toIso8601String(), 'health' => 'healthy', 'sensitivity' => 7,
                'rooms' => [['id' => 'r1', 'name' => 'Living Room', 'type' => 'living_room'], ['id' => 'r2', 'name' => 'Kitchen', 'type' => 'kitchen']]],
            ['id' => 'demo-first', 'name' => 'First Floor', 'alert_mode' => 'relaxed', 'is_motion' => false,
                'motion_since' => $now->copy()->subMinutes(96)->toIso8601String(), 'health' => 'degraded', 'sensitivity' => 5,
                'rooms' => [['id' => 'r3', 'name' => 'Bedroom', 'type' => 'bedroom'], ['id' => 'r4', 'name' => 'Bathroom', 'type' => 'bathroom']]],
            ['id' => 'demo-annex', 'name' => 'Annex', 'alert_mode' => 'relaxed', 'is_motion' => null,
                'motion_since' => null, 'health' => 'unknown', 'sensitivity' => 6, 'rooms' => []],
        ],
        'nami_zones_synced_at' => $now,
    ]);

    $device = fn (string $id, string $name, string $type, string $zone, string $zoneName, string $room, ?bool $online, array $state) => Device::updateOrCreate(
        ['household_id' => $household->id, 'external_id' => $id],
        ['name' => $name, 'type' => $type, 'zone_external_id' => $zone, 'zone_name' => $zoneName, 'room_name' => $room,
            'online' => $online, 'state' => $state, 'state_checked_at' => $now],
    );
    $livingRoom = $device('demo-living-room', 'Living room motion', 'WiDAR', 'demo-ground', 'Ground Floor', 'Living Room', true, ['position_status' => 'optimal']);
    $frontDoor = $device('demo-front-door', 'Front door', 'ContactSwitch', 'demo-ground', 'Ground Floor', 'Living Room', true, ['open' => true, 'low_battery' => false]);
    $device('demo-sofa-plug', 'Behind the sofa', 'Outlet', 'demo-ground', 'Ground Floor', 'Living Room', true, ['on' => true]);
    $backDoor = $device('demo-back-door', 'Back door', 'ContactSwitch', 'demo-ground', 'Ground Floor', 'Kitchen', true, ['open' => false, 'low_battery' => true]);
    $device('demo-hallway-pir', 'Hallway motion', 'PassiveInfraRedSensor', 'demo-ground', 'Ground Floor', 'Kitchen', true, ['low_battery' => false]);
    $window = $device('demo-bedroom-window', 'Bedroom window', 'ContactSwitch', 'demo-first', 'First Floor', 'Bedroom', false, ['open' => false, 'low_battery' => false]);
    $device('demo-bedside-widar', 'Bedside WiDAR', 'WiDAR', 'demo-first', 'First Floor', 'Bedroom', true, ['position_status' => 'optimal']);

    // [device or null, external id, type, start (UTC), payload]
    $demo = [];
    $interval = fn ($at, int $minutes, array $extra = []) => $extra + [
        'is_motion' => true, 'health' => 'healthy',
        'started_at' => $at->copy()->utc()->toIso8601String(),
        'ended_at' => $at->copy()->addMinutes($minutes)->utc()->toIso8601String(),
    ];
    for ($day = 6; $day >= 0; $day--) {
        $midnight = now($tz)->startOfDay()->subDays($day);
        // Device motion (WiDAR in the living room): a week of daytime activity for the charts.
        foreach ([7, 8, 9, 11, 12, 13, 15, 17, 18, 19, 20, 21] as $i => $hour) {
            $at = $midnight->copy()->setTime($hour, ($i * 7 + $day * 11) % 60);
            if ($at->isFuture() || ($i + $day) % 4 === 0) {
                continue;
            }
            $demo[] = [$livingRoom, "demo-motion-{$day}-{$hour}", HouseholdEvent::MOTION, $at->copy()->utc(), $interval($at, 2 + ($i * 3 + $day) % 9)];
        }
        // Zone motion from the Wi-Fi sensing mesh (one lane per zone).
        foreach (['demo-ground' => 0, 'demo-first' => 17] as $zoneId => $offset) {
            for ($m = 6 * 60 + $offset; $m < 23 * 60; $m += 47 + ($m * 13 + $day * 7) % 50) {
                $at = $midnight->copy()->addMinutes($m);
                if ($at->isFuture()) {
                    break;
                }
                $demo[] = [null, "demo-zone-{$zoneId}-{$day}-{$m}", HouseholdEvent::MOTION, $at->copy()->utc(),
                    $interval($at, 3 + ($m + $day) % 14, ['zone_id' => $zoneId])];
            }
        }
        // Doors: front door every morning, back door every evening (open, then closed).
        foreach ([[$frontDoor, 8, 30, 6], [$backDoor, 18, 10, 3]] as [$door, $h, $min, $openFor]) {
            $at = $midnight->copy()->setTime($h, $min);
            if (! $at->isFuture()) {
                $demo[] = [$door, "demo-open-{$door->id}-{$day}", HouseholdEvent::DOOR_OPEN, $at->copy()->utc(), ['state' => ['open' => true]]];
                $demo[] = [$door, "demo-close-{$door->id}-{$day}", HouseholdEvent::DOOR_CLOSED, $at->copy()->addMinutes($openFor)->utc(), ['state' => ['open' => false]]];
            }
        }
    }
    // Right now: front door open for 12 minutes, bedroom window offline for 20, first-floor sensing degraded.
    $demo[] = [$frontDoor, 'demo-open-now', HouseholdEvent::DOOR_OPEN, $now->copy()->subMinutes(12), ['state' => ['open' => true]]];
    $demo[] = [$window, 'demo-offline-now', 'device_offline', $now->copy()->subMinutes(20), ['online' => false]];
    $demo[] = [null, 'demo-degraded-now', 'sensing_state', $now->copy()->subMinutes(90),
        ['zone_id' => 'demo-first', 'is_motion' => false, 'health' => 'degraded', 'is_current' => true, 'started_at' => $now->copy()->subMinutes(90)->toIso8601String()]];

    foreach ($demo as [$target, $externalId, $type, $occurredAt, $payload]) {
        HouseholdEvent::firstOrCreate(
            ['household_id' => $household->id, 'source' => 'demo', 'external_id' => $externalId],
            [
                'device_id' => $target?->id,
                'event_type' => $type,
                'occurred_at' => $occurredAt,
                'payload' => $payload,
            ],
        );
    }

    $this->info("Synthetic dashboard events added to {$household->name}.");

    return self::SUCCESS;
})->purpose('Add synthetic dashboard events to a household in the local environment');

Artisan::command('app:nami-sync {--household= : Only sync this household ID} {--days=0 : Backfill this many days of motion history (Nami keeps ~90)}', function (NamiIntegrationService $integration): int {
    $days = min(90, max(0, (int) $this->option('days')));
    $households = Household::whereHas('namiPlace')
        ->when($this->option('household'), fn ($query, $id) => $query->whereKey($id))
        ->get();
    $failed = 0;

    foreach ($households as $household) {
        // Same lock as the automatic sync on sign-in and page views, so they never run together.
        $lock = Cache::lock('nami-sync:'.$household->id, 900);
        try {
            $lock->block(60);
            if ($days > 0) {
                // One-day windows keep each request under the client's page limit.
                $saved = 0;
                for ($day = $days; $day > 0; $day--) {
                    $saved += $integration->sync(
                        $household,
                        now()->subDays($day)->timestamp,
                        now()->subDays($day - 1)->timestamp,
                    );
                }
            } else {
                $saved = $integration->sync($household);
            }
            $this->info("Household {$household->id}: {$saved} new event(s).");
        } catch (Throwable $exception) {
            $failed++;
            Log::error('Nami sync failed.', ['household_id' => $household->id, 'error' => $exception->getMessage()]);
            $this->error("Household {$household->id}: {$exception->getMessage()}");
        } finally {
            $lock->release();
        }
    }

    return $failed > 0 ? self::FAILURE : self::SUCCESS;
})->purpose('Reconcile Nami devices and motion history for linked households');

// Keeps every linked household up to date (plus automatic syncs on sign-in and page views).
// Requires the scheduler: php artisan schedule:work locally, cron in production. NAMI_SYNC_EVERY_MINUTES (1-30, default 5).
Schedule::command('app:nami-sync')
    ->cron('*/'.max(1, min(30, (int) config('nami.sync_every_minutes', 5))).' * * * *')
    ->withoutOverlapping();

Artisan::command('app:evaluate-alerts {--household= : Only evaluate this household ID}', function (AlertEvaluator $evaluator): int {
    $households = Household::whereHas('alertRule')
        ->with(['alertRule', 'devices', 'users'])
        ->when($this->option('household'), fn ($query, $id) => $query->whereKey($id))
        ->get();
    $total = 0;
    foreach ($households as $household) {
        try {
            $total += count($evaluator->evaluate($household));
        } catch (Throwable $exception) {
            Log::error('Alert evaluation failed.', ['household_id' => $household->id, 'error' => $exception->getMessage()]);
            $this->error("Household {$household->id}: {$exception->getMessage()}");
        }
    }
    $this->info("{$total} new alert(s).");

    return self::SUCCESS;
})->purpose('Check alert rules (inactivity, night door, offline, battery, daily summary) and send notifications');

Schedule::command('app:evaluate-alerts')->everyMinute()->withoutOverlapping();

// Remove expired mobile-app tokens.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Nami push receipts are kept 30 days (retries and audit).
Schedule::command('model:prune', ['--model' => [NamiPushReceipt::class]])->daily();
