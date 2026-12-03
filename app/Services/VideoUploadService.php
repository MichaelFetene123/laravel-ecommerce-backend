<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

class VideoUploadService
{
    public function __construct(
        protected MediaOptimizationService $mediaOptimizationService
    ) {}

    /**
     * Allowed video MIME types mapped to safe file extensions.
     */
    protected const array ALLOWED_MIME_TYPES = [
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/ogg' => 'ogv',
        'video/quicktime' => 'mov',
        'video/x-matroska' => 'mkv',
        'video/matroska' => 'mkv',
    ];

    /**
     * Maximum allowed video size in bytes (1 GB).
     */
    protected const int MAX_FILE_SIZE = 1024 * 1024 * 1024;

    /**
     * Upload a video file into public/uploads/{subDirectory}.
     *
     * @throws ValidationException
     */
    public function upload(UploadedFile $file, string $subDirectory = 'videos'): string
    {
        $this->validateFile($file);

        $extension = $this->determineExtension($file);

        return $this->mediaOptimizationService->optimizeAndSaveLocal(
            sourcePath: $file->getRealPath(),
            kind: 'video',
            subDirectory: $subDirectory,
            fallbackExtension: $extension,
            filenamePrefix: 'vid',
        );
    }

    /**
     * Validate video integrity and MIME type (no file size restriction).
     *
     * @throws ValidationException
     */
    protected function validateFile(UploadedFile $file): void
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                'video' => ['The uploaded video file is invalid or corrupted.'],
            ]);
        }

        if ($file->getSize() > self::MAX_FILE_SIZE) {
            throw ValidationException::withMessages([
                'video' => ['The video must not exceed 1GB in size.'],
            ]);
        }

        $mimeType = $file->getMimeType();
        if (! array_key_exists($mimeType, self::ALLOWED_MIME_TYPES)) {
            throw ValidationException::withMessages([
                'video' => ['Invalid video type. Supported formats: MP4, WEBM, OGG, MOV.'],
            ]);
        }
    }

    /**
     * Resolve a safe file extension from the validated MIME type.
     */
    protected function determineExtension(UploadedFile $file): string
    {
        $mime = $file->getMimeType();

        return self::ALLOWED_MIME_TYPES[$mime] ?? 'mp4';
    }
}
