<?php

namespace App\Services;

use App\Models\HomepageVideo;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

class HomepageVideoService
{
    public const string CACHE_KEY = 'storefront:homepage-videos';

    public const int CACHE_TTL = 86400; // 24 hours

    public function __construct(
        protected VideoUploadService $videoUploadService,
        protected ImageUploadService $imageUploadService
    ) {}

    /**
     * Get all homepage video slots ordered for storefront and admin display.
     *
     * @return Collection<int, HomepageVideo>
     */
    public function getAll(): Collection
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            HomepageVideo::ensureDefaults();

            return HomepageVideo::query()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
        });
    }

    /**
     * Update video file, thumbnail image, title, and/or description for a slot.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateSlot(
        string $key,
        ?UploadedFile $videoFile = null,
        ?UploadedFile $thumbnailFile = null,
        array $attributes = []
    ): HomepageVideo {
        HomepageVideo::ensureDefaults();

        $slot = HomepageVideo::query()->where('key', $key)->firstOrFail();

        $oldVideoPath = $slot->video_path;
        $oldThumbnailPath = $slot->thumbnail_path;
        $newVideoPath = null;
        $newThumbnailPath = null;
        $stagedVideoPath = $attributes['staged_video_path'] ?? null;
        $stagedThumbnailPath = $attributes['staged_thumbnail_path'] ?? null;

        if ($videoFile) {
            $newVideoPath = $this->videoUploadService->upload($videoFile, 'videos');
        } elseif (is_string($stagedVideoPath) && $stagedVideoPath !== '') {
            $cleanVideo = ltrim(str_replace('\\', '/', $stagedVideoPath), '/');
            if (! File::exists(public_path($cleanVideo))) {
                throw ValidationException::withMessages([
                    'staged_video_path' => ['The uploaded video could not be found on the server.'],
                ]);
            }
            $newVideoPath = $cleanVideo;
        }

        if ($thumbnailFile) {
            $newThumbnailPath = $this->imageUploadService->upload($thumbnailFile, 'homepage');
        } elseif (is_string($stagedThumbnailPath) && $stagedThumbnailPath !== '') {
            $cleanThumb = ltrim(str_replace('\\', '/', $stagedThumbnailPath), '/');
            if (! File::exists(public_path($cleanThumb))) {
                throw ValidationException::withMessages([
                    'staged_thumbnail_path' => ['The uploaded thumbnail could not be found on the server.'],
                ]);
            }
            $newThumbnailPath = $cleanThumb;
        }

        try {
            DB::transaction(function () use ($slot, $newVideoPath, $newThumbnailPath, $attributes): void {
                if ($newVideoPath !== null) {
                    $slot->video_path = $newVideoPath;
                }

                if ($newThumbnailPath !== null) {
                    $slot->thumbnail_path = $newThumbnailPath;
                }

                foreach (['title', 'description'] as $field) {
                    if (array_key_exists($field, $attributes) && $attributes[$field] !== null) {
                        $slot->{$field} = trim((string) $attributes[$field]);
                    }
                }

                $slot->save();
            });
        } catch (\Throwable $e) {
            if ($newVideoPath !== null) {
                $this->imageUploadService->delete($newVideoPath);
            }
            if ($newThumbnailPath !== null) {
                $this->imageUploadService->delete($newThumbnailPath);
            }

            throw $e;
        }

        if ($newVideoPath !== null && $oldVideoPath && $oldVideoPath !== $newVideoPath) {
            $this->imageUploadService->delete($oldVideoPath);
        }

        if (
            $newThumbnailPath !== null &&
            $oldThumbnailPath &&
            $oldThumbnailPath !== $newThumbnailPath &&
            $oldThumbnailPath !== $slot->default_thumbnail_path
        ) {
            $this->imageUploadService->delete($oldThumbnailPath);
        }

        $this->flushCache();

        return $slot->fresh();
    }

    /**
     * Remove the uploaded video file from a slot while keeping its thumbnail and copy.
     */
    public function removeVideo(string $key): HomepageVideo
    {
        HomepageVideo::ensureDefaults();

        $slot = HomepageVideo::query()->where('key', $key)->firstOrFail();
        $oldVideoPath = $slot->video_path;

        $slot->video_path = null;
        $slot->save();

        if ($oldVideoPath) {
            $this->imageUploadService->delete($oldVideoPath);
        }

        $this->flushCache();

        return $slot->fresh();
    }

    /**
     * Flush cached homepage videos so changes reflect immediately on the storefront.
     */
    public function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
