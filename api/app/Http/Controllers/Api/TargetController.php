<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TargetResource;
use App\Models\Client;
use App\Models\Suggestion;
use App\Models\Target;
use App\Services\SuggestionRules;
use App\Services\Targets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Targets with history, and rule-based suggestions waiting for the coach. */
class TargetController extends Controller
{
    public function index(Request $request, Client $client): JsonResponse
    {
        $this->authorize('view', $client);

        $history = Target::query()->where('client_id', $client->id)
            ->orderByDesc('approved_at')->orderByDesc('id')->limit(50)->get();
        $pending = Suggestion::query()->where('client_id', $client->id)->where('status', 'pending')->latest()->first();

        return response()->json(['data' => [
            'current' => $history->first() ? new TargetResource($history->first()) : null,
            'history' => TargetResource::collection($history),
            'suggestion' => $pending ? $this->suggestion($pending) : null,
            'minimums_set' => SuggestionRules::minimumsSet($request->user()),
        ]]);
    }

    /** The coach sets new targets by hand (any numbers). */
    public function store(Request $request, Client $client, Targets $targets): JsonResponse
    {
        $this->authorize('update', $client);
        abort_if($client->isArchived(), 422, 'Unarchive this client first.');

        $target = $targets->set($client, $this->validated($request), 'manual', $request->input('note'));

        return response()->json(['data' => new TargetResource($target)], 201);
    }

    /** Approves a suggestion, optionally with the numbers changed. */
    public function approve(Request $request, Suggestion $suggestion, Targets $targets): JsonResponse
    {
        $this->authorize('update', $suggestion);
        abort_unless($suggestion->isPending(), 409, 'This suggestion is no longer open.');

        $values = $request->has('calories') ? $this->validated($request) : $suggestion->proposed;
        $client = Client::query()->findOrFail($suggestion->client_id);

        $suggestion->update(['status' => 'approved', 'decided_at' => now()]);
        $target = $targets->set($client, $values, 'suggestion', $request->input('note'), $suggestion);

        return response()->json(['data' => new TargetResource($target)], 201);
    }

    public function dismiss(Suggestion $suggestion): JsonResponse
    {
        $this->authorize('update', $suggestion);
        abort_unless($suggestion->isPending(), 409, 'This suggestion is no longer open.');

        $suggestion->update(['status' => 'dismissed', 'decided_at' => now()]);

        return response()->json(['data' => $this->suggestion($suggestion)]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'calories' => ['required', 'integer', 'between:0,10000'],
            'protein_g' => ['required', 'integer', 'between:0,1000'],
            'carbs_g' => ['required', 'integer', 'between:0,2000'],
            'fat_g' => ['required', 'integer', 'between:0,1000'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    private function suggestion(Suggestion $s): array
    {
        return [
            'id' => $s->id,
            'rule' => $s->rule,
            'status' => $s->status,
            'current' => $s->current,
            'proposed' => $s->proposed,
            'reason' => $s->reason,
            'hit_minimum' => $s->hit_minimum,
            'check_in_id' => $s->check_in_id,
            'created_at' => $s->created_at->toIso8601String(),
        ];
    }
}
