<?php

namespace App\Http\Resources;

use App\Services\Billing\BillingStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Coach */
class CoachResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'business_name' => $this->business_name,
            'timezone' => $this->timezone,
            'unit_system' => $this->unit_system,
            'seat_count' => $this->seatCount(),
            // Trial / active / grace / read_only, for the banner and the Billing page.
            'billing' => app(BillingStatus::class)->of($this->resource),
        ];
    }
}
