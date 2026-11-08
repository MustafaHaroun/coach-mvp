<?php

namespace App\Services;

use App\Enums\PhotoPose;
use App\Models\CheckIn;
use App\Models\Photo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores progress photos in private storage.
 *
 * Every photo is decoded and re-encoded as JPEG. That removes all metadata
 * (EXIF, including GPS location), caps the size and makes sure the file
 * really is an image. The client pages already shrink photos on the phone;
 * this is the server-side guarantee.
 */
class PhotoStorage
{
    public const MAX_EDGE = 2000;

    // Refuse "decompression bomb" images. 25 MP covers phone cameras (usually 12 MP) and
    // keeps decoding within the 256 MB PHP memory limit (GD uses ~4 bytes per pixel).
    public const MAX_SOURCE_PIXELS = 25_000_000;

    public function store(UploadedFile $file, CheckIn $checkIn, PhotoPose $pose): Photo
    {
        $info = @getimagesize($file->getRealPath());
        if (! $info || $info[0] * $info[1] > self::MAX_SOURCE_PIXELS) {
            throw ValidationException::withMessages(['photo' => 'This photo could not be read. Please try another one.']);
        }

        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw ValidationException::withMessages(['photo' => 'This photo could not be read. Please try another one.']);
        }

        [$width, $height] = [imagesx($source), imagesy($source)];
        $scale = min(1, self::MAX_EDGE / max($width, $height));
        $image = $source;
        if ($scale < 1) {
            $image = imagescale($source, (int) round($width * $scale), (int) round($height * $scale), IMG_BICUBIC);
            unset($source); // free the full-size image straight away
        }

        ob_start();
        imagejpeg($image, null, 85);
        $jpeg = (string) ob_get_clean();

        $path = sprintf(
            '%s/photos/%s.jpg',
            self::clientDirectory($checkIn->coach_id, $checkIn->client_id),
            Str::uuid(),
        );
        Storage::put($path, $jpeg, ['visibility' => 'private', 'ContentType' => 'image/jpeg']);

        // One photo per pose per check-in: replace an earlier upload.
        $existing = Photo::withoutGlobalScopes()
            ->where('check_in_id', $checkIn->id)
            ->where('pose', $pose)
            ->first();
        if ($existing) {
            Storage::delete($existing->path);
            $existing->delete();
        }

        $photo = new Photo([
            'client_id' => $checkIn->client_id,
            'check_in_id' => $checkIn->id,
            'pose' => $pose,
            'path' => $path,
            'size_bytes' => strlen($jpeg),
            'width' => imagesx($image),
            'height' => imagesy($image),
        ]);
        $photo->coach_id = $checkIn->coach_id;
        $photo->save();

        return $photo;
    }

    /** Every file belonging to a client lives under this folder, so deleting a client removes them all. */
    public static function clientDirectory(int $coachId, int $clientId): string
    {
        return "coaches/{$coachId}/clients/{$clientId}";
    }
}
