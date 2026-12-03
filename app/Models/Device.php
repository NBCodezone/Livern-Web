<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Device extends Model
{
    protected $fillable = [
        'household_id', 'external_id', 'name', 'type', 'zone_external_id', 'zone_name', 'room_name',
        'online', 'state', 'state_checked_at',
    ];

    protected function casts(): array
    {
        return ['state' => 'array', 'online' => 'boolean', 'state_checked_at' => 'datetime'];
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(HouseholdEvent::class);
    }
}
