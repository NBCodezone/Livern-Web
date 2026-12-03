<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A Nami Place ID registered by LIVERN staff and assigned to one account. */
class NamiPlaceRegistration extends Model
{
    protected $fillable = ['place_id', 'label', 'user_id', 'created_by'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The household that has linked this place, if any. */
    public function linkedPlace(): HasOne
    {
        return $this->hasOne(NamiPlace::class, 'place_id', 'place_id');
    }

    /** Places assigned to the user that no other household has linked yet. */
    public function scopeAvailableFor(Builder $query, User $user, ?Household $household = null): Builder
    {
        return $query->where('user_id', $user->id)
            ->whereNotIn('place_id', NamiPlace::query()
                ->when($household, fn ($q) => $q->where('household_id', '!=', $household->id))
                ->select('place_id'))
            ->orderBy('label');
    }
}
