<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Services\DeviceOverviewService;
use App\Services\InsightsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Full lists behind the dashboard's "Show more" buttons (the dashboard shows the latest 5). */
class HouseholdListController extends Controller
{
    public const PER_PAGE = 25;

    public function activity(Request $request, Household $household): View
    {
        $events = $household->events()->with('device')->latest('occurred_at')->paginate(self::PER_PAGE);
        $zoneNames = collect($household->nami_zones ?? [])->pluck('name', 'id');

        return view('households.lists.activity', [
            'household' => $household,
            'role' => $request->attributes->get('householdRole'),
            'events' => $events,
            'zoneNames' => $zoneNames,
        ]);
    }

    public function alerts(Request $request, Household $household): View
    {
        return view('households.lists.alerts', [
            'household' => $household,
            'role' => $request->attributes->get('householdRole'),
            'alerts' => $household->alerts()->with('device')->latest('triggered_at')->paginate(self::PER_PAGE),
        ]);
    }

    public function devices(Request $request, Household $household, DeviceOverviewService $overview): View
    {
        return view('households.lists.devices', [
            'household' => $household,
            'role' => $request->attributes->get('householdRole'),
            'doorData' => $overview->doors($household),
        ]);
    }

    public function doorHistory(Request $request, Household $household, InsightsService $insights): View
    {
        $date = $insights->date($household, $request->query('date'));
        $day = $insights->day($household, $date);

        return view('households.lists.door-history', [
            'household' => $household,
            'role' => $request->attributes->get('householdRole'),
            'date' => $date,
            'label' => $day['label'] ?? $date->format('D j M'),
            'rows' => $day['door_history'] ?? [],
        ]);
    }
}
