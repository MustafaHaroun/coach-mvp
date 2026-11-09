<?php

namespace Tests\Feature;

use App\Enums\CheckInStatus;
use App\Enums\LinkPurpose;
use App\Mail\CheckInReply;
use App\Mail\CheckInRequest;
use App\Mail\DeletionRequested;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\Photo;
use App\Services\ClientLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToWriteFile;
use Tests\TestCase;

class CheckInFlowTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private CheckIn $checkIn;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake();
        Storage::disk()->buildTemporaryUrlsUsing(
            fn (string $path, $expiration) => 'https://signed.test/'.$path.'?expires='.$expiration->getTimestamp()
        );

        $this->client = Client::factory()->create(['status' => 'active']);
        $this->checkIn = CheckIn::factory()->for($this->client)->create();
        $url = app(ClientLinks::class)->create($this->client, LinkPurpose::CheckIn, now()->addDays(7), $this->checkIn);
        $this->token = substr($url, strrpos($url, '/') + 1);
    }

    /** A JPEG with an EXIF block that contains a fake GPS location. */
    private function photoWithExif(int $width = 3000, int $height = 4000): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        unset($image);

        $exif = "Exif\0\0GPSLatitude=51.5007;GPSLongitude=-0.1246";
        $segment = "\xFF\xE1".pack('n', strlen($exif) + 2).$exif;
        $withExif = substr($jpeg, 0, 2).$segment.substr($jpeg, 2);

        $path = tempnam(sys_get_temp_dir(), 'photo').'.jpg';
        file_put_contents($path, $withExif);

        return new UploadedFile($path, 'IMG_0001.jpg', 'image/jpeg', null, true);
    }

    private function submit(array $overrides = [])
    {
        return $this->postJson("/api/public/links/{$this->token}/check-in", [
            'weight_kg' => 79.4,
            'measurements' => ['waist_cm' => 84],
            'adherence' => 8,
            'notes' => 'Felt great, one takeaway on Saturday.',
            ...$overrides,
        ]);
    }

    public function test_photos_are_resized_stripped_of_metadata_and_stored_privately(): void
    {
        $this->post("/api/public/links/{$this->token}/check-in/photos", [
            'pose' => 'front',
            'photo' => $this->photoWithExif(),
        ], ['Accept' => 'application/json'])->assertCreated();

        $photo = Photo::withoutGlobalScopes()->sole();
        $this->assertSame($this->client->coach_id, $photo->coach_id);
        $this->assertStringStartsWith("coaches/{$this->client->coach_id}/clients/{$this->client->id}/photos/", $photo->path);
        $this->assertSame(1500, $photo->width);
        $this->assertSame(2000, $photo->height);

        $stored = Storage::get($photo->path);
        $this->assertStringNotContainsString('GPSLatitude', $stored);
        $this->assertStringNotContainsString('Exif', $stored);
    }

    public function test_uploading_the_same_pose_again_replaces_the_photo(): void
    {
        foreach ([1, 2] as $_) {
            $this->post("/api/public/links/{$this->token}/check-in/photos", [
                'pose' => 'side', 'photo' => UploadedFile::fake()->image('side.jpg', 800, 1200),
            ], ['Accept' => 'application/json'])->assertCreated();
        }

        $this->assertSame(1, Photo::withoutGlobalScopes()->count());
        $this->assertCount(1, Storage::allFiles());
    }

    public function test_images_with_too_many_pixels_are_refused(): void
    {
        // A tiny file whose PNG header claims 30 megapixels ("decompression bomb").
        $ihdr = pack('NNCCCCC', 6000, 5000, 8, 2, 0, 0, 0);
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $png = "\x89PNG\r\n\x1a\n".$chunk('IHDR', $ihdr).$chunk('IDAT', gzcompress('')).$chunk('IEND', '');

        $this->post("/api/public/links/{$this->token}/check-in/photos", [
            'pose' => 'front', 'photo' => UploadedFile::fake()->createWithContent('bomb.png', $png),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('photo');

        $this->assertCount(0, Storage::allFiles());
    }

    public function test_uploads_must_be_real_images_of_an_allowed_type_and_size(): void
    {
        $cases = [
            UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->createWithContent('fake.jpg', '<?php echo "not an image";'),
            UploadedFile::fake()->image('huge.jpg')->size(16000),
            UploadedFile::fake()->image('anim.gif'),
        ];

        foreach ($cases as $file) {
            $this->post("/api/public/links/{$this->token}/check-in/photos", [
                'pose' => 'front', 'photo' => $file,
            ], ['Accept' => 'application/json'])->assertUnprocessable();
        }

        $this->assertSame(0, Photo::withoutGlobalScopes()->count());
        $this->assertCount(0, Storage::allFiles());
    }

    public function test_client_submits_a_check_in(): void
    {
        $this->submit()->assertCreated();

        $checkIn = $this->checkIn->fresh();
        $this->assertSame(CheckInStatus::Submitted, $checkIn->status);
        $this->assertEquals(79.4, $checkIn->weight_kg);
        $this->assertSame(8, $checkIn->adherence);
        $this->assertSame(['waist_cm' => 84], $checkIn->measurements);
        $this->assertNotNull($checkIn->submitted_at);

        // Notes are encrypted at rest.
        $this->assertStringNotContainsString('takeaway', DB::table('check_ins')->value('notes'));

        // The link is used up.
        $this->getJson("/api/public/links/{$this->token}")->assertNotFound();
        $this->submit()->assertNotFound();
    }

    public function test_check_in_validation(): void
    {
        $this->submit(['weight_kg' => null, 'adherence' => 11])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['weight_kg', 'adherence']);
    }

    public function test_coach_inbox_lists_submitted_check_ins_and_hides_pending_ones(): void
    {
        $this->submit()->assertCreated();
        CheckIn::factory()->for($this->client)->create(['due_date' => now()->subWeek()->toDateString()]); // pending

        $this->actingAs($this->client->coach)->getJson('/api/check-ins')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->checkIn->id)
            ->assertJsonPath('data.0.client.name', $this->client->name)
            ->assertJsonPath('data.0.weight_kg', 79.4);
    }

    public function test_coach_sees_photos_as_signed_urls_and_the_weight_history(): void
    {
        $older = CheckIn::factory()->for($this->client)->submitted(81.0)->create([
            'due_date' => now()->subWeek()->toDateString(),
        ]);
        $this->post("/api/public/links/{$this->token}/check-in/photos", [
            'pose' => 'front', 'photo' => UploadedFile::fake()->image('f.jpg', 600, 900),
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->submit()->assertCreated();

        $response = $this->actingAs($this->client->coach)
            ->getJson("/api/check-ins/{$this->checkIn->id}")
            ->assertOk()
            ->assertJsonPath('data.photos.0.pose', 'front')
            ->assertJsonMissingPath('data.photos.0.path')
            ->assertJsonPath('weight_history.0.weight_kg', 81)
            ->assertJsonPath('weight_history.1.weight_kg', 79.4);

        $this->assertStringStartsWith('https://signed.test/coaches/', $response->json('data.photos.0.url'));
        $this->assertNotSame($older->id, $response->json('data.id'));
    }

    public function test_coach_reviews_with_a_reply_that_is_emailed(): void
    {
        $this->submit()->assertCreated();

        $this->actingAs($this->client->coach)
            ->postJson("/api/check-ins/{$this->checkIn->id}/review", ['reply' => 'Great work, keep going!'])
            ->assertOk()
            ->assertJsonPath('data.status', 'reviewed')
            ->assertJsonPath('data.coach_reply', 'Great work, keep going!');

        Mail::assertQueued(CheckInReply::class, fn ($m) => $m->hasTo($this->client->email));
        $this->assertNotNull($this->checkIn->fresh()->reply_sent_at);
    }

    public function test_coach_can_mark_reviewed_without_a_reply(): void
    {
        $this->submit()->assertCreated();

        $this->actingAs($this->client->coach)
            ->postJson("/api/check-ins/{$this->checkIn->id}/review", [])
            ->assertOk()
            ->assertJsonPath('data.status', 'reviewed');

        Mail::assertNotQueued(CheckInReply::class);
    }

    public function test_pending_check_ins_cannot_be_reviewed_but_can_be_resent(): void
    {
        $this->actingAs($this->client->coach)
            ->postJson("/api/check-ins/{$this->checkIn->id}/review", [])
            ->assertStatus(409);

        $this->actingAs($this->client->coach)
            ->postJson("/api/check-ins/{$this->checkIn->id}/resend")
            ->assertOk()
            ->assertJsonPath('data.url', fn ($url) => str_contains($url, '/h/')); // the client's personal page

        Mail::assertQueued(CheckInRequest::class);
    }

    public function test_client_can_request_deletion_and_the_coach_is_told(): void
    {
        $this->postJson("/api/public/links/{$this->token}/deletion-request")->assertCreated();
        $this->postJson("/api/public/links/{$this->token}/deletion-request")->assertCreated(); // no duplicate

        Mail::assertQueued(DeletionRequested::class, 1);
        Mail::assertQueued(DeletionRequested::class, fn ($m) => $m->hasTo($this->client->coach->email));

        $this->actingAs($this->client->coach)->getJson('/api/deletion-requests')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.client.id', $this->client->id);

        $this->actingAs($this->client->coach)->getJson("/api/clients/{$this->client->id}")
            ->assertJsonPath('data.deletion_requested', true);
    }

    public function test_deleting_a_client_removes_their_photos_from_storage(): void
    {
        $this->post("/api/public/links/{$this->token}/check-in/photos", [
            'pose' => 'front', 'photo' => UploadedFile::fake()->image('f.jpg', 600, 900),
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->assertCount(1, Storage::allFiles());

        $this->actingAs($this->client->coach)->deleteJson("/api/clients/{$this->client->id}")->assertNoContent();

        $this->assertCount(0, Storage::allFiles());
        $this->assertSame(0, CheckIn::withoutGlobalScopes()->count());
        $this->assertSame(0, Photo::withoutGlobalScopes()->count());
    }

    public function test_a_photo_that_cannot_be_stored_is_an_error_not_a_broken_record(): void
    {
        // Storage is unreachable (e.g. misconfigured). The client must see an error,
        // and no photo row may point at a file that doesn't exist.
        Storage::shouldReceive('put')->andThrow(UnableToWriteFile::atLocation('somewhere', 'connection refused'));

        $this->post("/api/public/links/{$this->token}/check-in/photos", [
            'pose' => 'front', 'photo' => UploadedFile::fake()->image('f.jpg', 600, 900),
        ], ['Accept' => 'application/json'])->assertServerError();

        $this->assertSame(0, Photo::withoutGlobalScopes()->count());
    }

    public function test_photo_urls_are_signed_for_the_browser_facing_storage_address(): void
    {
        config([
            'filesystems.signing_disk' => 's3-browser',
            'filesystems.disks.s3-browser.endpoint' => 'http://localhost:8333',
            'filesystems.disks.s3-browser.bucket' => 'coach-private',
            'filesystems.disks.s3-browser.use_path_style_endpoint' => true,
            'filesystems.disks.s3-browser.key' => 'k',
            'filesystems.disks.s3-browser.secret' => 's',
            'filesystems.disks.s3-browser.region' => 'us-east-1',
        ]);
        $photo = Photo::forceCreate([
            'coach_id' => $this->client->coach_id, 'client_id' => $this->client->id, 'check_in_id' => $this->checkIn->id,
            'pose' => 'front', 'path' => 'coaches/1/clients/1/photos/a.jpg', 'size_bytes' => 1, 'width' => 1, 'height' => 1,
        ]);

        $url = $photo->temporaryUrl();

        $this->assertStringStartsWith('http://localhost:8333/coach-private/coaches/1/clients/1/photos/a.jpg?', $url);
        $this->assertStringContainsString('X-Amz-Signature=', $url);
        $this->assertStringContainsString('X-Amz-Expires=600', $url);
    }
}
