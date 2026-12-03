<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Household;
use App\Models\HouseholdAlert;
use App\Models\HouseholdEvent;
use App\Notifications\HouseholdAlertNotification;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Checks a household's alert rules and records/sends alerts.
 * Every alert has a dedupe key, so running this every minute never sends the same alert twice.
 * Households without saved alert rules are skipped.
 */
class AlertEvaluator
{
    /** Night door events older than this are history (e.g. a backfill), not live alerts. */
    private const LIVE_EVENT_MINUTES = 60;

    public function __construct(private readonly ActivityService $activity) {}

    /** @return list<HouseholdAlert> alerts created in this run */
    public function evaluate(Household $household, ?CarbonInterface $now = null): array
    {
        $rule = $household->alertRule;
        if (! $rule) {
            return [];
        }
        $now = ($now ?? now())->copy()->utc();
        $local = $now->copy()->timezone($household->time_zone);
        $s = $rule->settings();
        $created = [];

        if ($s['morning_inactivity_enabled']) {
            $created[] = $this->morningInactivity($household, $s, $local);
        }
        if ($s['night_door_enabled']) {
            array_push($created, ...$this->nightDoor($household, $s, $now));
        }
        if ($s['prolonged_inactivity_enabled']) {
            $created[] = $this->prolongedInactivity($household, $s, $now, $local);
        }
        if ($s['offline_alerts']) {
            array_push($created, ...$this->offline($household, $now));
        }
        if ($s['low_battery_alerts']) {
            array_push($created, ...$this->lowBattery($household, $now));
        }
        if ($s['daily_summary_enabled']) {
            $created[] = $this->dailySummary($household, $s, $local);
        }

        $created = array_values(array_filter($created));
        foreach ($created as $alert) {
            $this->deliver($alert);
        }

        return $created;
    }

    private function morningInactivity(Household $household, array $s, CarbonInterface $local): ?HouseholdAlert
    {
        $checkAt = $local->copy()->setTimeFromTimeString($s['morning_inactivity_time']);
        if ($local->lt($checkAt) || ! $this->hasRecentMotionHistory($household, $local)) {
            return null;
        }
        $windowStart = $local->copy()->setTimeFromTimeString($s['night_end']);
        if ($windowStart->gte($checkAt)) {
            $windowStart = $local->copy()->startOfDay();
        }
        $moved = $household->events()->motion()
            ->where('occurred_at', '>=', $windowStart->copy()->utc())
            ->where('occurred_at', '<=', $local->copy()->utc())
            ->exists();
        if ($moved) {
            return null;
        }

        return $this->record($household, 'morning_inactivity', 'morning:'.$local->toDateString(), [
            'title' => 'No morning activity',
            'body' => sprintf('No movement has been detected since %s this morning.', $windowStart->format('H:i')),
            'triggered_at' => $local->copy()->utc(),
        ]);
    }

    /** @return list<HouseholdAlert> */
    private function nightDoor(Household $household, array $s, CarbonInterface $now): array
    {
        $alerts = [];
        $events = $household->events()->with('device')
            ->where('event_type', HouseholdEvent::DOOR_OPEN)
            ->where('occurred_at', '>=', $now->copy()->subMinutes(self::LIVE_EVENT_MINUTES))
            ->get();
        foreach ($events as $event) {
            $at = $event->occurred_at->copy()->timezone($household->time_zone);
            if (! $this->isNight($at, $s['night_start'], $s['night_end'])) {
                continue;
            }
            $name = $event->device?->name ?: 'A door';
            $alerts[] = $this->record($household, 'night_door', 'door:'.$event->id, [
                'device_id' => $event->device_id,
                'title' => 'Door opened at night',
                'body' => sprintf('%s was opened at %s.', $name, $at->format('H:i')),
                'triggered_at' => $event->occurred_at,
                'data' => ['event_id' => $event->id],
            ]);
        }

        return $alerts;
    }

    private function prolongedInactivity(Household $household, array $s, CarbonInterface $now, CarbonInterface $local): ?HouseholdAlert
    {
        if ($this->isNight($local, $s['night_start'], $s['night_end'])) {
            return null;
        }
        $last = $this->activity->lastActivityAt($household);
        if (! $last) {
            return null;
        }
        // Sleeping through the night is not inactivity: count from the end of night-time at the earliest.
        $nightEnd = $local->copy()->setTimeFromTimeString($s['night_end']);
        if ($nightEnd->gt($local)) {
            $nightEnd->subDay();
        }
        if (! $last->gt($nightEnd) && $s['morning_inactivity_enabled']) {
            return null; // no movement since night-time ended: the morning check reports this
        }
        $since = $last->gt($nightEnd) ? $last->copy() : $nightEnd->copy()->utc();
        $minutes = (int) $s['prolonged_inactivity_minutes'];
        if ($since->diffInMinutes($now) < $minutes) {
            return null;
        }

        return $this->record($household, 'prolonged_inactivity', 'inactivity:'.$since->timestamp, [
            'title' => 'No activity for a long time',
            'body' => sprintf('No movement has been detected since %s (over %d minutes).',
                $since->copy()->timezone($household->time_zone)->format('H:i'), $minutes),
            'triggered_at' => $now,
            'data' => ['last_activity_at' => $last->toIso8601String()],
        ]);
    }

    /** @return list<HouseholdAlert> offline alerts, and a reconnect alert when a device comes back */
    private function offline(Household $household, CarbonInterface $now): array
    {
        $alerts = [];
        foreach ($household->devices as $device) {
            $open = $this->openAlert($household, $device, 'device_offline');
            if ($device->online === false && ! $open) {
                $alerts[] = $this->record($household, 'device_offline', "offline:{$device->id}:{$now->timestamp}", [
                    'device_id' => $device->id,
                    'title' => 'Device offline',
                    'body' => sprintf('%s is offline.', $this->deviceName($device)),
                    'triggered_at' => $now,
                ]);
            } elseif ($device->online === true && $open) {
                $open->update(['resolved_at' => $now]);
                $alerts[] = $this->record($household, 'device_reconnected', "reconnect:{$open->id}", [
                    'device_id' => $device->id,
                    'title' => 'Device back online',
                    'body' => sprintf('%s has reconnected.', $this->deviceName($device)),
                    'triggered_at' => $now,
                    'resolved_at' => $now,
                ]);
            }
        }

        return $alerts;
    }

    /** @return list<HouseholdAlert> */
    private function lowBattery(Household $household, CarbonInterface $now): array
    {
        $alerts = [];
        foreach ($household->devices as $device) {
            $low = ($device->state['low_battery'] ?? false) === true;
            $open = $this->openAlert($household, $device, 'low_battery');
            if ($low && ! $open) {
                $alerts[] = $this->record($household, 'low_battery', "battery:{$device->id}:{$now->timestamp}", [
                    'device_id' => $device->id,
                    'title' => 'Low battery',
                    'body' => sprintf('%s has a low battery.', $this->deviceName($device)),
                    'triggered_at' => $now,
                ]);
            } elseif (! $low && $open) {
                $open->update(['resolved_at' => $now]);
            }
        }

        return $alerts;
    }

    private function dailySummary(Household $household, array $s, CarbonInterface $local): ?HouseholdAlert
    {
        if ($local->lt($local->copy()->setTimeFromTimeString($s['daily_summary_time']))) {
            return null;
        }
        $key = 'summary:'.$local->toDateString();
        if ($household->alerts()->where('dedupe_key', $key)->exists()) {
            return null;
        }
        $summary = $this->activity->dailySummary($household, $local);

        return $this->record($household, 'daily_summary', $key, [
            'title' => 'Daily summary',
            'body' => $summary['text'],
            'triggered_at' => $local->copy()->utc(),
            'resolved_at' => $local->copy()->utc(),
            'data' => collect($summary)->except(['events', 'text'])->all(),
        ]);
    }

    /** Creates the alert unless its dedupe key already exists. Returns null for duplicates. */
    private function record(Household $household, string $type, string $key, array $attributes): ?HouseholdAlert
    {
        if ($household->alerts()->where('dedupe_key', $key)->exists()) {
            return null;
        }

        try {
            return $household->alerts()->create($attributes + ['type' => $type, 'dedupe_key' => $key]);
        } catch (UniqueConstraintViolationException) {
            return null; // another run created it first
        }
    }

    private function deliver(HouseholdAlert $alert): void
    {
        try {
            Notification::send($alert->household->users, new HouseholdAlertNotification($alert));
            $alert->update(['notified_at' => now()]);
        } catch (\Throwable $exception) {
            // The alert stays recorded and visible in the app even if delivery fails.
            Log::error('Alert delivery failed.', ['alert_id' => $alert->id, 'error' => $exception->getMessage()]);
        }
    }

    private function openAlert(Household $household, Device $device, string $type): ?HouseholdAlert
    {
        return $household->alerts()->where('type', $type)->where('device_id', $device->id)->whereNull('resolved_at')->first();
    }

    /** Morning alerts need proof the sensors work: some motion in the previous 7 days. */
    private function hasRecentMotionHistory(Household $household, CarbonInterface $local): bool
    {
        return $household->events()->motion()
            ->where('occurred_at', '>=', $local->copy()->subDays(7)->utc())
            ->exists();
    }

    private function isNight(CarbonInterface $local, string $start, string $end): bool
    {
        $time = $local->format('H:i');

        return $start <= $end
            ? $time >= $start && $time < $end
            : $time >= $start || $time < $end; // window crosses midnight
    }

    private function deviceName(Device $device): string
    {
        return $device->name ?: 'Device '.$device->external_id;
    }
}
