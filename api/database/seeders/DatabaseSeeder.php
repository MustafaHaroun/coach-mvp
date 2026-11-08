<?php

namespace Database\Seeders;

use App\Enums\ClientStatus;
use App\Models\Client;
use App\Models\Coach;
use Illuminate\Database\Seeder;

/**
 * Local demo data. Never run in production.
 *
 * Demo login: demo@example.test / password
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $coach = Coach::factory()->create([
            'name' => 'Demo Coach',
            'email' => 'demo@example.test',
            'business_name' => 'Demo Nutrition Coaching',
            'timezone' => 'Europe/London',
        ]);

        Client::factory(14)->for($coach)->create();
        Client::factory(2)->for($coach)->create(['status' => ClientStatus::Onboarding]);
        Client::factory(1)->for($coach)->create(['status' => ClientStatus::Paused]);
        Client::factory(3)->for($coach)->archived()->create();

        // A second coach, so data isolation can be checked by hand too.
        $other = Coach::factory()->create([
            'name' => 'Other Coach',
            'email' => 'other@example.test',
        ]);
        Client::factory(5)->for($other)->create();
    }
}
