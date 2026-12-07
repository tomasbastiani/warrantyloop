<?php

namespace App\Services;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel\ErrorCorrectionLevelMedium;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;

class QrCodeService
{
    public static function modelUrl(string $publicToken): string
    {
        return rtrim(config('warrantyloop.frontend_url'), '/').'/m/'.$publicToken;
    }

    public static function unitUrl(string $unitToken): string
    {
        return rtrim(config('warrantyloop.frontend_url'), '/').'/u/'.$unitToken;
    }

    /** @return array{body:string, mime:string} */
    public function render(string $data, string $format = 'png'): array
    {
        $builder = Builder::create()
            ->data($data)
            ->encoding(new Encoding('UTF-8'))
            ->errorCorrectionLevel(new ErrorCorrectionLevelMedium())
            ->size(600)
            ->margin(16);

        if ($format === 'svg') {
            $result = $builder->writer(new SvgWriter())->build();

            return ['body' => $result->getString(), 'mime' => 'image/svg+xml'];
        }

        $result = $builder->writer(new PngWriter())->build();

        return ['body' => $result->getString(), 'mime' => 'image/png'];
    }
}
