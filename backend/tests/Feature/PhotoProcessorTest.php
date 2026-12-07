<?php

namespace Tests\Feature;

use App\Exceptions\DomainException;
use App\Services\PhotoProcessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoProcessorTest extends TestCase
{
    /** JPEG with an APP1/EXIF segment that contains a fake GPS marker. */
    public static function jpegWithExif(int $w = 800, int $h = 600): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 120, 40));
        ob_start();
        imagejpeg($img);
        $jpeg = ob_get_clean();
        imagedestroy($img);

        // TIFF header (little endian) + IFD with one entry (Orientation = 1).
        $tiff = "II\x2A\x00\x08\x00\x00\x00".pack('v', 1).pack('vvVV', 0x0112, 3, 1, 1).pack('V', 0);
        $payload = "Exif\x00\x00".$tiff.'GPS-SECRET-LOCATION';
        $app1 = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

        return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
    }

    public function test_exif_is_removed_and_image_resized(): void
    {
        Storage::fake('private');
        $raw = self::jpegWithExif(3000, 1500);
        $this->assertStringContainsString('GPS-SECRET-LOCATION', $raw);
        $file = UploadedFile::fake()->createWithContent('ticket.jpg', $raw);

        $stored = app(PhotoProcessor::class)->store($file, 'private', '1/test');
        $out = Storage::disk('private')->get($stored['path']);

        $this->assertStringNotContainsString('GPS-SECRET-LOCATION', $out);
        $this->assertStringNotContainsString('Exif', $out);
        [$w, $h] = getimagesizefromstring($out);
        $this->assertSame(2000, $w);
        $this->assertSame(1000, $h);
        $this->assertSame(hash('sha256', $raw), $stored['sha256']);
    }

    public function test_rejects_wrong_type_and_too_big_files(): void
    {
        Storage::fake('private');
        $processor = app(PhotoProcessor::class);

        try {
            $processor->store(UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf'), 'private', 'x');
            $this->fail('pdf accepted');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Formato no permitido', $e->getMessage());
        }

        try {
            $processor->store(UploadedFile::fake()->image('big.jpg')->size(config('warrantyloop.photos.max_kb') + 1), 'private', 'x');
            $this->fail('big file accepted');
        } catch (DomainException $e) {
            $this->assertStringContainsString('supera el máximo', $e->getMessage());
        }
    }
}
