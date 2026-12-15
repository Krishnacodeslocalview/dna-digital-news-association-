<?php

namespace App\Services;

final class NewsPreview
{
    public static function metadata(?string $image): ?array
    {
        $size = $image ? @getimagesizefromstring($image) : false;
        if (!$size) return null;

        $jpeg = function_exists('imagejpeg') && function_exists('imagecreatefromstring')
            && ($size[2] !== IMAGETYPE_WEBP || function_exists('imagecreatefromwebp'));
        $scale = $jpeg ? min(1, 1200 / max($size[0], $size[1])) : 1;
        return [
            'width' => max(1, (int) round($size[0] * $scale)),
            'height' => max(1, (int) round($size[1] * $scale)),
            'mime' => $jpeg ? 'image/jpeg' : $size['mime'],
            'version' => substr(hash('sha256', $image), 0, 16),
            'convert' => $jpeg,
        ];
    }

    public static function response(string $image)
    {
        $meta = self::metadata($image);
        abort_unless($meta, 404);
        if ($meta['convert']) {
            $source = @imagecreatefromstring($image);
            abort_unless($source, 404);
            $canvas = imagecreatetruecolor($meta['width'], $meta['height']);
            imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $meta['width'], $meta['height'], imagesx($source), imagesy($source));
            ob_start();
            try {
                imagejpeg($canvas, null, 82);
            } finally {
                $image = ob_get_clean();
            }
        }
        return response($image, 200, [
            'Content-Type' => $meta['mime'],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
