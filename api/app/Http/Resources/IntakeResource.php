<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\IntakeResponse */
class IntakeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'answers' => $this->answers,
            'weight_kg' => (float) $this->weight_kg,
            'measurements' => $this->measurements ?: (object) [],
            'suggestion' => $this->suggestion,
            'consent_version' => $this->consent_version,
            'consented_at' => $this->consented_at->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'submitted_at' => $this->created_at->toIso8601String(),
        ];
    }
}
