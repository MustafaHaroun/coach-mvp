<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Coach;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ClientTest extends TestCase
{
    use RefreshDatabase;

    private Coach $coach;

    protected function setUp(): void
    {
        parent::setUp();
        $this->coach = Coach::factory()->create();
    }

    private function validPayload(array $overrides = []): array
    {
        return [
            'name' => 'Alex Client',
            'email' => 'alex@example.com',
            'phone' => null,
            'goal' => 'lose_fat',
            'start_date' => '2026-11-01',
            'notes' => 'Knee injury in 2024.',
            ...$overrides,
        ];
    }

    public function test_a_coach_can_add_a_client(): void
    {
        $this->actingAs($this->coach)
            ->postJson('/api/clients', $this->validPayload(['email' => 'Alex@Example.com']))
            ->assertCreated()
            ->assertJsonPath('data.email', 'alex@example.com')
            ->assertJsonPath('data.status', 'onboarding')
            ->assertJsonPath('data.goal', 'lose_fat');

        $this->assertDatabaseHas('clients', ['coach_id' => $this->coach->id, 'email' => 'alex@example.com']);
    }

    public function test_required_fields_are_validated(): void
    {
        $this->actingAs($this->coach)
            ->postJson('/api/clients', ['goal' => 'fly'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'goal']);
    }

    public function test_client_email_is_unique_per_coach_only(): void
    {
        Client::factory()->for($this->coach)->create(['email' => 'alex@example.com']);
        Client::factory()->create(['email' => 'shared@example.com']); // another coach's client

        $this->actingAs($this->coach)
            ->postJson('/api/clients', $this->validPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->actingAs($this->coach)
            ->postJson('/api/clients', $this->validPayload(['email' => 'shared@example.com']))
            ->assertCreated();
    }

    public function test_a_coach_can_edit_a_client(): void
    {
        $client = Client::factory()->for($this->coach)->create(['email' => 'alex@example.com']);

        $this->actingAs($this->coach)
            ->putJson("/api/clients/{$client->id}", $this->validPayload(['name' => 'Alex Renamed', 'status' => 'paused']))
            ->assertOk()
            ->assertJsonPath('data.name', 'Alex Renamed')
            ->assertJsonPath('data.status', 'paused');
    }

    public function test_archived_clients_are_hidden_by_default(): void
    {
        Client::factory(2)->for($this->coach)->create();
        Client::factory()->for($this->coach)->archived()->create(['name' => 'Zed Archived']);

        $this->actingAs($this->coach)->getJson('/api/clients')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($this->coach)->getJson('/api/clients?archived=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Zed Archived');
    }

    public function test_search_matches_name_or_email(): void
    {
        Client::factory()->for($this->coach)->create(['name' => 'Maria Lopez', 'email' => 'm@example.com']);
        Client::factory()->for($this->coach)->create(['name' => 'John Smith', 'email' => 'jsmith@example.com']);

        $this->actingAs($this->coach)->getJson('/api/clients?search=maria')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Maria Lopez');
        $this->actingAs($this->coach)->getJson('/api/clients?search=JSMITH')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'John Smith');
    }

    public function test_archive_and_unarchive_change_the_seat_count(): void
    {
        $clients = Client::factory(3)->for($this->coach)->create();
        $this->assertSame(3, $this->coach->seatCount());

        $this->actingAs($this->coach)->postJson("/api/clients/{$clients[0]->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.archived_at', fn ($v) => $v !== null);
        $this->assertSame(2, $this->coach->seatCount());

        $this->actingAs($this->coach)->postJson("/api/clients/{$clients[0]->id}/unarchive")
            ->assertOk()
            ->assertJsonPath('data.archived_at', null);
        $this->assertSame(3, $this->coach->seatCount());
    }

    public function test_seat_count_ignores_other_coaches_clients(): void
    {
        Client::factory(2)->for($this->coach)->create();
        Client::factory(5)->create();

        $this->assertSame(2, $this->coach->seatCount());
        $this->actingAs($this->coach)->getJson('/api/me')->assertJsonPath('data.seat_count', 2);
    }

    public function test_a_coach_can_delete_a_client(): void
    {
        $client = Client::factory()->for($this->coach)->create();

        $this->actingAs($this->coach)->deleteJson("/api/clients/{$client->id}")->assertNoContent();

        $this->assertDatabaseMissing('clients', ['id' => $client->id]);
    }

    public function test_coach_notes_are_encrypted_at_rest(): void
    {
        $client = Client::factory()->for($this->coach)->create(['notes' => 'Sensitive history']);

        $raw = DB::table('clients')->where('id', $client->id)->value('notes');

        $this->assertNotSame('Sensitive history', $raw);
        $this->assertStringNotContainsString('Sensitive', $raw);
        $this->assertSame('Sensitive history', $client->fresh()->notes);
    }
}
