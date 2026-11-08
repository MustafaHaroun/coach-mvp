<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Client */
class ClientResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'goal' => $this->goal,
            'start_date' => $this->start_date?->toDateString(),
            'status' => $this->status,
            'notes' => $this->notes,
            'timezone' => $this->timezone,
            'check_in_day' => $this->check_in_day,
            'sex' => $this->sex,
            'birth_date' => $this->birth_date?->toDateString(),
            'height_cm' => $this->height_cm !== null ? (float) $this->height_cm : null,
            'activity_level' => $this->activity_level,
            'consented_at' => $this->consented_at?->toIso8601String(),
            'deletion_requested' => $this->whenHas('deletion_requested', fn () => (bool) $this->deletion_requested),
            'archived_at' => $this->archived_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
