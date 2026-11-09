<?php

namespace Tests\Feature;

use App\Models\CheckIn;
use App\Models\Client;
use App\Models\Coach;
use App\Models\DeletionRequest;
use App\Models\IntakeResponse;
use Illuminate\Support\Facades\Mail;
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
            'send intake link' => ['POST', '/api/clients/{id}/intake-link'],
            'intake' => ['GET', '/api/clients/{id}/intake'],
            'check-in history' => ['GET', '/api/clients/{id}/check-ins'],
            'send check-in now' => ['POST', '/api/clients/{id}/check-ins'],
            'page status' => ['GET', '/api/clients/{id}/page'],
            'page link' => ['POST', '/api/clients/{id}/page-link'],
            'revoke links' => ['POST', '/api/clients/{id}/revoke-links'],
            'nutrition' => ['GET', '/api/clients/{id}/nutrition'],
            'mark attention handled' => ['POST', '/api/attention/{id}/handled'],
            'targets' => ['GET', '/api/clients/{id}/targets'],
            'set targets' => ['POST', '/api/clients/{id}/targets'],
            'reports' => ['GET', '/api/clients/{id}/reports'],
            'create report' => ['POST', '/api/clients/{id}/reports'],
        ];
    }

    /** Endpoints that take some other coach-owned id. {id} is replaced in the test. */
    public static function otherRoutes(): array
    {
        return [
            'check-in show' => ['checkIn', 'GET', '/api/check-ins/{id}'],
            'check-in review' => ['checkIn', 'POST', '/api/check-ins/{id}/review'],
            'check-in resend' => ['checkIn', 'POST', '/api/check-ins/{id}/resend'],
            'approve intake' => ['intake', 'POST', '/api/clients/{client}/intake/{id}/approve'],
            'dismiss deletion request' => ['deletionRequest', 'POST', '/api/deletion-requests/{id}/dismiss'],
            'approve suggestion' => ['suggestion', 'POST', '/api/suggestions/{id}/approve'],
            'dismiss suggestion' => ['suggestion', 'POST', '/api/suggestions/{id}/dismiss'],
            'report' => ['report', 'GET', '/api/reports/{id}'],
            'download report' => ['report', 'GET', '/api/reports/{id}/download'],
            'share report' => ['report', 'POST', '/api/reports/{id}/share'],
            'delete report' => ['report', 'DELETE', '/api/reports/{id}'],
            'update template' => ['template', 'PUT', '/api/message-templates/{id}'],
            'delete template' => ['template', 'DELETE', '/api/message-templates/{id}'],
            'cancel message' => ['message', 'POST', '/api/scheduled-messages/{id}/cancel'],
        ];
    }

    #[DataProvider('otherRoutes')]
    public function test_another_coach_gets_not_found_for_other_owned_records(string $kind, string $method, string $uri): void
    {
        Mail::fake();
        $records = [
            'checkIn' => CheckIn::factory()->for($this->alicesClient)->submitted()->create(),
            'intake' => IntakeResponse::forceCreate([
                'coach_id' => $this->alice->id, 'client_id' => $this->alicesClient->id,
                'answers' => [], 'weight_kg' => 80, 'suggestion' => ['calories' => 2000],
                'consent_version' => 'x', 'consented_at' => now(),
            ]),
            'deletionRequest' => DeletionRequest::forceCreate([
                'coach_id' => $this->alice->id, 'client_id' => $this->alicesClient->id,
            ]),
            'suggestion' => \App\Models\Suggestion::forceCreate([
                'coach_id' => $this->alice->id, 'client_id' => $this->alicesClient->id, 'rule' => 'fat_loss_stall',
                'current' => ['calories' => 2000], 'proposed' => ['calories' => 1850, 'protein_g' => 1, 'carbs_g' => 1, 'fat_g' => 1], 'reason' => [],
            ]),
            'report' => \App\Models\Report::forceCreate([
                'coach_id' => $this->alice->id, 'client_id' => $this->alicesClient->id,
                'period_from' => now()->subWeek(), 'period_to' => now(), 'status' => 'ready', 'path' => 'x.pdf',
            ]),
            'template' => \App\Models\MessageTemplate::forceCreate(['coach_id' => $this->alice->id, 'name' => 'A', 'body' => 'Alice private template']),
            'message' => \App\Models\ScheduledMessage::forceCreate([
                'coach_id' => $this->alice->id, 'subject' => 'S', 'body' => 'B', 'send_at' => now()->addDay(),
            ]),
        ];
        $bobsClient = Client::factory()->for($this->bob)->create();

        $url = str_replace(
            ['{id}', '{client}'],
            [(string) $records[$kind]->id, (string) $bobsClient->id],
            $uri,
        );

        $this->actingAs($this->bob)
            ->json($method, $url, ['reply' => 'x', 'calories' => 1, 'protein_g' => 1, 'carbs_g' => 1, 'fat_g' => 1, 'name' => 'n', 'body' => 'b'])
            ->assertNotFound()
            ->assertDontSee('Alice private template');

        Mail::assertNothingQueued();
        $this->assertNull(CheckIn::withoutGlobalScopes()->find($records['checkIn']->id)->reviewed_at);
        $this->assertNull(IntakeResponse::withoutGlobalScopes()->find($records['intake']->id)->approved_at);
        $this->assertNull(DeletionRequest::withoutGlobalScopes()->find($records['deletionRequest']->id)->dismissed_at);
        $this->assertSame('pending', \App\Models\Suggestion::withoutGlobalScopes()->find($records['suggestion']->id)->status);
        $this->assertNull(\App\Models\Report::withoutGlobalScopes()->find($records['report']->id)->shared_at);
        $this->assertSame('scheduled', \App\Models\ScheduledMessage::withoutGlobalScopes()->find($records['message']->id)->status);
    }

    public function test_inbox_and_deletion_requests_only_show_own_records(): void
    {
        CheckIn::factory()->for($this->alicesClient)->submitted()->create();
        DeletionRequest::forceCreate(['coach_id' => $this->alice->id, 'client_id' => $this->alicesClient->id]);

        $this->actingAs($this->bob)->getJson('/api/check-ins')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->bob)->getJson('/api/check-ins?status=reviewed')->assertJsonCount(0, 'data');
        $this->actingAs($this->bob)->getJson('/api/deletion-requests')->assertJsonCount(0, 'data');
    }

    public function test_templates_and_scheduled_messages_lists_only_show_own(): void
    {
        \App\Models\MessageTemplate::forceCreate(['coach_id' => $this->alice->id, 'name' => 'A', 'body' => 'Alice private template']);
        \App\Models\ScheduledMessage::forceCreate(['coach_id' => $this->alice->id, 'subject' => 'Alice subject', 'body' => 'B', 'send_at' => now()->addDay()]);

        $this->actingAs($this->bob)->getJson('/api/message-templates')->assertJsonCount(0, 'data');
        $this->actingAs($this->bob)->getJson('/api/scheduled-messages')->assertJsonCount(0, 'data')->assertDontSee('Alice subject');
    }

    public function test_coaching_settings_are_per_coach(): void
    {
        $this->alice->update(['reminder_offsets_hours' => [6]]);

        $this->actingAs($this->bob)->getJson('/api/settings/coaching')
            ->assertJsonPath('data.reminder_offsets_hours', [24, 72]);
    }

    #[DataProvider('clientRoutes')]
    public function test_another_coach_gets_not_found(string $method, string $uri): void
    {
        Mail::fake();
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

        Mail::assertNothingQueued();

        // Nothing changed.
        $fresh = Client::withoutGlobalScopes()->find($this->alicesClient->id);
        $this->assertNotNull($fresh);
        $this->assertSame('Alice Private Client', $fresh->name);
        $this->assertNull($fresh->archived_at);
    }

    #[DataProvider('clientRoutes')]
    public function test_the_owner_can_use_the_same_routes(string $method, string $uri): void
    {
        Mail::fake();
        $this->actingAs($this->alice)
            ->json($method, str_replace('{id}', (string) $this->alicesClient->id, $uri), [
                'name' => 'Renamed',
                'email' => 'private@example.com',
                'goal' => 'maintain',
                'reason' => 'low_adherence',
                'calories' => 2000, 'protein_g' => 150, 'carbs_g' => 200, 'fat_g' => 70,
                'period' => '4w',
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
