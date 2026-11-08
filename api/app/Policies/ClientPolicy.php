<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\Coach;

class ClientPolicy
{
    public function view(Coach $coach, Client $client): bool
    {
        return $client->coach_id === $coach->id;
    }

    public function update(Coach $coach, Client $client): bool
    {
        return $client->coach_id === $coach->id;
    }

    public function delete(Coach $coach, Client $client): bool
    {
        return $client->coach_id === $coach->id;
    }
}
