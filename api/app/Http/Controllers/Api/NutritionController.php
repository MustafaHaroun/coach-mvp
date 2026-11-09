<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TargetResource;
use App\Models\Client;
use App\Services\Nutrition;
use Illuminate\Http\JsonResponse;

/** A client's logged nutrition, from the coach's side. */
class NutritionController extends Controller
{
    public function show(Client $client, Nutrition $nutrition): JsonResponse
    {
        $this->authorize('view', $client);
        $client->load('coach');
        $target = $client->currentTarget;

        return response()->json(['data' => [
            ...$nutrition->recent($client),
            'target' => $target ? new TargetResource($target) : null,
        ]]);
    }
}
