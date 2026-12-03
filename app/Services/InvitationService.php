<?php

namespace App\Services;

use App\Models\Household;
use App\Models\HouseholdInvitation;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Family invitations, shared by the web portal and the mobile API. */
class InvitationService
{
    public function invite(Household $household, User $inviter, string $email, string $role): HouseholdInvitation
    {
        $email = Str::lower($email);
        if ($household->users()->where('email', $email)->exists()) {
            throw new HttpException(422, 'This person is already a household member.');
        }

        $token = Str::random(64);
        $invitation = HouseholdInvitation::updateOrCreate(
            ['household_id' => $household->id, 'email' => $email, 'accepted_at' => null],
            [
                'invited_by' => $inviter->id,
                'role' => $role,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(7),
            ],
        );
        $url = route('invitations.show', ['token' => $token]);

        Mail::raw(
            "You have been invited to join {$household->name} on LIVERN. Sign in with this email address to accept: {$url}\n\n"
            ."In the LIVERN app, use this invitation code: {$token}\n\nThis invitation expires in 7 days.",
            fn ($message) => $message->to($email)->subject("Invitation to {$household->name} on LIVERN"),
        );

        return $invitation;
    }

    public function findPending(string $token): HouseholdInvitation
    {
        return HouseholdInvitation::with('household')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->firstOrFail();
    }

    public function accept(string $token, User $user): Household
    {
        $invitation = $this->findPending($token);
        if (Str::lower($user->email) !== Str::lower($invitation->email)) {
            throw new HttpException(403, 'Sign in with the invited email address to accept this invitation.');
        }
        $invitation->household->users()->syncWithoutDetaching([$user->id => ['role' => $invitation->role]]);
        $invitation->update(['accepted_at' => now()]);

        return $invitation->household;
    }
}
