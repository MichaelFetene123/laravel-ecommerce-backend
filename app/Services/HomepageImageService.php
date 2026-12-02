<?php

namespace App\Services;

use App\Models\HomepageImage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

class HomepageImageService
{
    public const string CACHE_KEY = 'storefront:homepage-images';

    public const int CACHE_TTL = 86400; // 24 hours

    public function __construct(
        protected ImageUploadService $imageUploadService
    ) {}

    /**
     * Get all homepage image slots ordered for storefront and admin display.
     *
     * @return Collection<int, HomepageImage>
     */
    public function getAll(): Collection
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            HomepageImage::ensureDefaults();

            return HomepageImage::query()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
        });
    }

    /**
     * Replace the uploaded image and/or editable overlay text fields for a homepage slot.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateSlot(string $key, ?UploadedFile $file = null, array $attributes = []): HomepageImage
    {
        HomepageImage::ensureDefaults();

        $slot = HomepageImage::query()->where('key', $key)->firstOrFail();

        $oldPath = $slot->image_path;
        $newPath = null;
        $stagedPath = $attributes['staged_path'] ?? null;

        if ($file) {
            $newPath = $this->imageUploadService->upload($file, 'homepage');
        } elseif (is_string($stagedPath) && $stagedPath !== '') {
            $cleanStaged = ltrim(str_replace('\\', '/', $stagedPath), '/');
            if (! File::exists(public_path($cleanStaged))) {
                throw ValidationException::withMessages([
                    'staged_path' => ['The uploaded image could not be found on the server.'],
                ]);
            }
            $newPath = $cleanStaged;
        }

        $textFields = [
            'alt_text',
            'eyebrow',
            'title',
            'subtitle',
            'primary_cta_label',
            'secondary_cta_label',
        ];

        try {
            DB::transaction(function () use ($slot, $newPath, $attributes, $textFields): void {
                if ($newPath !== null) {
                    $slot->image_path = $newPath;
                }

                foreach ($textFields as $field) {
                    if (array_key_exists($field, $attributes)) {
                        $value = $attributes[$field];
                        $slot->{$field} = is_string($value) ? trim($value) : $value;
                    }
                }

                if (array_key_exists('title', $attributes) && ! array_key_exists('alt_text', $attributes) && ! empty($slot->title)) {
                    $slot->alt_text = preg_replace('/\s+/', ' ', trim($slot->title)) ?: $slot->alt_text;
                }

                $slot->save();
            });
        } catch (\Throwable $e) {
            if ($newPath !== null) {
                $this->imageUploadService->delete($newPath);
            }

            throw $e;
        }

        if ($newPath !== null && $oldPath && $oldPath !== $newPath && $oldPath !== $slot->default_image_path) {
            $this->imageUploadService->delete($oldPath);
        }

        $this->flushCache();

        return $slot->fresh();
    }

    /**
     * Reset a homepage slot back to its default curated image and copy, cleaning up any custom file.
     */
    public function resetSlot(string $key): HomepageImage
    {
        HomepageImage::ensureDefaults();

        $slot = HomepageImage::query()->where('key', $key)->firstOrFail();
        $oldPath = $slot->image_path;
        $defaults = HomepageImage::defaultSlotFor($key);

        $slot->image_path = $slot->default_image_path;
        if ($defaults) {
            $slot->alt_text = $defaults['alt_text'];
            $slot->eyebrow = $defaults['eyebrow'];
            $slot->title = $defaults['title'];
            $slot->subtitle = $defaults['subtitle'];
            $slot->primary_cta_label = $defaults['primary_cta_label'];
            $slot->secondary_cta_label = $defaults['secondary_cta_label'];
        }
        $slot->save();

        if ($oldPath && $oldPath !== $slot->default_image_path) {
            $this->imageUploadService->delete($oldPath);
        }

        $this->flushCache();

        return $slot->fresh();
    }

    /**
     * Flush cached homepage images so changes reflect immediately on the storefront.
     */
    public function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
