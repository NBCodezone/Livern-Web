<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One interval in which Nami detected rest (Rest Events History API). */
class RestEvent extends Model
{
    protected $fillable = ['household_id', 'nami_id', 'algorithm', 'source_key', 'started_at', 'ended_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}
