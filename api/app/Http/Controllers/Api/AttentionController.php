<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Services\AttentionList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** The coach's home screen: clients who need attention. */
class AttentionController extends Controller
{
    public function index(Request $request, AttentionList $attention): JsonResponse
    {
        return response()->json(['data' => $attention->forCoach($request->user())]);
    }

    /** Hides one flag for this client until newer data arrives. */
    public function handled(Request $request, Client $client, AttentionList $attention): Response
    {
        $this->authorize('update', $client);
        $data = $request->validate([
            'reason' => ['required', Rule::in(['missed_check_in', 'weight_stalled', 'low_adherence'])],
        ]);

        $attention->markHandled($client, $data['reason']);

        return response()->noContent();
    }
}
