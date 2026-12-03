<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HouseholdEvent extends Model
{
    /** Normalised event types used by summaries, charts and alerts. */
    public const MOTION = 'motion';

    public const DOOR_OPEN = 'door_open';

    public const DOOR_CLOSED = 'door_closed';

    protected $fillable = [
        'household_id', 'device_id', 'source', 'external_id', 'event_type', 'occurred_at', 'payload',
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'payload' => 'array'];
    }

    public function scopeMotion(Builder $query): Builder
    {
        return $query->where('event_type', self::MOTION);
    }

    /** End of a motion interval when Nami reports one, otherwise its start. */
    public function activityEndsAt(): CarbonInterface
    {
        $ended = $this->payload['ended_at'] ?? null;
        if (is_string($ended) && strtotime($ended) !== false) {
            return Carbon::parse($ended)->utc();
        }

        return $this->occurred_at;
    }

    /**
     * Map a raw Nami event onto the normalised types. Raw payloads are kept unchanged.
     * Field names follow the Nami Push API notes; confirm against the live payloads.
     */
    public static function normaliseType(string $rawType, array $event): string
    {
        $state = is_array($event['state'] ?? null) ? $event['state'] : $event;

        if ($rawType === 'motion_state' || $rawType === 'motion') {
            return ($event['is_motion'] ?? $state['is_motion'] ?? true) ? self::MOTION : 'motion_end';
        }
        if ($rawType === 'device_state' && array_key_exists('open', $state)) {
            return $state['open'] ? self::DOOR_OPEN : self::DOOR_CLOSED;
        }

        return $rawType;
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
