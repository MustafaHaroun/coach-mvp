<?php

namespace App\Http\Controllers\Api;

use App\Actions\DeleteClient;
use App\Http\Controllers\Controller;
use App\Http\Requests\ClientRequest;
use App\Http\Resources\ClientResource;
use App\Models\Client;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Route model binding for {client} goes through the BelongsToCoach scope,
 * so another coach's client is a 404 before these methods run. The policy
 * checks below are a second line of defence.
 */
class ClientController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'archived' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $clients = $request->user()->clients()
            ->when(
                $request->boolean('archived'),
                fn ($q) => $q->archived(),
                fn ($q) => $q->notArchived(),
            )
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.mb_strtolower($request->string('search')).'%';
                $q->where(fn ($q) => $q
                    ->whereRaw('lower(name) like ?', [$term])
                    ->orWhereRaw('lower(email) like ?', [$term]));
            })
            ->orderBy('name')
            ->paginate(50);

        return ClientResource::collection($clients);
    }

    public function store(ClientRequest $request): ClientResource
    {
        $client = $request->user()->clients()->create($request->validated());

        return new ClientResource($client);
    }

    public function show(Client $client): ClientResource
    {
        $this->authorize('view', $client);

        $client->loadExists(['deletionRequests as deletion_requested' => fn ($q) => $q->whereNull('dismissed_at')]);

        return new ClientResource($client);
    }

    public function update(ClientRequest $request, Client $client): ClientResource
    {
        $this->authorize('update', $client);

        $client->update($request->validated());

        return new ClientResource($client);
    }

    public function archive(Client $client): ClientResource
    {
        $this->authorize('update', $client);

        $client->archive();

        return new ClientResource($client);
    }

    public function unarchive(Client $client): ClientResource
    {
        $this->authorize('update', $client);

        $client->unarchive();

        return new ClientResource($client);
    }

    public function destroy(Client $client, DeleteClient $deleteClient): Response
    {
        $this->authorize('delete', $client);

        $deleteClient->handle($client);

        return response()->noContent();
    }
}
