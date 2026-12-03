<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MediaOptimizationService
{
    /**
     * Skip synchronous ImageKit upload for very large files (> 100MB) so completion
     * requests do not time out waiting on external cloud upload/transcoding.
     */
    protected const int IMAGEKIT_MAX_SOURCE_BYTES = 100 * 1024 * 1024;

    /**
     * Determine whether ImageKit optimization credentials are configured.
     */
    public function isConfigured(): bool
    {
        return ! empty(config('services.imagekit.private_key'));
    }

    /**
     * Optimize an image or video via ImageKit (when configured) and save locally under public/uploads/.
     * ImageKit is used strictly for compression/transcoding; temporary cloud files are deleted immediately.
     */
    public function optimizeAndSaveLocal(
        string $sourcePath,
        string $kind,
        string $subDirectory,
        ?string $fallbackExtension = null,
        ?string $filenamePrefix = null
    ): string {
        $sanitizedSubDir = trim(str_replace(['..', '\\'], ['', '/'], $subDirectory), '/');
        $targetDirectory = public_path('uploads/'.$sanitizedSubDir);

        if (! File::isDirectory($targetDirectory)) {
            File::makeDirectory($targetDirectory, 0755, true, true);
        }

        $detectedExt = $fallbackExtension ?: pathinfo($sourcePath, PATHINFO_EXTENSION) ?: ($kind === 'video' ? 'mp4' : 'jpg');
        $isSvg = strtolower($detectedExt) === 'svg';
        $sourceSize = File::exists($sourcePath) ? (int) filesize($sourcePath) : 0;

        if ($this->isConfigured() && ! $isSvg && $sourceSize <= self::IMAGEKIT_MAX_SOURCE_BYTES) {
            $optimizedPath = $this->tryOptimizeViaImageKit(
                $sourcePath,
                $kind,
                $sanitizedSubDir,
                $targetDirectory,
                $filenamePrefix
            );

            if ($optimizedPath !== null) {
                return $optimizedPath;
            }
        }

        return $this->saveDirectLocal($sourcePath, $kind, $sanitizedSubDir, $targetDirectory, $detectedExt, $filenamePrefix);
    }

    /**
     * Upload temporarily to ImageKit, stream the compressed transformation locally, and delete from ImageKit.
     */
    protected function tryOptimizeViaImageKit(
        string $sourcePath,
        string $kind,
        string $sanitizedSubDir,
        string $targetDirectory,
        ?string $filenamePrefix = null
    ): ?string {
        $privateKey = (string) config('services.imagekit.private_key');
        $tempFolder = (string) config('services.imagekit.temp_folder', '/wendeCosmotic/_tmp_optimize');
        $fileId = null;

        try {
            $stream = fopen($sourcePath, 'rb');
            if ($stream === false) {
                return null;
            }

            try {
                $uploadResponse = Http::withBasicAuth($privateKey, '')
                    ->timeout(600)
                    ->connectTimeout(30)
                    ->attach('file', $stream, basename($sourcePath))
                    ->post('https://upload.imagekit.io/api/v1/files/upload', [
                        'fileName' => basename($sourcePath),
                        'folder' => $tempFolder,
                        'useUniqueFileName' => 'true',
                    ]);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            if (! $uploadResponse->successful()) {
                Log::warning('ImageKit temporary upload failed; falling back to local storage.', [
                    'status' => $uploadResponse->status(),
                    'body' => $uploadResponse->body(),
                ]);

                return null;
            }

            $fileId = $uploadResponse->json('fileId');
            $uploadedUrl = $uploadResponse->json('url');

            if (! $fileId || ! $uploadedUrl) {
                return null;
            }

            $transformation = $kind === 'video'
                ? 'f-mp4,vc-h264,ac-aac,q-75,w-1920,c-at_max'
                : 'f-webp,q-82,w-1920,c-at_max';

            $separator = str_contains($uploadedUrl, '?') ? '&' : '?';
            $optimizedUrl = $uploadedUrl.$separator.'tr='.$transformation;

            $targetExt = $kind === 'video' ? 'mp4' : 'webp';
            $filename = $this->generateFilename($kind, $targetExt, $filenamePrefix);
            $destinationPath = $targetDirectory.DIRECTORY_SEPARATOR.$filename;

            $downloaded = $this->downloadWithRetry($optimizedUrl, $destinationPath, $kind === 'video' ? 6 : 2);
            if (! $downloaded) {
                if (File::exists($destinationPath)) {
                    File::delete($destinationPath);
                }

                return null;
            }

            return "uploads/{$sanitizedSubDir}/{$filename}";
        } catch (\Throwable $e) {
            Log::warning('ImageKit optimization error; falling back to local storage.', [
                'message' => $e->getMessage(),
            ]);

            return null;
        } finally {
            if ($fileId) {
                try {
                    Http::withBasicAuth($privateKey, '')
                        ->timeout(30)
                        ->delete("https://api.imagekit.io/v1/files/{$fileId}");
                } catch (\Throwable $cleanupEx) {
                    Log::warning('Failed to delete temporary ImageKit asset.', [
                        'fileId' => $fileId,
                        'message' => $cleanupEx->getMessage(),
                    ]);
                }
            }
        }
    }

    /**
     * Stream optimized asset from ImageKit directly to disk, retrying async transcode statuses (202/423/503).
     */
    protected function downloadWithRetry(string $url, string $destinationPath, int $maxAttempts): bool
    {
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $response = Http::timeout(600)
                ->connectTimeout(30)
                ->sink($destinationPath)
                ->get($url);

            if ($response->successful() && File::exists($destinationPath) && filesize($destinationPath) > 0) {
                return true;
            }

            if (in_array($response->status(), [202, 423, 503], true) && $attempt < $maxAttempts) {
                sleep(min(5, $attempt * 2));

                continue;
            }

            return false;
        }

        return false;
    }

    /**
     * Stream source file directly into local public/uploads/ without buffering into RAM.
     */
    protected function saveDirectLocal(
        string $sourcePath,
        string $kind,
        string $sanitizedSubDir,
        string $targetDirectory,
        string $extension,
        ?string $filenamePrefix = null
    ): string {
        $filename = $this->generateFilename($kind, $extension, $filenamePrefix);
        $destinationPath = $targetDirectory.DIRECTORY_SEPARATOR.$filename;

        $in = fopen($sourcePath, 'rb');
        $out = fopen($destinationPath, 'wb');

        if ($in === false || $out === false) {
            if (is_resource($in)) {
                fclose($in);
            }
            if (is_resource($out)) {
                fclose($out);
            }
            throw new \RuntimeException('Unable to stream uploaded media file to local storage.');
        }

        try {
            stream_copy_to_stream($in, $out);
        } finally {
            fclose($in);
            fclose($out);
        }

        return "uploads/{$sanitizedSubDir}/{$filename}";
    }

    protected function generateFilename(string $kind, string $extension, ?string $filenamePrefix = null): string
    {
        $prefix = $filenamePrefix ?: ($kind === 'video' ? 'vid' : 'img');

        return sprintf('%s_%s_%s.%s', $prefix, date('Ymd_His'), Str::random(16), strtolower($extension));
    }
}
