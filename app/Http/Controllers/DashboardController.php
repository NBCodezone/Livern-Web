<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Services\ActivityService;
use App\Services\InsightsService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(InsightsService $insights): View
    {
        $households = auth()->user()->households()->with('namiPlace')->orderBy('name')->get();
        $overview = $households->mapWithKeys(fn (Household $h) => [$h->id => $insights->overviewRow($h)]);

        return view('dashboard.index', compact('households', 'overview'));
    }

    public function dailySummary(Household $household, ActivityService $activity): View
    {
        $data = $activity->dailySummary($household);

        return view('households.summary', [
            'household' => $household,
            'events' => $data['events'],
            'summary' => $data['text'],
            'data' => $data,
        ]);
    }
}
