<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Household extends Model
{
    protected $fillable = ['name', 'time_zone', 'nami_zones', 'nami_zones_synced_at'];

    protected function casts(): array
    {
        return ['nami_zones' => 'array', 'nami_zones_synced_at' => 'datetime'];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(HouseholdInvitation::class);
    }

    public function namiPlace(): HasOne
    {
        return $this->hasOne(NamiPlace::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(HouseholdEvent::class);
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(HouseholdAlert::class);
    }

    public function alertRule(): HasOne
    {
        return $this->hasOne(AlertRule::class);
    }

    /**
     * Changes whenever something shown on the dashboard changes (new or updated events,
     * device state, zone status, alerts), so open pages only refresh when there is news.
     */
    public function liveVersion(): string
    {
        $events = $this->events()->selectRaw('count(*) as n, max(updated_at) as u, max(id) as m')->first();
        $alerts = $this->alerts()->selectRaw('count(*) as n, max(updated_at) as u')->first();
        $devices = $this->devices()->orderBy('id')->get(['id', 'online', 'state', 'name', 'zone_name', 'room_name'])
            ->map(fn (Device $d) => [$d->id, $d->online, $d->state, $d->name, $d->zone_name, $d->room_name]);
        $zones = collect($this->nami_zones ?? [])->map(fn ($z) => [$z['id'] ?? null, $z['is_motion'] ?? null, $z['health'] ?? null, $z['sensitivity'] ?? null, $z['alert_mode'] ?? null]);

        // The 5-minute bucket moves the "now" line and today's running totals forward even when quiet.
        return substr(sha1(json_encode([$events?->n, $events?->u, $events?->m, $alerts?->n, $alerts?->u, $devices, $zones, intdiv(time(), 300)])), 0, 16);
    }
}
