<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\Household;
use App\Models\HouseholdEvent;
use App\Models\NamiPlaceRegistration;
use App\Models\User;
use App\Services\NamiWebhookMonitor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(NamiWebhookMonitor $webhookMonitor): View
    {
        return view('admin.index', [
            'webhook' => $webhookMonitor->summary(),
            'householdCount' => Household::count(),
            'userCount' => User::count(),
            'eventCount' => HouseholdEvent::count(),
            'offlineDeviceCount' => Device::where('online', false)->count(),
            'households' => Household::with(['namiPlace'])
                ->withCount([
                    'users',
                    'events',
                    'devices',
                    'devices as offline_devices_count' => fn ($query) => $query->where('online', false),
                ])
                ->latest()
                ->limit(50)
                ->get(),
            'recentEvents' => HouseholdEvent::with(['household', 'device'])->latest('occurred_at')->limit(20)->get(),
            'registrations' => NamiPlaceRegistration::with(['user', 'linkedPlace.household'])->orderBy('label')->get(),
            'accountEmails' => User::orderBy('email')->pluck('email'),
        ]);
    }

    public function storePlace(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'place_id' => ['required', 'string', 'max:120', Rule::unique('nami_place_registrations', 'place_id')],
            'label' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', Rule::exists('users', 'email')],
        ], [
            'place_id.unique' => 'This Place ID is already registered.',
            'email.exists' => 'No LIVERN account uses that email. Ask the user to register first.',
        ]);

        NamiPlaceRegistration::create([
            'place_id' => trim($data['place_id']),
            'label' => $data['label'],
            'user_id' => $this->userIdFor($data['email'] ?? null),
            'created_by' => $request->user()->id,
        ]);

        return back()->with('status', 'Nami Place registered. The assigned user can now select it on their household page.');
    }

    public function assignPlace(Request $request, NamiPlaceRegistration $registration): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'email', Rule::exists('users', 'email')],
        ], ['email.exists' => 'No LIVERN account uses that email.']);

        $registration->update(['user_id' => $this->userIdFor($data['email'] ?? null)]);

        return back()->with('status', "Assignment for “{$registration->label}” updated.");
    }

    public function destroyPlace(NamiPlaceRegistration $registration): RedirectResponse
    {
        if ($registration->linkedPlace()->exists()) {
            return back()->with('error', 'This place is linked to a household and cannot be removed from the list.');
        }

        $registration->delete();

        return back()->with('status', 'Nami Place removed from the list.');
    }

    private function userIdFor(?string $email): ?int
    {
        return $email ? User::where('email', $email)->value('id') : null;
    }
}
