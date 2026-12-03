<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** A verified Nami Push API delivery (one per jti). */
class NamiPushReceipt extends Model
{
    use MassPrunable;

    protected $fillable = ['jti', 'event_type', 'place_id', 'household_id', 'event_time', 'payload', 'outcome'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'event_time' => 'datetime'];
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(30));
    }
}
