<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomepageVideo extends Model
{
    /**
     * Canonical homepage video slots and their default storefront copy/thumbnail.
     *
     * @var array<int, array{
     *     key: string,
     *     label: string,
     *     title: string,
     *     description: string,
     *     default_thumbnail_path: string,
     *     is_active: bool,
     *     sort_order: int
     * }>
     */
    public const array DEFAULT_SLOTS = [
        [
            'key' => 'lookbook',
            'label' => 'Beauty Film & Lookbook Video',
            'title' => 'THE ANATOMY OF RADIANCE & BOTANICAL CARE',
            'description' => 'Discover how our cosmetic chemists and artisanal perfumers harmonise rare African botanicals, pure essential oils, and featherlight sculpting fabrics for your everyday rituals.',
            'default_thumbnail_path' => 'uploads/homepage/lookbook-banner.jpg',
            'is_active' => true,
            'sort_order' => 1,
        ],
    ];

    protected $fillable = [
        'key',
        'label',
        'title',
        'description',
        'video_path',
        'thumbnail_path',
        'default_thumbnail_path',
        'is_active',
        'sort_order',
    ];

    protected $appends = ['video_url', 'thumbnail_url', 'has_video'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Ensure canonical video slots exist in the database.
     */
    public static function ensureDefaults(): void
    {
        $existingKeys = static::query()->pluck('key')->all();

        foreach (self::DEFAULT_SLOTS as $slot) {
            if (! in_array($slot['key'], $existingKeys, true)) {
                static::create([
                    ...$slot,
                    'thumbnail_path' => $slot['default_thumbnail_path'],
                ]);
            }
        }
    }

    /**
     * Resolve full URL for the uploaded video file.
     */
    public function getVideoUrlAttribute(): ?string
    {
        if (! $this->video_path) {
            return null;
        }

        if (str_starts_with($this->video_path, 'http://') || str_starts_with($this->video_path, 'https://')) {
            return $this->video_path;
        }

        if (str_starts_with($this->video_path, 'uploads/videos/')) {
            return url('/api/media/videos/'.basename($this->video_path));
        }

        return url($this->video_path);
    }

    /**
     * Resolve full URL for the active thumbnail image.
     */
    public function getThumbnailUrlAttribute(): string
    {
        $path = $this->thumbnail_path ?: $this->default_thumbnail_path;

        if (! $path) {
            return '';
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return url($path);
    }

    /**
     * Indicate whether a video file has been uploaded for this slot.
     */
    public function getHasVideoAttribute(): bool
    {
        return ! empty($this->video_path);
    }
}
