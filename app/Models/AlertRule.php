<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertRule extends Model
{
    /** Defaults used until LIVERN confirms the final thresholds. */
    public const DEFAULTS = [
        'morning_inactivity_enabled' => true,
        'morning_inactivity_time' => '08:00',
        'night_door_enabled' => true,
        'night_start' => '22:00',
        'night_end' => '06:00',
        'prolonged_inactivity_enabled' => true,
        'prolonged_inactivity_minutes' => 120,
        'offline_alerts' => true,
        'low_battery_alerts' => true,
        'daily_summary_enabled' => true,
        'daily_summary_time' => '20:00',
    ];

    protected $fillable = ['household_id', 'rules', 'email_enabled', 'web_push_enabled'];

    protected function casts(): array
    {
        return ['rules' => 'array', 'email_enabled' => 'boolean', 'web_push_enabled' => 'boolean'];
    }

    /** Saved rules merged over the defaults. */
    public function settings(): array
    {
        return array_replace(self::DEFAULTS, $this->rules ?? []);
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}
