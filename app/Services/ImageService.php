<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use RuntimeException;

class ImageService
{
    /**
     * Upload and compress an image, converting it to WebP.
     *
     * @param  UploadedFile  $file  The uploaded file
     * @param  string  $directory  The directory in storage/app/public
     * @param  int  $maxWidth  The maximum width of the image
     * @param  int  $quality  The quality of the WebP image (0-100)
     * @return string The public URL of the saved image
     */
    public static function uploadAndCompress(UploadedFile $file, string $directory, int $maxWidth = 1200, int $quality = 80): string
    {
        // Pengecualian untuk file SVG dan GIF, biarkan format aslinya tanpa kompresi
        if (in_array($file->getClientMimeType(), ['image/svg+xml', 'image/gif'], true)) {
            return self::storeRaw($file, $directory);
        }

        try {
            $manager = new ImageManager(new Driver);

            // Read the image (v4 syntax)
            $image = $manager->decodePath($file->getRealPath());

            // Scale down if width is greater than max width
            if ($image->width() > $maxWidth) {
                $image->scaleDown(width: $maxWidth);
            }

            $maxFileSize = 100 * 1024; // 100 KB
            $currentQuality = $quality;
            $encoded = null;

            // Loop to compress until file size is under 100KB or quality drops too low
            do {
                $encoded = $image->encode(new WebpEncoder($currentQuality));
                $currentQuality -= 10;
            } while (strlen((string) $encoded) > $maxFileSize && $currentQuality >= 20);

            $encodedString = (string) $encoded;
            if ($encodedString === '') {
                throw new RuntimeException('Encoded image output is empty.');
            }
        } catch (\Throwable $e) {
            Log::error('Image compress error: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine());

            // Fallback: If GD is not installed or compression fails, just store the raw file
            return self::storeRaw($file, $directory);
        }

        return self::storeContents($directory, $encodedString, 'webp');
    }

    /**
     * Store raw encoded image contents on the public disk.
     */
    public static function storeContents(string $directory, string $contents, string $extension = 'webp'): string
    {
        $filename = Str::random(40).'.'.ltrim($extension, '.');
        $path = trim($directory, '/').'/'.$filename;

        $stored = Storage::disk('public')->put($path, $contents);
        if ($stored !== true) {
            Log::error('Failed to store compressed image on public disk.', ['path' => $path]);
            throw new RuntimeException('Failed to store compressed image.');
        }

        return '/storage/'.$path;
    }

    /**
     * Store the raw uploaded file on the public disk without compression.
     */
    private static function storeRaw(UploadedFile $file, string $directory): string
    {
        $path = $file->store($directory, 'public');
        if (! is_string($path) || $path === '') {
            Log::error('Failed to store uploaded image on public disk.', ['directory' => $directory]);
            throw new RuntimeException('Failed to store uploaded image.');
        }

        return '/storage/'.ltrim($path, '/');
    }

    /**
     * Delete a previously stored file from the public disk when given a /storage/ URL.
     */
    public static function deletePublicFile(?string $url): void
    {
        if (! is_string($url) || ! str_starts_with($url, '/storage/')) {
            return;
        }

        $relativePath = Str::after($url, '/storage/');
        if ($relativePath !== '') {
            Storage::disk('public')->delete($relativePath);
        }
    }

    /**
     * Validate and normalize an external image URL (such as an OAuth avatar URL).
     */
    public static function sanitizeExternalUrl(?string $url, int $maxLength = 2048): ?string
    {
        if ($url === null) {
            return null;
        }

        $trimmed = trim($url);
        if ($trimmed === '' || strlen($trimmed) > $maxLength) {
            return null;
        }

        if (filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        return $trimmed;
    }
}
