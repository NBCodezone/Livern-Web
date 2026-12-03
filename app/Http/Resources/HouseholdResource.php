<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HouseholdResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'time_zone' => $this->time_zone,
            'role' => $this->pivot?->role ?? $request->attributes->get('householdRole'),
            'nami_connected' => $this->namiPlace !== null,
            'last_sync_at' => $this->namiPlace?->last_sync_at?->toIso8601String(),
        ];
    }
}
