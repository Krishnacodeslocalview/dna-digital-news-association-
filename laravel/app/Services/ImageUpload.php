<?php
namespace App\Services;

use Illuminate\Http\Request;

class ImageUpload
{
    public function encode(Request $request): ?string
    {
        $request->validate(['image' => 'nullable|file|max:5120|mimetypes:image/jpeg,image/png,image/webp']);
        if (!$request->hasFile('image')) return null;
        $file = $request->file('image');
        $contents = file_get_contents($file->getRealPath());
        $size = @getimagesizefromstring($contents);
        abort_unless($size && in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true), 415, 'Choose a valid JPEG, PNG or WebP image.');
        abort_if($size[0] * $size[1] > 24000000, 422, 'Image exceeds 24 megapixels.');
        abort_unless(function_exists('imagewebp'), 503, 'Enable PHP GD with WebP support for uploads.');
        $image = @imagecreatefromstring($contents);
        abort_unless($image, 415, 'The image could not be decoded.');
        if (max($size[0], $size[1]) > 2000) {
            $ratio = 2000 / max($size[0], $size[1]);
            $image = imagescale($image, max(1, (int) ($size[0] * $ratio)), max(1, (int) ($size[1] * $ratio)));
        }
        abort_unless($image, 415, 'The image could not be resized.');
        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        try { $success = imagewebp($image, null, 84); }
        finally { $result = ob_get_clean(); }
        abort_unless($success && $result, 415, 'The image could not be encoded.');
        return $result;
    }
}

