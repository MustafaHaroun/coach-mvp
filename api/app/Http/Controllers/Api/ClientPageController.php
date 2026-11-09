<?php

namespace App\Http\Controllers\Api;

use App\Enums\LinkPurpose;
use App\Http\Controllers\Controller;
use App\Mail\ClientPageLink;
use App\Models\Client;
use App\Models\ClientDevice;
use App\Models\ClientLink;
use App\Services\ClientLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/** The client's personal page, from the coach's side: share the link, see use, revoke. */
class ClientPageController extends Controller
{
    public function show(Client $client): JsonResponse
    {
        $this->authorize('view', $client);

        return response()->json(['data' => $this->status($client)]);
    }

    /** A fresh page link, optionally emailed. Earlier links keep working. */
    public function link(Request $request, Client $client, ClientLinks $links): JsonResponse
    {
        $this->authorize('update', $client);
        abort_if($client->isArchived(), 422, 'Unarchive this client first.');
        $data = $request->validate(['send_email' => ['sometimes', 'boolean']]);

        $url = $links->home($client);

        if ($data['send_email'] ?? false) {
            $client->load('coach');
            Mail::to($client->email)->queue(new ClientPageLink($client, $url));
        }

        return response()->json(['data' => ['url' => $url, ...$this->status($client)]]);
    }

    /** Turns off every link and confirmed device, e.g. if the client forwarded a link. */
    public function revoke(Client $client, ClientLinks $links): JsonResponse
    {
        $this->authorize('update', $client);

        $links->revokeEverything($client);

        return response()->json(['data' => $this->status($client)]);
    }

    private function status(Client $client): array
    {
        $homeLinks = ClientLink::query()
            ->where('client_id', $client->id)
            ->where('purpose', LinkPurpose::Home);

        return [
            'active_links' => (clone $homeLinks)->usable()->count(),
            'last_opened_at' => (clone $homeLinks)->max('last_used_at'),
            'confirmed_devices' => ClientDevice::query()->where('client_id', $client->id)->where('expires_at', '>', now())->count(),
        ];
    }
}
