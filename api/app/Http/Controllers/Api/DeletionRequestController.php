<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeletionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Clients' "delete my data" requests. The coach handles one by deleting the
 * client (which removes the request too) or, e.g. if it was sent by mistake
 * and the client confirmed that, by dismissing it.
 */
class DeletionRequestController extends Controller
{
    public function index(): JsonResponse
    {
        $requests = DeletionRequest::query()
            ->whereNull('dismissed_at')
            ->with('client:id,name')
            ->oldest()
            ->get()
            ->map(fn (DeletionRequest $r) => [
                'id' => $r->id,
                'client' => ['id' => $r->client->id, 'name' => $r->client->name],
                'requested_at' => $r->created_at->toIso8601String(),
            ]);

        return response()->json(['data' => $requests]);
    }

    public function dismiss(DeletionRequest $deletionRequest): Response
    {
        $this->authorize('update', $deletionRequest);

        $deletionRequest->update(['dismissed_at' => now()]);

        return response()->noContent();
    }
}
