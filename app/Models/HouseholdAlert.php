<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HouseholdAlert extends Model
{
    public const TYPES = [
        'morning_inactivity', 'night_door', 'prolonged_inactivity',
        'device_offline', 'device_reconnected', 'low_battery', 'daily_summary',
    ];

    protected $fillable = [
        'household_id', 'device_id', 'type', 'dedupe_key', 'title', 'body', 'data',
        'triggered_at', 'resolved_at', 'notified_at',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'triggered_at' => 'datetime',
            'resolved_at' => 'datetime',
            'notified_at' => 'datetime',
        ];
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
