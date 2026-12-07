<?php

namespace App\Services;

use App\Exceptions\DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Validates and normalises uploaded photos: allowed types and size, resize to
 * the configured longest side and re-encode (which drops all EXIF metadata,
 * including GPS location). Orientation from EXIF is applied before dropping it.
 */
class PhotoProcessor
{
    public const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public const HEIC_MIMES = ['image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence'];

    /**
     * Stores the processed image and returns path, mime, size and sha256 of the original upload.
     *
     * @return array{path:string, mime:string, size:int, sha256:string}
     */
    public function store(UploadedFile $file, string $disk, string $directory): array
    {
        $maxKb = (int) config('warrantyloop.photos.max_kb');
        if ($file->getSize() > $maxKb * 1024) {
            throw new DomainException('La foto supera el máximo de '.round($maxKb / 1024).' MB.');
        }

        $mime = $file->getMimeType();
        $sha256 = hash_file('sha256', $file->getRealPath());

        if (in_array($mime, self::HEIC_MIMES, true) || in_array(strtolower($file->getClientOriginalExtension()), ['heic', 'heif'], true)) {
            // GD cannot decode HEIC and Imagick is not available in this environment.
            throw new DomainException('El formato HEIC no es compatible. Elegí la foto en JPG o sacá una captura de pantalla.');
        }
        if (! in_array($mime, self::MIMES, true)) {
            throw new DomainException('Formato no permitido. Subí una foto JPG, PNG o WEBP.');
        }

        $image = $this->load($file->getRealPath(), $mime);
        if (! $image) {
            throw new DomainException('No pudimos leer la imagen. Probá con otra foto.');
        }
        if ($mime === 'image/jpeg') {
            $image = $this->applyOrientation($image, $file->getRealPath());
        }
        $image = $this->resize($image, (int) config('warrantyloop.photos.max_side'));

        $keepPng = $mime === 'image/png';
        ob_start();
        if ($keepPng) {
            imagesavealpha($image, true);
            imagepng($image, null, 6);
            $outMime = 'image/png';
            $ext = 'png';
        } else {
            imagejpeg($image, null, 85);
            $outMime = 'image/jpeg';
            $ext = 'jpg';
        }
        $bytes = ob_get_clean();
        imagedestroy($image);

        $path = trim($directory, '/').'/'.Str::random(40).'.'.$ext;
        Storage::disk($disk)->put($path, $bytes);

        return ['path' => $path, 'mime' => $outMime, 'size' => strlen($bytes), 'sha256' => $sha256];
    }

    private function load(string $path, string $mime)
    {
        return match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };
    }

    private function applyOrientation($image, string $path)
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($path);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        return match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };
    }

    private function resize($image, int $maxSide)
    {
        $w = imagesx($image);
        $h = imagesy($image);
        if (max($w, $h) <= $maxSide) {
            return $image;
        }
        $ratio = $maxSide / max($w, $h);
        $nw = (int) round($w * $ratio);
        $nh = (int) round($h * $ratio);
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($image);

        return $dst;
    }
}
