<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class HeroMediaService
{
    public const DEFAULT_IMAGE_URL = '/images/hero/hero-landscape.webp';

    public static function localUrl(?string $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        if (str_starts_with($url, '/storage/') || str_starts_with($url, '/images/')) {
            return $url;
        }

        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && (str_starts_with($path, '/storage/') || str_starts_with($path, '/images/'))
            ? $path
            : null;
    }

    public function storeImage(UploadedFile $file): string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            throw new RuntimeException('The GD WebP image extension is required to process hero images.');
        }

        $contents = file_get_contents($file->getRealPath());
        if ($contents === false) {
            throw new RuntimeException('The uploaded hero image could not be read.');
        }

        $source = @imagecreatefromstring($contents);
        if ($source === false) {
            throw new RuntimeException('The uploaded hero image is invalid.');
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $targetWidth = 1600;
        $targetHeight = 900;
        $sourceRatio = $sourceWidth / max(1, $sourceHeight);
        $targetRatio = $targetWidth / $targetHeight;

        if ($sourceRatio > $targetRatio) {
            $cropHeight = $sourceHeight;
            $cropWidth = (int) round($sourceHeight * $targetRatio);
            $sourceX = (int) floor(($sourceWidth - $cropWidth) / 2);
            $sourceY = 0;
        } else {
            $cropWidth = $sourceWidth;
            $cropHeight = (int) round($sourceWidth / $targetRatio);
            $sourceX = 0;
            $sourceY = (int) floor(($sourceHeight - $cropHeight) / 2);
        }

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($canvas, true);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, $sourceX, $sourceY, $targetWidth, $targetHeight, $cropWidth, $cropHeight);

        ob_start();
        $written = imagewebp($canvas, null, 82);
        $webp = ob_get_clean();
        imagedestroy($source);
        imagedestroy($canvas);

        if (! $written || ! is_string($webp) || $webp === '') {
            throw new RuntimeException('The uploaded hero image could not be optimized.');
        }

        $path = 'branding/hero/'.Str::uuid().'.webp';
        Storage::disk('public')->put($path, $webp);

        return '/storage/'.$path;
    }

    public function storeVideo(UploadedFile $file): string
    {
        $path = $file->store('branding/hero-demo', 'public');

        if (! is_string($path)) {
            throw new RuntimeException('The demo video could not be stored.');
        }

        return '/storage/'.$path;
    }

    public function removeManagedAsset(?string $url): void
    {
        $localUrl = self::localUrl($url);
        if (! is_string($localUrl) || ! str_starts_with($localUrl, '/storage/')) {
            return;
        }

        $path = ltrim((string) str($localUrl)->after('/storage/'), '/');
        if (! str_starts_with($path, 'branding/hero/') && ! str_starts_with($path, 'branding/hero-demo/')) {
            return;
        }

        Storage::disk('public')->delete($path);
    }
}
