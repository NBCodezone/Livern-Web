<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nami's rest result for one night (day = the morning it ends), per zone (v2) or WiDAR (v1). */
class RestInsight extends Model
{
    protected $fillable = [
        'household_id', 'day', 'algorithm', 'source_key', 'room_id', 'total_rest_minutes', 'interruptions',
        'went_to_bed_at', 'out_of_bed_at', 'nami_id', 'received_via',
    ];

    protected function casts(): array
    {
        return [
            'day' => 'date:Y-m-d',
            'went_to_bed_at' => 'datetime',
            'out_of_bed_at' => 'datetime',
            'total_rest_minutes' => 'integer',
            'interruptions' => 'integer',
        ];
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}
