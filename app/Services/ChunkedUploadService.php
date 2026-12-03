<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ChunkedUploadService
{
    public const int CHUNK_SIZE = 8 * 1024 * 1024; // 8MB per chunk for fast, reliable large uploads

    public const int MAX_VIDEO_FILE_SIZE = 1024 * 1024 * 1024; // 1GB max for videos

    public const int MAX_IMAGE_FILE_SIZE = 5 * 1024 * 1024 * 1024; // 5GB for images

    protected const array ALLOWED_IMAGE_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/svg+xml' => 'svg',
    ];

    protected const array ALLOWED_VIDEO_MIMES = [
        'video/mp4' => 'mp4',
        'video/x-m4v' => 'mp4',
        'application/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/ogg' => 'ogv',
        'video/quicktime' => 'mov',
        'video/x-matroska' => 'mkv',
        'video/matroska' => 'mkv',
    ];

    public function __construct(
        protected MediaOptimizationService $mediaOptimizationService
    ) {}

    /**
     * Initialize a chunked upload session in temporary storage.
     *
     * @return array{upload_id: string, chunk_size: int}
     */
    public function init(
        string $filename,
        string $mimeType,
        int $totalSize,
        int $totalChunks,
        string $kind,
        string $subDirectory
    ): array {
        if ($kind === 'video' && ($totalSize < 1 || $totalSize > self::MAX_VIDEO_FILE_SIZE)) {
            throw ValidationException::withMessages([
                'total_size' => ['Video file size must be between 1 byte and 1GB.'],
            ]);
        }

        if ($kind !== 'video' && ($totalSize < 1 || $totalSize > self::MAX_IMAGE_FILE_SIZE)) {
            throw ValidationException::withMessages([
                'total_size' => ['Image file size must be between 1 byte and 5GB.'],
            ]);
        }

        $allowedMap = $kind === 'video' ? self::ALLOWED_VIDEO_MIMES : self::ALLOWED_IMAGE_MIMES;
        if (! empty($mimeType) && ! array_key_exists($mimeType, $allowedMap)) {
            throw ValidationException::withMessages([
                'mime_type' => ["Unsupported {$kind} format ({$mimeType})."],
            ]);
        }

        $uploadId = (string) Str::uuid();
        $sessionDir = $this->sessionDirectory($uploadId);

        File::makeDirectory($sessionDir, 0755, true, true);

        File::put($sessionDir.DIRECTORY_SEPARATOR.'meta.json', json_encode([
            'upload_id' => $uploadId,
            'filename' => basename($filename),
            'mime_type' => $mimeType,
            'total_size' => $totalSize,
            'total_chunks' => $totalChunks,
            'kind' => $kind,
            'sub_directory' => trim(str_replace(['..', '\\'], ['', '/'], $subDirectory), '/'),
            'created_at' => now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR));

        return [
            'upload_id' => $uploadId,
            'chunk_size' => self::CHUNK_SIZE,
        ];
    }

    /**
     * Persist an individual uploaded chunk to disk.
     *
     * @return array{chunk_index: int, total_chunks: int}
     */
    public function storeChunk(string $uploadId, int $chunkIndex, UploadedFile $chunk): array
    {
        $meta = $this->readMeta($uploadId);
        $totalChunks = (int) $meta['total_chunks'];

        if ($chunkIndex < 0 || $chunkIndex >= $totalChunks) {
            throw ValidationException::withMessages([
                'chunk_index' => ['Chunk index is out of range.'],
            ]);
        }

        if (! $chunk->isValid()) {
            throw ValidationException::withMessages([
                'chunk' => ['The uploaded chunk is invalid or corrupted.'],
            ]);
        }

        $sessionDir = $this->sessionDirectory($uploadId);
        $chunk->move($sessionDir, "chunk_{$chunkIndex}.part");

        return [
            'chunk_index' => $chunkIndex,
            'total_chunks' => $totalChunks,
        ];
    }

    /**
     * Stream-assemble all chunks, validate real MIME type, optimize via ImageKit, and store locally in uploads/.
     *
     * @return array{path: string, url: string, size: int}
     */
    public function complete(string $uploadId): array
    {
        $meta = $this->readMeta($uploadId);
        $sessionDir = $this->sessionDirectory($uploadId);
        $totalChunks = (int) $meta['total_chunks'];
        $kind = (string) $meta['kind'];
        $subDirectory = (string) $meta['sub_directory'];

        for ($i = 0; $i < $totalChunks; $i++) {
            if (! File::exists($sessionDir.DIRECTORY_SEPARATOR."chunk_{$i}.part")) {
                throw ValidationException::withMessages([
                    'upload_id' => ["Missing chunk {$i} of {$totalChunks}."],
                ]);
            }
        }

        $clientExt = pathinfo((string) $meta['filename'], PATHINFO_EXTENSION) ?: ($kind === 'video' ? 'mp4' : 'jpg');
        $assembledPath = $sessionDir.DIRECTORY_SEPARATOR.'assembled.'.$clientExt;

        try {
            $out = fopen($assembledPath, 'wb');
            if ($out === false) {
                throw new \RuntimeException('Failed to create assembled upload file.');
            }

            try {
                for ($i = 0; $i < $totalChunks; $i++) {
                    $chunkPath = $sessionDir.DIRECTORY_SEPARATOR."chunk_{$i}.part";
                    $in = fopen($chunkPath, 'rb');
                    if ($in === false) {
                        throw new \RuntimeException("Failed to read chunk {$i}.");
                    }
                    try {
                        stream_copy_to_stream($in, $out);
                    } finally {
                        fclose($in);
                    }
                    File::delete($chunkPath);
                }
            } finally {
                fclose($out);
            }

            $assembledSize = (int) filesize($assembledPath);
            if ($kind === 'video' && $assembledSize > self::MAX_VIDEO_FILE_SIZE) {
                throw ValidationException::withMessages([
                    'file' => ['Video file must not exceed 1GB.'],
                ]);
            }

            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $realMime = $finfo->file($assembledPath) ?: '';
            $allowedMap = $kind === 'video' ? self::ALLOWED_VIDEO_MIMES : self::ALLOWED_IMAGE_MIMES;

            if (! array_key_exists($realMime, $allowedMap)) {
                throw ValidationException::withMessages([
                    'file' => ["Invalid {$kind} file content ({$realMime})."],
                ]);
            }

            $trustedExt = $allowedMap[$realMime];

            if ($realMime === 'image/svg+xml') {
                $contents = File::get($assembledPath);
                if ($contents && preg_match('/<script|javascript:|onload|onerror|onclick/i', $contents)) {
                    throw ValidationException::withMessages([
                        'file' => ['The SVG file contains potentially unsafe scripts.'],
                    ]);
                }
            }

            $storedRelativePath = $this->mediaOptimizationService->optimizeAndSaveLocal(
                sourcePath: $assembledPath,
                kind: $kind,
                subDirectory: $subDirectory,
                fallbackExtension: $trustedExt
            );

            $fullPublicPath = public_path($storedRelativePath);

            return [
                'path' => $storedRelativePath,
                'url' => url($storedRelativePath),
                'size' => File::exists($fullPublicPath) ? (int) filesize($fullPublicPath) : 0,
            ];
        } finally {
            File::deleteDirectory($sessionDir);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function readMeta(string $uploadId): array
    {
        if (! Str::isUuid($uploadId)) {
            throw ValidationException::withMessages([
                'upload_id' => ['Invalid upload session identifier.'],
            ]);
        }

        $metaPath = $this->sessionDirectory($uploadId).DIRECTORY_SEPARATOR.'meta.json';
        if (! File::exists($metaPath)) {
            abort(404, 'Upload session not found or expired.');
        }

        return json_decode(File::get($metaPath), true, 512, JSON_THROW_ON_ERROR);
    }

    protected function sessionDirectory(string $uploadId): string
    {
        return storage_path('app/private/chunk_uploads/'.$uploadId);
    }
}
