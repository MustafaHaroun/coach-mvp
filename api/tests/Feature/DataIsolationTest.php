<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Coach;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * One coach must never be able to read or change another coach's data.
 *
 * Every endpoint that takes a client id is listed in clientRoutes(). When a
 * new endpoint is added in later phases, add it there.
 */
class DataIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Coach $alice;

    private Coach $bob;

    private Client $alicesClient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alice = Coach::factory()->create();
        $this->bob = Coach::factory()->create();
        $this->alicesClient = Client::factory()->for($this->alice)->create([
            'name' => 'Alice Private Client',
            'email' => 'private@example.com',
            'notes' => 'secret note',
        ]);
    }

    public static function clientRoutes(): array
    {
        return [
            'show' => ['GET', '/api/clients/{id}'],
            'update' => ['PUT', '/api/clients/{id}'],
            'archive' => ['POST', '/api/clients/{id}/archive'],
            'unarchive' => ['POST', '/api/clients/{id}/unarchive'],
            'delete' => ['DELETE', '/api/clients/{id}'],
        ];
    }

    #[DataProvider('clientRoutes')]
    public function test_another_coach_gets_not_found(string $method, string $uri): void
    {
        $payload = [
            'name' => 'Hijacked',
            'email' => 'hijack@example.com',
            'goal' => 'maintain',
        ];

        $this->actingAs($this->bob)
            ->json($method, str_replace('{id}', (string) $this->alicesClient->id, $uri), $payload)
            ->assertNotFound()
            ->assertDontSee('Alice Private Client')
            ->assertDontSee('secret note');

        // Nothing changed.
        $fresh = Client::withoutGlobalScopes()->find($this->alicesClient->id);
        $this->assertNotNull($fresh);
        $this->assertSame('Alice Private Client', $fresh->name);
        $this->assertNull($fresh->archived_at);
    }

    #[DataProvider('clientRoutes')]
    public function test_the_owner_can_use_the_same_routes(string $method, string $uri): void
    {
        $this->actingAs($this->alice)
            ->json($method, str_replace('{id}', (string) $this->alicesClient->id, $uri), [
                'name' => 'Renamed',
                'email' => 'private@example.com',
                'goal' => 'maintain',
            ])
            ->assertSuccessful();
    }

    public function test_client_list_only_contains_own_clients(): void
    {
        Client::factory(2)->for($this->bob)->create();

        $response = $this->actingAs($this->bob)->getJson('/api/clients')->assertOk();

        $response->assertJsonCount(2, 'data');
        $response->assertDontSee('Alice Private Client');

        $this->actingAs($this->bob)->getJson('/api/clients?archived=1')->assertJsonCount(0, 'data');
        $this->actingAs($this->bob)->getJson('/api/clients?search=private')->assertJsonCount(0, 'data');
    }

    public function test_a_coach_cannot_create_a_client_for_another_coach(): void
    {
        $this->actingAs($this->bob)->postJson('/api/clients', [
            'coach_id' => $this->alice->id,
            'name' => 'Sneaky',
            'email' => 'sneaky@example.com',
            'goal' => 'maintain',
        ])->assertCreated();

        $sneaky = Client::withoutGlobalScopes()->where('email', 'sneaky@example.com')->sole();
        $this->assertSame($this->bob->id, $sneaky->coach_id);
    }

    public function test_model_queries_are_scoped_to_the_logged_in_coach(): void
    {
        Client::factory()->for($this->bob)->create();

        $this->actingAs($this->bob);

        $this->assertSame(1, Client::count());
        $this->assertNull(Client::find($this->alicesClient->id));
        $this->assertSame(0, Client::where('email', 'private@example.com')->count());
    }
}
