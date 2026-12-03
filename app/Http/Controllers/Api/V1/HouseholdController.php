<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AlertRulesRequest;
use App\Http\Resources\AlertResource;
use App\Http\Resources\DeviceResource;
use App\Http\Resources\EventResource;
use App\Http\Resources\HouseholdResource;
use App\Models\AlertRule;
use App\Models\Household;
use App\Services\ActivityService;
use App\Services\DeviceOverviewService;
use App\Services\InsightsService;
use App\Services\InvitationService;
use App\Services\NamiIntegrationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/** Household data for the mobile apps. Every {household} route is limited to its members. */
class HouseholdController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return HouseholdResource::collection($request->user()->households()->with('namiPlace')->orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'time_zone' => ['sometimes', 'timezone'],
        ]);
        $household = DB::transaction(function () use ($request, $data): Household {
            $household = Household::create($data + ['time_zone' => 'Europe/Oslo']);
            $household->users()->attach($request->user(), ['role' => 'admin']);

            return $household;
        });
        $request->attributes->set('householdRole', 'admin');

        return (new HouseholdResource($household))->response()->setStatusCode(201);
    }

    public function show(Request $request, Household $household, ActivityService $activity, DeviceOverviewService $overview): JsonResponse
    {
        $household->load('namiPlace');
        $summary = $activity->dailySummary($household);
        // Stale data is refreshed after this response; the app sees it on its next request.
        if ($household->namiPlace && (! $household->namiPlace->last_sync_at
            || $household->namiPlace->last_sync_at->lt(now()->subSeconds(NamiIntegrationService::AUTO_SYNC_AFTER_SECONDS)))) {
            dispatch(fn () => app(NamiIntegrationService::class)->syncIfStale($household))->afterResponse();
        }

        return response()->json([
            'household' => new HouseholdResource($household),
            'devices' => DeviceResource::collection($household->devices()->orderBy('name')->get()),
            'members' => $household->users()->orderBy('name')->get()->map(fn ($u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->pivot->role,
            ]),
            'today' => collect($summary)->except('events'),
            'last_activity_at' => $activity->lastActivityAt($household)?->toIso8601String(),
            'zones' => $overview->zones($household),
            'zones_updated_at' => $household->nami_zones_synced_at?->toIso8601String(),
            'doors' => $overview->doors($household)['doors'],
            'open_alerts' => AlertResource::collection(
                $household->alerts()->whereNull('resolved_at')->latest('triggered_at')->limit(20)->get()
            ),
        ]);
    }

    public function events(Request $request, Household $household): AnonymousResourceCollection
    {
        $data = $request->validate([
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
            'type' => ['sometimes', 'string', 'max:40'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);

        return EventResource::collection(
            $household->events()->with('device')
                ->when($data['from'] ?? null, fn ($q, $from) => $q->where('occurred_at', '>=', Carbon::parse($from)->utc()))
                ->when($data['to'] ?? null, fn ($q, $to) => $q->where('occurred_at', '<', Carbon::parse($to)->utc()))
                ->when($data['type'] ?? null, fn ($q, $type) => $q->where('event_type', $type))
                ->latest('occurred_at')
                ->paginate($data['per_page'] ?? 50)
        );
    }

    public function summary(Request $request, Household $household, ActivityService $activity): JsonResponse
    {
        $request->validate(['date' => ['sometimes', 'date_format:Y-m-d']]);
        $day = $request->filled('date') ? Carbon::parse($request->string('date'), $household->time_zone) : null;
        $summary = $activity->dailySummary($household, $day);

        return response()->json(collect($summary)->except('events')->put('events', EventResource::collection($summary['events'])));
    }

    /** Chart data: motion per hour today and per day for the last N days. */
    public function activity(Request $request, Household $household, ActivityService $activity): JsonResponse
    {
        $days = (int) ($request->validate(['days' => ['sometimes', 'integer', 'min:1', 'max:90']])['days'] ?? 7);

        return response()->json([
            'time_zone' => $household->time_zone,
            'hourly_motion_today' => $activity->dailySummary($household)['hourly_motion'],
            'daily_motion' => $activity->dailyMotionCounts($household, $days),
        ]);
    }

    /** Timeline lanes (motion, door open, offline) per zone and device. Query: range=6h|24h|7d. */
    public function timeline(Request $request, Household $household, DeviceOverviewService $overview): JsonResponse
    {
        $data = $request->validate(['range' => ['sometimes', 'in:'.implode(',', array_keys(DeviceOverviewService::RANGES))]]);

        return response()->json($overview->timeline($household, $data['range'] ?? '24h'));
    }

    /**
     * Refresh from Nami now (pull-to-refresh). Skips when the data is under two minutes old
     * or another sync is running. Any member may call it.
     */
    public function sync(Household $household, NamiIntegrationService $integration): JsonResponse
    {
        return response()->json($integration->syncIfStale($household));
    }

    /**
     * Activity and rest insights. Query: view=day|week-activity|week-rest|overview, date=YYYY-MM-DD
     * (household-local; default today). Week views cover the 7 days ending on date.
     */
    public function insights(Request $request, Household $household, InsightsService $insights): JsonResponse
    {
        $data = $request->validate([
            'view' => ['sometimes', 'in:'.implode(',', [...InsightsService::VIEWS, 'overview'])],
            'date' => ['sometimes', 'date_format:Y-m-d'],
        ]);
        $date = $insights->date($household, $data['date'] ?? null);

        return response()->json(match ($data['view'] ?? 'day') {
            'week-activity' => $insights->weekActivity($household, $date),
            'week-rest' => $insights->weekRest($household, $date),
            'overview' => $insights->overviewRow($household),
            default => $insights->day($household, $date),
        });
    }

    public function alerts(Request $request, Household $household): AnonymousResourceCollection
    {
        return AlertResource::collection(
            $household->alerts()
                ->when($request->boolean('open_only'), fn ($q) => $q->whereNull('resolved_at'))
                ->latest('triggered_at')
                ->paginate(min(100, max(1, (int) $request->input('per_page', 30))))
        );
    }

    public function alertRules(Household $household): JsonResponse
    {
        $rule = $household->alertRule;

        return response()->json($this->rulesPayload($rule));
    }

    public function updateAlertRules(AlertRulesRequest $request, Household $household): JsonResponse
    {
        $current = $household->alertRule;
        $rule = $household->alertRule()->updateOrCreate(['household_id' => $household->id], [
            'rules' => $request->ruleValues($current),
            'email_enabled' => $request->deliveryFlag('email_enabled', (bool) $current?->email_enabled),
            'web_push_enabled' => $request->deliveryFlag('push_enabled', (bool) $current?->web_push_enabled),
        ]);

        return response()->json($this->rulesPayload($rule));
    }

    public function invite(Request $request, Household $household, InvitationService $invitations): JsonResponse
    {
        abort_unless($request->attributes->get('householdRole') === 'admin', 403);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', 'in:admin,viewer'],
        ]);
        $invitation = $invitations->invite($household, $request->user(), $data['email'], $data['role']);

        return response()->json(['message' => "Invitation sent to {$invitation->email}."], 201);
    }

    public function acceptInvitation(Request $request, string $token, InvitationService $invitations): JsonResponse
    {
        $household = $invitations->accept($token, $request->user());

        return response()->json(['household_id' => $household->id, 'message' => 'You joined the household.']);
    }

    private function rulesPayload(?AlertRule $rule): array
    {
        return [
            'configured' => $rule !== null,
            'rules' => $rule ? $rule->settings() : AlertRule::DEFAULTS,
            'email_enabled' => (bool) $rule?->email_enabled,
            'push_enabled' => (bool) $rule?->web_push_enabled,
        ];
    }
}
