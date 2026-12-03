<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NamiPlace extends Model
{
    protected $fillable = [
        'household_id', 'place_id', 'name', 'time_zone', 'access_token', 'refresh_token',
        'token_expires_at', 'last_sync_at', 'history_from',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'last_sync_at' => 'datetime',
            'history_from' => 'datetime',
        ];
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}
