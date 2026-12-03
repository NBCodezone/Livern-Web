<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Household;
use App\Models\HouseholdEvent;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/** Daily summaries and chart data, shared by the web portal, the mobile API and notifications. */
class ActivityService
{
    /** Summary of one local calendar day (defaults to today in the household's time zone). */
    public function dailySummary(Household $household, ?CarbonInterface $day = null): array
    {
        $tz = $household->time_zone;
        $start = ($day ? Carbon::parse($day->format('Y-m-d'), $tz) : now($tz))->startOfDay();
        $end = $start->copy()->addDay();

        $events = $household->events()
            ->with('device')
            ->where('occurred_at', '>=', $start->copy()->utc())
            ->where('occurred_at', '<', $end->copy()->utc())
            ->orderBy('occurred_at')
            ->get();

        $motion = $events->where('event_type', HouseholdEvent::MOTION);
        $doorOpenings = $events->where('event_type', HouseholdEvent::DOOR_OPEN);
        $hourly = array_fill(0, 24, 0);
        foreach ($motion as $event) {
            $hourly[(int) $event->occurred_at->copy()->timezone($tz)->format('G')]++;
        }
        $devices = $household->devices()->get();

        return [
            'date' => $start->toDateString(),
            'time_zone' => $tz,
            'event_count' => $events->count(),
            'motion_count' => $motion->count(),
            'door_open_count' => $doorOpenings->count(),
            'active_device_count' => $events->pluck('device_id')->filter()->unique()->count(),
            'first_activity_at' => $motion->first()?->occurred_at?->copy()->timezone($tz)->toIso8601String(),
            'last_activity_at' => $motion->last()?->activityEndsAt()->copy()->timezone($tz)->toIso8601String(),
            'hourly_motion' => $hourly,
            'offline_devices' => $devices->where('online', false)->map(fn (Device $d) => $d->name ?: $d->external_id)->values()->all(),
            'low_battery_devices' => $devices->filter(fn (Device $d) => ($d->state['low_battery'] ?? false) === true)
                ->map(fn (Device $d) => $d->name ?: $d->external_id)->values()->all(),
            'text' => $this->summaryText($events->count(), $motion, $doorOpenings->count(), $tz),
            'events' => $events,
        ];
    }

    /** Motion events per local day for the last $days days, oldest first. */
    public function dailyMotionCounts(Household $household, int $days = 7): array
    {
        $tz = $household->time_zone;
        $first = now($tz)->startOfDay()->subDays($days - 1);
        $counts = [];
        for ($i = 0; $i < $days; $i++) {
            $counts[$first->copy()->addDays($i)->toDateString()] = 0;
        }

        $household->events()->motion()
            ->where('occurred_at', '>=', $first->copy()->utc())
            ->pluck('occurred_at')
            ->each(function ($at) use (&$counts, $tz): void {
                $key = $at->copy()->timezone($tz)->toDateString();
                if (array_key_exists($key, $counts)) {
                    $counts[$key]++;
                }
            });

        return collect($counts)->map(fn (int $count, string $date) => ['date' => $date, 'motion_count' => $count])->values()->all();
    }

    /** Most recent moment any motion was seen, or null if none is stored. */
    public function lastActivityAt(Household $household): ?CarbonInterface
    {
        return $household->events()->motion()
            ->latest('occurred_at')
            ->limit(5)
            ->get()
            ->map(fn (HouseholdEvent $e) => $e->activityEndsAt())
            ->sort()
            ->last();
    }

    private function summaryText(int $total, $motion, int $doorOpenings, string $tz): string
    {
        if ($total === 0) {
            return 'No activity has been recorded today.';
        }
        $text = sprintf('%d motion event(s) and %d door opening(s) recorded.', $motion->count(), $doorOpenings);
        if ($motion->isNotEmpty()) {
            $text .= sprintf(
                ' First activity at %s, latest at %s.',
                $motion->first()->occurred_at->copy()->timezone($tz)->format('H:i'),
                $motion->last()->activityEndsAt()->copy()->timezone($tz)->format('H:i'),
            );
        }

        return $text;
    }
}
