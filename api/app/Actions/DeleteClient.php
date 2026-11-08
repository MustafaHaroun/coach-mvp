<?php

namespace App\Actions;

use App\Models\Client;
use App\Services\PhotoStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Permanently deletes a client and everything that belongs to them:
 * all rows (via foreign-key cascades) and all stored files (photos,
 * and later imports and reports), which all live under one folder.
 */
class DeleteClient
{
    public function handle(Client $client): void
    {
        $directory = PhotoStorage::clientDirectory($client->coach_id, $client->id);

        // Files first: if storage can't be reached this throws and nothing is deleted,
        // so the coach can simply try again (no rows left pointing at missing files,
        // and no files left behind for a client who no longer exists).
        Storage::deleteDirectory($directory);

        DB::transaction(function () use ($client) {
            $client->delete();
        });
    }
}
