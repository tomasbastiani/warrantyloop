<?php

namespace Database\Seeders;

/**
 * Generic generated images for the demo (no real brands or photos).
 */
class DemoImages
{
    private static function font(): int
    {
        return 5; // built-in GD font
    }

    private static function hex($img, string $hex): int
    {
        $hex = ltrim($hex, '#');

        return imagecolorallocate($img, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
    }

    private static function centered($img, string $text, int $y, int $color): void
    {
        $w = imagefontwidth(self::font()) * strlen($text);
        imagestring($img, self::font(), (int) ((imagesx($img) - $w) / 2), $y, $text, $color);
    }

    private static function png($img): string
    {
        ob_start();
        imagepng($img);
        imagedestroy($img);

        return (string) ob_get_clean();
    }

    private static function jpeg($img): string
    {
        ob_start();
        imagejpeg($img, null, 80);
        imagedestroy($img);

        return (string) ob_get_clean();
    }

    /** Square product illustration: colored disc with the model initials. */
    public static function product(string $label, string $color): string
    {
        $img = imagecreatetruecolor(480, 480);
        imagefill($img, 0, 0, self::hex($img, '#F5F5F4'));
        imagefilledellipse($img, 240, 210, 300, 300, self::hex($img, $color));
        imagefilledrectangle($img, 140, 360, 340, 380, self::hex($img, '#A8A29E'));
        self::centered($img, $label, 200, self::hex($img, '#FFFFFF'));
        self::centered($img, 'Imagen ilustrativa', 420, self::hex($img, '#57534E'));

        return self::png($img);
    }

    /** Fake purchase ticket (clearly marked as an example). */
    public static function receipt(string $store, string $date, string $product, int $seed): string
    {
        $img = imagecreatetruecolor(320, 460);
        imagefill($img, 0, 0, self::hex($img, '#FFFFFF'));
        $ink = self::hex($img, '#292524');
        $muted = self::hex($img, '#A8A29E');
        self::centered($img, $store, 20, $ink);
        self::centered($img, 'TICKET DE EJEMPLO', 44, $muted);
        imagestring($img, 3, 20, 90, "Fecha: {$date}", $ink);
        imagestring($img, 3, 20, 115, substr($product, 0, 38), $ink);
        for ($i = 0; $i < 6; $i++) {
            imageline($img, 20, 160 + $i * 28, 300, 160 + $i * 28, $muted);
        }
        imagestring($img, 3, 20, 340, 'Comprobante N '.str_pad((string) $seed, 8, '0', STR_PAD_LEFT), $ink);
        self::centered($img, 'Sin validez fiscal', 420, $muted);

        return self::jpeg($img);
    }

    /** Generic "claim photo": abstract shapes and a caption. */
    public static function claimPhoto(string $caption, int $seed): string
    {
        mt_srand($seed);
        $img = imagecreatetruecolor(800, 600);
        imagefill($img, 0, 0, self::hex($img, '#D6D3D1'));
        $palette = ['#78716C', '#57534E', '#C2410C', '#44403C', '#A8A29E'];
        for ($i = 0; $i < 6; $i++) {
            imagefilledrectangle($img, mt_rand(0, 600), mt_rand(0, 400), mt_rand(200, 800), mt_rand(200, 600), self::hex($img, $palette[$i % 5]));
        }
        imagefilledrectangle($img, 0, 540, 800, 600, self::hex($img, '#1C1917'));
        self::centered($img, 'Foto de ejemplo - '.$caption, 560, self::hex($img, '#FFFFFF'));
        mt_srand();

        return self::jpeg($img);
    }
}
