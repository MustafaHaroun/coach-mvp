<?php

namespace Tests\Feature;

use App\Enums\LinkPurpose;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\Coach;
use App\Services\CheckInScheduler;
use App\Services\ClientLinks;
use App\Support\CheckInForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CheckInFormBuilderTest extends TestCase
{
    use RefreshDatabase;

    private Coach $coach;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake();
        $this->coach = Coach::factory()->create();
        $this->client = Client::factory()->for($this->coach)->create(['status' => 'active']);
    }

    /** The default form plus a few custom fields, as the coach app would send it. */
    private function customForm(): array
    {
        $fields = CheckInForm::defaults();
        $fields[] = ['id' => 'c_sleep001', 'type' => 'scale', 'label' => 'Sleep quality', 'required' => true];
        $fields[] = ['id' => 'c_steps001', 'type' => 'number', 'label' => 'Average daily steps', 'unit' => 'steps', 'required' => false];
        $fields[] = ['id' => 'c_prot0001', 'type' => 'yes_no', 'label' => 'Hit your protein target?', 'required' => false];
        $fields[] = ['id' => 'c_dige0001', 'type' => 'choice', 'label' => 'Digestion', 'options' => ['Good', 'OK', 'Poor'], 'required' => false];
        $fields[] = ['id' => 'c_wins0001', 'type' => 'long_text', 'label' => 'Biggest win this week', 'required' => false];

        return $fields;
    }

    private function saveForm(array $fields)
    {
        return $this->actingAs($this->coach)->putJson('/api/settings/check-in-form', ['fields' => $fields]);
    }

    /** Sends a check-in now (snapshotting the current form) and returns its client token. */
    private function openCheckIn(): array
    {
        $this->app['auth']->forgetGuards();
        $checkIn = app(CheckInScheduler::class)->sendNow($this->client->fresh());
        $url = app(ClientLinks::class)->create($this->client, LinkPurpose::CheckIn, now()->addDays(7), $checkIn);

        return [$checkIn, substr($url, strrpos($url, '/') + 1)];
    }

    public function test_a_new_coach_gets_the_default_form(): void
    {
        $this->actingAs($this->coach)->getJson('/api/settings/check-in-form')
            ->assertOk()
            ->assertJsonPath('data.is_default', true)
            ->assertJsonPath('data.fields.0.id', 'weight')
            ->assertJsonPath('data.fields.1.id', 'adherence');
    }

    public function test_coach_can_add_reorder_and_switch_off_fields(): void
    {
        $fields = $this->customForm();
        // Move "Sleep quality" to the top and switch adherence and hips off.
        $sleep = array_splice($fields, 9, 1)[0];
        array_unshift($fields, $sleep);
        foreach ($fields as &$f) {
            if (in_array($f['id'], ['adherence', 'hips'], true)) {
                $f['enabled'] = false;
            }
        }

        $this->saveForm($fields)
            ->assertOk()
            ->assertJsonPath('data.is_default', false)
            ->assertJsonPath('data.fields.0.id', 'c_sleep001')
            ->assertJsonPath('data.fields.2.id', 'adherence')
            ->assertJsonPath('data.fields.2.enabled', false);
    }

    public function test_weight_can_never_be_switched_off_or_made_optional(): void
    {
        $fields = CheckInForm::defaults();
        $fields[0]['enabled'] = false;
        $fields[0]['required'] = false;

        $this->saveForm($fields)
            ->assertOk()
            ->assertJsonPath('data.fields.0.enabled', true)
            ->assertJsonPath('data.fields.0.required', true);
    }

    public function test_built_in_fields_that_are_left_out_come_back_switched_off(): void
    {
        $onlyWeight = [CheckInForm::defaults()[0]];

        $response = $this->saveForm($onlyWeight)->assertOk();

        $ids = collect($response->json('data.fields'))->pluck('id');
        $this->assertSame(collect(CheckInForm::defaults())->pluck('id')->all(), $ids->all());
        $this->assertFalse(collect($response->json('data.fields'))->firstWhere('id', 'adherence')['enabled']);
    }

    public function test_invalid_fields_are_rejected_with_clear_messages(): void
    {
        $fields = CheckInForm::defaults();
        $fields[] = ['id' => 'c_bad00001', 'type' => 'choice', 'label' => 'Mood', 'options' => ['Only one']];
        $fields[] = ['id' => 'c_bad00002', 'type' => 'number', 'label' => ''];
        $fields[] = ['id' => 'c_bad00003', 'type' => 'file_upload', 'label' => 'Upload'];
        $fields[] = ['id' => 'not-custom', 'type' => 'number', 'label' => 'Hacked'];

        $this->saveForm($fields)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fields.9.options', 'fields.10.label', 'fields.11.type', 'fields.12.id']);
    }

    public function test_saving_the_defaults_stores_nothing(): void
    {
        $this->saveForm($this->customForm())->assertOk();
        $this->saveForm(CheckInForm::defaults())->assertOk()->assertJsonPath('data.is_default', true);

        $this->assertNull($this->coach->fresh()->check_in_form);
    }

    public function test_the_client_sees_only_switched_on_fields_in_order(): void
    {
        $fields = $this->customForm();
        $fields[1]['enabled'] = false; // adherence off
        $this->saveForm($fields)->assertOk();
        [, $token] = $this->openCheckIn();

        $ids = collect($this->getJson("/api/public/links/{$token}")->assertOk()->json('data.check_in.fields'))->pluck('id');

        $this->assertSame(
            ['weight', 'waist', 'hips', 'photos', 'notes', 'c_sleep001', 'c_steps001', 'c_prot0001', 'c_dige0001', 'c_wins0001'],
            $ids->all(),
        );
    }

    public function test_custom_answers_are_validated_and_stored_encrypted(): void
    {
        $this->saveForm($this->customForm())->assertOk();
        [$checkIn, $token] = $this->openCheckIn();

        // Required custom field missing, choice not on the list.
        $this->postJson("/api/public/links/{$token}/check-in", [
            'weight_kg' => 80, 'adherence' => 7,
            'answers' => ['c_dige0001' => 'Amazing'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['answers.c_sleep001', 'answers.c_dige0001'])
            ->assertJsonPath('errors', fn ($e) => str_contains($e['answers.c_sleep001'][0], 'Sleep quality'));

        $this->postJson("/api/public/links/{$token}/check-in", [
            'weight_kg' => 80, 'adherence' => 7,
            'answers' => [
                'c_sleep001' => 6, 'c_steps001' => 8500, 'c_prot0001' => true,
                'c_dige0001' => 'OK', 'c_wins0001' => 'Meal prepped all week',
                'c_unknown1' => 'ignored',
            ],
        ])->assertCreated();

        $answers = $checkIn->fresh()->answers;
        $this->assertSame(6, $answers['c_sleep001']);
        $this->assertTrue($answers['c_prot0001']);
        $this->assertSame('OK', $answers['c_dige0001']);
        $this->assertArrayNotHasKey('c_unknown1', $answers);
        $this->assertStringNotContainsString('Meal prepped', DB::table('check_ins')->value('answers'));
    }

    public function test_switched_off_built_in_fields_are_not_required_or_stored(): void
    {
        $fields = CheckInForm::defaults();
        foreach ($fields as &$f) {
            if (in_array($f['id'], ['adherence', 'waist', 'notes'], true)) {
                $f['enabled'] = false;
            }
        }
        $this->saveForm($fields)->assertOk();
        [$checkIn, $token] = $this->openCheckIn();

        $this->postJson("/api/public/links/{$token}/check-in", [
            'weight_kg' => 80,
            'measurements' => ['waist_cm' => 90, 'hips_cm' => 100],
        ])->assertCreated();

        $fresh = $checkIn->fresh();
        $this->assertNull($fresh->adherence);
        $this->assertSame(['hips_cm' => 100], $fresh->measurements);
    }

    public function test_extra_measurements_can_be_switched_on(): void
    {
        $fields = CheckInForm::defaults();
        foreach ($fields as &$f) {
            if ($f['id'] === 'arms') {
                $f['enabled'] = true;
                $f['required'] = true;
            }
        }
        $this->saveForm($fields)->assertOk();
        [$checkIn, $token] = $this->openCheckIn();

        $this->postJson("/api/public/links/{$token}/check-in", ['weight_kg' => 80, 'adherence' => 8])
            ->assertUnprocessable()->assertJsonValidationErrors('measurements.arms_cm');

        $this->postJson("/api/public/links/{$token}/check-in", [
            'weight_kg' => 80, 'adherence' => 8, 'measurements' => ['arms_cm' => 34.5],
        ])->assertCreated();
        $this->assertEquals(['arms_cm' => 34.5], $checkIn->fresh()->measurements);
    }

    public function test_switched_off_photo_slots_cannot_be_uploaded(): void
    {
        $fields = CheckInForm::defaults();
        foreach ($fields as &$f) {
            if ($f['id'] === 'photos') {
                $f['poses'][2]['enabled'] = false; // back
                $f['poses'][0]['label'] = 'Front (relaxed)';
            }
        }
        $this->saveForm($fields)->assertOk();
        [, $token] = $this->openCheckIn();

        $upload = fn (string $pose) => $this->post("/api/public/links/{$token}/check-in/photos", [
            'pose' => $pose, 'photo' => UploadedFile::fake()->image('p.jpg', 600, 800),
        ], ['Accept' => 'application/json']);

        $upload('back')->assertUnprocessable()->assertJsonValidationErrors('pose');
        $upload('front')->assertCreated();
    }

    public function test_a_sent_check_in_keeps_its_form_when_the_coach_edits_it_later(): void
    {
        $this->saveForm($this->customForm())->assertOk();
        [$checkIn, $token] = $this->openCheckIn();

        // The coach removes all custom fields and renames weight afterwards.
        $changed = CheckInForm::defaults();
        $changed[0]['label'] = 'Body weight';
        $this->saveForm($changed)->assertOk();

        // The open check-in still asks the original questions...
        $fields = collect($this->getJson("/api/public/links/{$token}")->json('data.check_in.fields'));
        $this->assertSame('Weight this morning', $fields->firstWhere('id', 'weight')['label']);
        $this->assertNotNull($fields->firstWhere('id', 'c_sleep001'));

        // ...and the coach sees the answers with the labels the client saw.
        $this->postJson("/api/public/links/{$token}/check-in", [
            'weight_kg' => 80, 'adherence' => 7, 'answers' => ['c_sleep001' => 8],
        ])->assertCreated();

        $this->actingAs($this->coach)->getJson("/api/check-ins/{$checkIn->id}")
            ->assertOk()
            ->assertJsonPath('data.answers.c_sleep001', 8)
            ->assertJsonPath('data.form', fn ($form) => collect($form)->firstWhere('id', 'c_sleep001')['label'] === 'Sleep quality');
    }

    public function test_check_ins_from_before_the_form_builder_use_the_default_form(): void
    {
        $old = CheckIn::factory()->for($this->client)->create(['form' => null]);
        $url = app(ClientLinks::class)->create($this->client, LinkPurpose::CheckIn, now()->addDays(7), $old);
        $token = substr($url, strrpos($url, '/') + 1);

        $ids = collect($this->getJson("/api/public/links/{$token}")->json('data.check_in.fields'))->pluck('id');

        $this->assertSame(['weight', 'adherence', 'waist', 'hips', 'photos', 'notes'], $ids->all());
    }

    public function test_each_coach_has_their_own_form(): void
    {
        $this->saveForm($this->customForm())->assertOk();
        $other = Coach::factory()->create();

        // A different coach is a different browser session.
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->actingAs($other)->getJson('/api/settings/check-in-form')
            ->assertJsonPath('data.is_default', true);
    }
}
