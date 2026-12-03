<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->event_type,
            'occurred_at' => $this->occurred_at->toIso8601String(),
            'ended_at' => $this->payload['ended_at'] ?? null,
            'source' => $this->source,
            'device' => $this->device ? ['id' => $this->device->id, 'name' => $this->device->name ?: $this->device->external_id] : null,
            'zone_id' => $this->payload['zone_id'] ?? null,
        ];
    }
}
