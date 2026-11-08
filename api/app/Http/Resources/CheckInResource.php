<?php

namespace App\Http\Resources;

use App\Models\Photo;
use App\Support\CheckInForm;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\CheckIn */
class CheckInResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client' => $this->whenLoaded('client', fn () => ['id' => $this->client->id, 'name' => $this->client->name]),
            'due_date' => $this->due_date->toDateString(),
            'status' => $this->status,
            'weight_kg' => $this->weight_kg !== null ? (float) $this->weight_kg : null,
            'measurements' => $this->measurements ?: (object) [],
            'adherence' => $this->adherence,
            'notes' => $this->notes,
            // The fields this check-in was sent with (labels as the client saw them) and the answers to custom fields.
            'form' => CheckInForm::enabled(CheckInForm::ofCheckIn($this->form)),
            'answers' => $this->answers ?: (object) [],
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'coach_reply' => $this->coach_reply,
            'reply_sent_at' => $this->reply_sent_at?->toIso8601String(),
            'photos_count' => $this->whenCounted('photos'),
            // Signed URLs valid for 10 minutes. The storage path itself is never exposed.
            'photos' => $this->whenLoaded('photos', fn () => $this->photos->map(fn (Photo $p) => [
                'id' => $p->id,
                'pose' => $p->pose,
                'url' => $p->temporaryUrl(),
                'width' => $p->width,
                'height' => $p->height,
            ])),
        ];
    }
}
