<?php

namespace App\Services\Billing;

use App\Models\Coach;
use Illuminate\Support\Facades\DB;

/** Makes sure each billing email goes out once (per trial, per pause, per failure). */
class BillingNotices
{
    public function once(Coach $coach, string $kind, string $ref, callable $send): bool
    {
        $claimed = DB::table('billing_notices')->insertOrIgnore([
            'coach_id' => $coach->id,
            'kind' => $kind,
            'ref' => $ref,
            'sent_at' => now(),
        ]);

        if ($claimed) {
            $send();
        }

        return (bool) $claimed;
    }
}
