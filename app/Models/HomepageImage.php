<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomepageImage extends Model
{
    public const string SECTION_HERO = 'hero';

    public const string SECTION_DEPARTMENT = 'department';

    /**
     * Canonical homepage slots and their default storefront imagery and copy.
     *
     * @var array<int, array{
     *     key: string,
     *     section: string,
     *     label: string,
     *     description: string,
     *     default_image_path: string,
     *     alt_text: string,
     *     eyebrow: string,
     *     title: string,
     *     subtitle: string,
     *     primary_cta_label: ?string,
     *     secondary_cta_label: ?string,
     *     sort_order: int
     * }>
     */
    public const array DEFAULT_SLOTS = [
        [
            'key' => 'hero',
            'section' => self::SECTION_HERO,
            'label' => 'Hero Banner',
            'description' => 'Full-width hero banner background displayed at the top of the storefront homepage.',
            'default_image_path' => 'https://images.unsplash.com/photo-1522337360788-8b13dee7a37e?w=1600&auto=format&fit=crop&q=85',
            'alt_text' => 'Luminous Botanical Skincare & Luxury Beauty Atelier',
            'eyebrow' => 'Pure Botanical Science • Crafted For Every Woman',
            'title' => "EMBRACE THE ART OF\nTIMELESS BEAUTY",
            'subtitle' => 'Luminous botanical skincare, signature personal fragrances, sculpting second-skin bras, and restorative body care formulated for your daily self-care rituals.',
            'primary_cta_label' => 'Explore Beauty Collection',
            'secondary_cta_label' => 'Beauty Lookbook',
            'sort_order' => 1,
        ],
        [
            'key' => 'department_skincare',
            'section' => self::SECTION_DEPARTMENT,
            'label' => 'Skincare & Cosmetics',
            'description' => 'Top-left department card in the Essential Departments section.',
            'default_image_path' => 'https://images.unsplash.com/photo-1598440947619-2c35fc9aa908?w=1000&auto=format&fit=crop&q=85',
            'alt_text' => 'SKINCARE & COSMETICS',
            'eyebrow' => 'CELLULAR RADIANCE',
            'title' => 'SKINCARE & COSMETICS',
            'subtitle' => 'Active botanical serums, dewy hydration crèmes, antioxidant cleansers, and luminous makeup tints.',
            'primary_cta_label' => null,
            'secondary_cta_label' => null,
            'sort_order' => 2,
        ],
        [
            'key' => 'department_perfumes',
            'section' => self::SECTION_DEPARTMENT,
            'label' => 'Perfumes & Fragrances',
            'description' => 'Bottom-left department card in the Essential Departments section.',
            'default_image_path' => 'https://images.unsplash.com/photo-1592945403244-b3fbafd7f539?w=1000&auto=format&fit=crop&q=85',
            'alt_text' => 'PERFUMES & FRAGRANCES',
            'eyebrow' => 'ARTISANAL SILLAGE',
            'title' => 'PERFUMES & FRAGRANCES',
            'subtitle' => 'Enchanting eau de parfum, rare oud extraits, velvety rose notes, and long-lasting personal mists.',
            'primary_cta_label' => null,
            'secondary_cta_label' => null,
            'sort_order' => 3,
        ],
        [
            'key' => 'department_intimates',
            'section' => self::SECTION_DEPARTMENT,
            'label' => 'Bras & Intimates',
            'description' => 'Tall right-hand feature card in the Essential Departments section.',
            'default_image_path' => 'https://images.unsplash.com/photo-1516762689617-e1cffcef479d?w=1000&auto=format&fit=crop&q=85',
            'alt_text' => 'BRAS & INTIMATES',
            'eyebrow' => 'SECOND-SKIN COMFORT',
            'title' => 'BRAS & INTIMATES',
            'subtitle' => 'Wirefree cloud comfort bras, French lace plunge bralettes, and seamless everyday undergarments crafted for natural shape and support.',
            'primary_cta_label' => null,
            'secondary_cta_label' => null,
            'sort_order' => 4,
        ],
    ];

    protected $fillable = [
        'key',
        'section',
        'label',
        'description',
        'image_path',
        'default_image_path',
        'alt_text',
        'eyebrow',
        'title',
        'subtitle',
        'primary_cta_label',
        'secondary_cta_label',
        'sort_order',
    ];

    protected $appends = ['url', 'is_custom', 'has_custom_content'];

    /**
     * Find the canonical default slot configuration by key.
     *
     * @return array<string, mixed>|null
     */
    public static function defaultSlotFor(string $key): ?array
    {
        foreach (self::DEFAULT_SLOTS as $slot) {
            if ($slot['key'] === $key) {
                return $slot;
            }
        }

        return null;
    }

    /**
     * Ensure every canonical homepage slot exists in the database.
     */
    public static function ensureDefaults(): void
    {
        $existingKeys = static::query()->pluck('key')->all();

        foreach (self::DEFAULT_SLOTS as $slot) {
            if (! in_array($slot['key'], $existingKeys, true)) {
                static::create([
                    ...$slot,
                    'image_path' => $slot['default_image_path'],
                ]);
            }
        }
    }

    /**
     * Resolve the active display URL from either a stored relative upload path or external URL.
     */
    public function getUrlAttribute(): string
    {
        $path = $this->image_path ?: $this->default_image_path;

        if (! $path) {
            return '';
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return url($path);
    }

    /**
     * Indicate whether this slot uses a custom uploaded image instead of the curated default.
     */
    public function getIsCustomAttribute(): bool
    {
        return ! empty($this->image_path) && $this->image_path !== $this->default_image_path;
    }

    /**
     * Indicate whether this slot has any customized image or overlay copy.
     */
    public function getHasCustomContentAttribute(): bool
    {
        if ($this->is_custom) {
            return true;
        }

        $defaults = self::defaultSlotFor($this->key);
        if (! $defaults) {
            return false;
        }

        $fields = $this->section === self::SECTION_HERO
            ? ['alt_text', 'title', 'subtitle', 'primary_cta_label', 'secondary_cta_label']
            : ['alt_text', 'eyebrow', 'title', 'subtitle'];

        foreach ($fields as $field) {
            if (($this->{$field} ?? null) !== ($defaults[$field] ?? null)) {
                return true;
            }
        }

        return false;
    }
}
