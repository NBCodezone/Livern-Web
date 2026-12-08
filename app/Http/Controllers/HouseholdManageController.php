<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateNamiPlaceRequest;
use App\Models\Household;
use App\Models\NamiPlaceRegistration;
use App\Services\NamiIntegrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/** Household management pages opened from the dashboard menu: home and sensors, family, alert settings. */
class HouseholdManageController extends Controller
{
    public function sensors(Request $request, Household $household): View
    {
        $role = $request->attributes->get('householdRole');
        $placeChoices = $role === 'admin' ? NamiPlaceRegistration::availableFor($request->user(), $household)->get() : collect();
        $devices = $household->devices()->orderBy('name')->get();

        return view('households.manage.sensors', compact('household', 'role', 'placeChoices', 'devices'));
    }

    public function family(Request $request, Household $household): View
    {
        $role = $request->attributes->get('householdRole');
        $members = $household->users()->orderBy('name')->get();
        $pendingInvites = $role === 'admin'
            ? $household->invitations()->whereNull('accepted_at')->where('expires_at', '>', now())->latest()->get()
            : collect();

        return view('households.manage.family', compact('household', 'role', 'members', 'pendingInvites'));
    }

    public function alerts(Request $request, Household $household): View
    {
        $role = $request->attributes->get('householdRole');
        $alerts = $household->alertRule;

        return view('households.manage.alerts', compact('household', 'role', 'alerts'));
    }

    /** Create a new Nami Place for this household (admins), then load its data straight away. */
    public function createPlace(CreateNamiPlaceRequest $request, Household $household, NamiIntegrationService $integration): RedirectResponse
    {
        try {
            $place = $integration->createPlace($household, $request->user(), $request->placeDetails());
        } catch (Throwable $exception) {
            Log::warning('Creating a Nami Place failed', ['household_id' => $household->id, 'error' => $exception->getMessage()]);

            return back()->withInput()->with('error', 'Nami could not create the place right now. Please try again in a few minutes.');
        }
        $integration->syncIfStale($household->fresh(), 0);

        return redirect()->route('households.manage.sensors', $household)
            ->with('status', "Your place \"{$place->name}\" was created (Place ID {$place->place_id}). Next, pair your devices.");
    }

    /** A Nami Setup App link and code for pairing devices with the household's place (admins, valid about 5 minutes). */
    public function pairingLink(Request $request, Household $household, NamiIntegrationService $integration): RedirectResponse
    {
        abort_unless($request->attributes->get('householdRole') === 'admin', 403);
        if (! $household->namiPlace) {
            return redirect()->route('households.manage.sensors', $household)->with('error', 'Create or link a Nami Place first.');
        }

        try {
            $pairing = $integration->pairingLink($household);
        } catch (Throwable $exception) {
            Log::warning('Creating a Nami pairing link failed', ['household_id' => $household->id, 'error' => $exception->getMessage()]);

            return redirect()->route('households.manage.sensors', $household)
                ->with('error', 'Nami could not create a pairing link right now. Please try again in a few minutes.');
        }

        return redirect()->route('households.manage.sensors', $household)->with('pairing', $pairing);
    }
}
