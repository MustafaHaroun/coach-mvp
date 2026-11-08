<?php

namespace App\Actions;

use App\Models\Client;
use Illuminate\Support\Facades\DB;

/**
 * Permanently deletes a client and everything that belongs to them.
 *
 * Child rows are removed by foreign-key cascades. Later phases add the
 * client's stored files (photos, imports, reports) here, so there is a
 * single place that knows how to erase a client completely.
 */
class DeleteClient
{
    public function handle(Client $client): void
    {
        DB::transaction(function () use ($client) {
            $client->delete();
        });
    }
}
