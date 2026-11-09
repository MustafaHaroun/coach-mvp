<?php

namespace App\Services;

use App\Enums\ClientStatus;
use App\Mail\PlanUpdated;
use App\Models\Client;
use App\Models\Suggestion;
use App\Models\Target;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Setting a client's calories and macros. Every change is a new row (the
 * history); the newest approved row is what the client sees on "My plan".
 * The client gets a short email when their targets change.
 *
 * Coaches can set any numbers here; the safe minimums only limit suggestions.
 */
class Targets
{
    /** @param array{calories:int, protein_g:int, carbs_g:int, fat_g:int} $values */
    public function set(Client $client, array $values, string $source, ?string $note = null, ?Suggestion $suggestion = null): Target
    {
        $target = DB::transaction(function () use ($client, $values, $source, $note, $suggestion) {
            $target = new Target([
                'client_id' => $client->id,
                'calories' => $values['calories'],
                'protein_g' => $values['protein_g'],
                'carbs_g' => $values['carbs_g'],
                'fat_g' => $values['fat_g'],
                'source' => $source,
                'note' => $note,
                'approved_at' => now(),
                'suggestion_id' => $suggestion?->id,
            ]);
            $target->coach_id = $client->coach_id;
            $target->save();

            // A target change makes any open suggestion out of date.
            Suggestion::withoutGlobalScopes()
                ->where('client_id', $client->id)
                ->where('status', 'pending')
                ->when($suggestion, fn ($q) => $q->where('id', '!=', $suggestion->id))
                ->update(['status' => 'superseded', 'decided_at' => now()]);

            if ($client->status === ClientStatus::Onboarding) {
                $client->update(['status' => ClientStatus::Active]);
            }

            return $target;
        });

        $client->loadMissing('coach');
        Mail::to($client->email)->queue(new PlanUpdated($client, app(ClientLinks::class)->home($client)));

        return $target;
    }
}
