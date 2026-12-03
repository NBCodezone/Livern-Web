<?php

namespace App\Http\Controllers;

use App\Http\Requests\AlertRulesRequest;
use App\Models\Household;
use App\Models\NamiPlaceRegistration;
use App\Services\ActivityService;
use App\Services\DeviceOverviewService;
use App\Services\InsightsService;
use App\Services\InvitationService;
use App\Services\NamiIntegrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class HouseholdController extends Controller
{
    public function create(): View
    {
        return view('households.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'time_zone' => ['required', 'timezone'],
        ]);

        $household = DB::transaction(function () use ($request, $data): Household {
            $household = Household::create($data);
            $household->users()->attach($request->user(), ['role' => 'admin']);

            return $household;
        });

        return redirect()->route('households.show', $household);
    }

    public function index(): View|RedirectResponse
    {
        $household = auth()->user()->households()->first();

        return $household
            ? redirect()->route('households.show', $household)
            : view('households.empty');
    }

    public function show(Household $household, ActivityService $activity, DeviceOverviewService $overview, InsightsService $insightsService, NamiIntegrationService $integration): View
    {
        // Loading screen: first visit (history not loaded yet) or saved data older than 10 minutes.
        $progress = $integration->progress($household);
        $needsLoading = $progress['linked'] && (! $progress['history_complete']
            || ! $progress['last_sync_at'] || now()->diffInSeconds($progress['last_sync_at'], true) > 600);
        $insightView = in_array(request('view'), InsightsService::VIEWS, true) ? (string) request('view') : 'day';
        $insightDate = $insightsService->date($household, request('date'));
        $insights = match ($insightView) {
            'week-activity' => $insightsService->weekActivity($household, $insightDate),
            'week-rest' => $insightsService->weekRest($household, $insightDate),
            default => $insightsService->day($household, $insightDate),
        };
        $range = array_key_exists((string) request('range'), DeviceOverviewService::RANGES) ? (string) request('range') : '24h';
        $zones = $overview->zones($household);
        $timeline = $overview->timeline($household, $range);
        $doorData = $overview->doors($household);
        $role = request()->attributes->get('householdRole');
        $events = $household->events()->with('device')->latest('occurred_at')->limit(30)->get();
        $devices = $household->devices()->orderBy('name')->get();
        $members = $household->users()->orderBy('name')->get();
        $alerts = $household->alertRule;
        $today = $activity->dailySummary($household);
        $todayEventsCount = $today['event_count'];
        $hourly = $today['hourly_motion'];
        $daily = $activity->dailyMotionCounts($household, 7);
        $recentAlerts = $household->alerts()->with('device')->latest('triggered_at')->limit(10)->get();
        $placeChoices = $role === 'admin' ? NamiPlaceRegistration::availableFor(request()->user(), $household)->get() : collect();

        return view('households.show', compact(
            'household', 'role', 'events', 'devices', 'members', 'alerts', 'todayEventsCount', 'hourly', 'daily', 'recentAlerts',
            'zones', 'timeline', 'doorData', 'placeChoices', 'insightView', 'insightDate', 'insights', 'progress', 'needsLoading',
        ));
    }

    public function invite(Request $request, Household $household, InvitationService $invitations): RedirectResponse
    {
        abort_unless($request->attributes->get('householdRole') === 'admin', 403);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', 'in:admin,viewer'],
        ]);
        $invitation = $invitations->invite($household, $request->user(), $data['email'], $data['role']);

        return back()->with('status', "Invitation sent to {$invitation->email}.");
    }

    public function invitation(string $token, InvitationService $invitations): View
    {
        $invitation = $invitations->findPending($token);

        return view('households.invitation', compact('invitation', 'token'));
    }

    public function acceptInvitation(Request $request, string $token, InvitationService $invitations): RedirectResponse
    {
        $household = $invitations->accept($token, $request->user());

        return redirect()->route('households.show', $household)->with('status', 'You joined the household.');
    }

    public function saveAlerts(AlertRulesRequest $request, Household $household): RedirectResponse
    {
        $household->alertRule()->updateOrCreate(
            ['household_id' => $household->id],
            [
                'rules' => $request->ruleValues(),
                'email_enabled' => $request->boolean('email_enabled'),
                'web_push_enabled' => $request->boolean('push_enabled'),
            ],
        );

        return back()->with('status', 'Alert settings saved. Alerts are checked every minute and sent to all household members.');
    }

    public function linkNami(Request $request, Household $household, NamiIntegrationService $integration): RedirectResponse
    {
        abort_unless($request->attributes->get('householdRole') === 'admin', 403);
        $data = $request->validate([
            'place_id' => [
                'required', 'string', 'max:120',
                Rule::unique('nami_places', 'place_id')->ignore($household->id, 'household_id'),
            ],
        ], ['place_id.unique' => 'This Nami Place is already linked to another household.']);

        // Staff may link any Place ID; everyone else picks one LIVERN registered for them.
        if (! $request->user()->is_staff
            && ! NamiPlaceRegistration::availableFor($request->user(), $household)->where('place_id', $data['place_id'])->exists()) {
            throw ValidationException::withMessages(['place_id' => 'Choose a Nami Place registered for your account.']);
        }

        $integration->linkPlace($household, $data['place_id']);
        $sync = $integration->syncIfStale($household->fresh(), 0);

        return back()->with('status', $sync['synced']
            ? 'Nami Place linked and synced. Devices and activity are now shown, and they update automatically.'
            : 'Nami Place linked. Devices and activity load automatically in a moment.');
    }

    /** Background sync from the page when the stored data is older than two minutes. Any member may trigger it. */
    public function autoSync(Household $household, NamiIntegrationService $integration): JsonResponse
    {
        return response()->json($integration->syncIfStale($household));
    }

    /**
     * Live mode for an open page: refreshes from Nami when the data is over 30 seconds old
     * (one sync at a time per household) and returns a version that changes with the data.
     */
    public function live(Request $request, Household $household, NamiIntegrationService $integration): JsonResponse
    {
        // fill=1 (loading screen): sync now and load a week of history per call until complete.
        $fill = $request->boolean('fill') && ! $integration->progress($household)['history_complete'];
        $sync = $fill
            ? $integration->syncIfStale($household, 0, NamiIntegrationService::LOADING_HISTORY_DAYS)
            : $integration->syncIfStale($household, NamiIntegrationService::LIVE_SYNC_AFTER_SECONDS);

        return response()->json(['version' => $household->fresh()->liveVersion()] + $sync
            + ['progress' => $integration->progress($household->fresh())]);
    }

    public function syncNami(Request $request, Household $household, NamiIntegrationService $integration): RedirectResponse
    {
        abort_unless($request->attributes->get('householdRole') === 'admin', 403);
        abort_unless($household->namiPlace, 422, 'Link a Nami Place first.');
        $count = $integration->sync($household);

        return back()->with('status', "Nami sync completed. {$count} event(s) added or updated.");
    }
}
