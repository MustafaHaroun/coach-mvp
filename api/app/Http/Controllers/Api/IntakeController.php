<?php

namespace App\Http\Controllers\Api;

use App\Enums\ClientStatus;
use App\Enums\LinkPurpose;
use App\Http\Controllers\Controller;
use App\Http\Resources\IntakeResource;
use App\Http\Resources\TargetResource;
use App\Mail\IntakeInvitation;
use App\Models\Client;
use App\Models\IntakeResponse;
use App\Models\Target;
use App\Services\ClientHome;
use App\Services\ClientLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class IntakeController extends Controller
{
    /**
     * Asks the client for the intake form: it goes on their to-do list and they
     * get an email with a link to their personal page.
     */
    public function sendLink(Client $client, ClientLinks $links): JsonResponse
    {
        $this->authorize('update', $client);
        abort_if($client->isArchived(), 422, 'Unarchive this client first.');

        $url = DB::transaction(function () use ($client, $links) {
            $client->forceFill(['intake_requested_at' => now()])->save();
            $links->revoke($client, LinkPurpose::Intake); // older single-purpose intake links

            return $links->home($client);
        });

        $client->load('coach');
        Mail::to($client->email)->queue(new IntakeInvitation($client, $url));

        // The URL is returned once so the coach can also share it by chat. It is not stored.
        return response()->json(['data' => [
            'url' => $url,
            'intake_requested_at' => $client->intake_requested_at->toIso8601String(),
        ]]);
    }

    /** The latest intake answers, the suggested targets and the current approved targets. */
    public function show(Client $client, ClientHome $home): JsonResponse
    {
        $this->authorize('view', $client);

        $intake = $client->latestIntake;
        $target = $client->currentTarget;

        return response()->json([
            'data' => [
                // Asked for and not filled in yet.
                'requested_at' => $home->intakeIsDue($client)
                    ? $client->intake_requested_at->toIso8601String()
                    : null,
                'intake' => $intake ? new IntakeResource($intake) : null,
                'current_target' => $target ? new TargetResource($target) : null,
            ],
        ]);
    }

    /**
     * The coach approves the suggested targets (possibly changed). Only now
     * does the client get targets they can see.
     */
    public function approve(Request $request, Client $client, IntakeResponse $intake): JsonResponse
    {
        $this->authorize('update', $client);
        abort_unless($intake->client_id === $client->id, 404);
        abort_if($intake->approved_at !== null, 409, 'This intake has already been approved.');

        $data = $request->validate([
            'calories' => ['required', 'integer', 'between:0,10000'],
            'protein_g' => ['required', 'integer', 'between:0,1000'],
            'carbs_g' => ['required', 'integer', 'between:0,2000'],
            'fat_g' => ['required', 'integer', 'between:0,1000'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $target = DB::transaction(function () use ($client, $intake, $data) {
            $target = Target::create([
                ...$data,
                'client_id' => $client->id,
                'source' => 'intake',
                'approved_at' => now(),
            ]);

            $intake->update(['approved_at' => now()]);

            if ($client->status === ClientStatus::Onboarding) {
                $client->update(['status' => ClientStatus::Active]);
            }

            return $target;
        });

        return response()->json(['data' => new TargetResource($target)], 201);
    }
}
