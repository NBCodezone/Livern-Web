<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DeviceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name ?: $this->external_id,
            'type' => $this->type ? str_replace('surf.nami.device.types.', '', $this->type) : null,
            'zone' => $this->zone_name,
            'room' => $this->room_name,
            'online' => $this->online,
            'door_open' => $this->state['open'] ?? null,
            'low_battery' => $this->state['low_battery'] ?? null,
            'health' => $this->state['health'] ?? null,
            'state_checked_at' => $this->state_checked_at?->toIso8601String(),
        ];
    }
}
