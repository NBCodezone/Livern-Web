<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AlertResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'household_id' => $this->household_id,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'device_id' => $this->device_id,
            'triggered_at' => $this->triggered_at->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'data' => $this->data,
        ];
    }
}
