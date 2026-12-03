<?php

namespace Database\Seeders;

use App\Models\Attribute;
use App\Services\CatalogCacheService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CosmeticsFashionAttributeSeeder extends Seeder
{
    /**
     * Canonical cosmetics & fashion attributes and their standard option values.
     *
     * @var array<string, array{name: string, values: array<int, string>}>
     */
    public const array ATTRIBUTES = [
        // Perfume & Fragrance
        'bottle-volume' => [
            'name' => 'Bottle Volume',
            'values' => ['15ml', '30ml', '50ml', '75ml', '100ml', '150ml', '200ml'],
        ],
        'packaging' => [
            'name' => 'Packaging',
            'values' => ['Standard Box', 'Gift Box', 'Refillable Bottle', 'Travel Atomizer', 'Tester'],
        ],
        'scent-family' => [
            'name' => 'Scent Family',
            'values' => ['Floral', 'Woody', 'Oriental / Amber', 'Fresh / Citrus', 'Oud', 'Gourmand', 'Musk'],
        ],
        'concentration' => [
            'name' => 'Concentration',
            'values' => ['Eau de Parfum (EDP)', 'Eau de Toilette (EDT)', 'Extrait de Parfum', 'Body Mist', 'Cologne'],
        ],
        'gender' => [
            'name' => 'Gender',
            'values' => ['Women', 'Men', 'Unisex'],
        ],

        // Lipstick & Makeup / Skincare
        'shade-color' => [
            'name' => 'Shade/Color',
            'values' => ['Ruby Red', 'Rosewood', 'Nude Beige', 'Soft Pink', 'Terracotta', 'Berry Plum', 'Warm Caramel', 'Coral', 'Mauve', 'Champagne Gold'],
        ],
        'finish' => [
            'name' => 'Finish',
            'values' => ['Matte', 'Satin', 'Glossy', 'Velvet', 'Shimmer', 'Dewy', 'Natural'],
        ],
        'size' => [
            'name' => 'Size',
            'values' => ['Mini / Travel', 'Standard', 'Value / Pro', 'XS', 'S', 'M', 'L', 'XL', 'XXL'],
        ],
        'skin-type' => [
            'name' => 'Skin Type',
            'values' => ['All Skin Types', 'Dry', 'Oily', 'Combination', 'Sensitive', 'Normal'],
        ],
        'coverage' => [
            'name' => 'Coverage',
            'values' => ['Sheer', 'Light', 'Medium', 'Full', 'Buildable'],
        ],
        'formulation' => [
            'name' => 'Formulation',
            'values' => ['Liquid', 'Cream', 'Stick', 'Powder', 'Gel', 'Serum', 'Balm'],
        ],
        'waterproof' => [
            'name' => 'Waterproof',
            'values' => ['Yes', 'No', 'Water-Resistant'],
        ],

        // Shared Fashion Color & Material
        'color' => [
            'name' => 'Color',
            'values' => ['Black', 'Ivory White', 'Nude / Beige', 'Blush Rose', 'Champagne Gold', 'Dusty Mauve', 'Warm Amber', 'Terracotta', 'Navy Blue', 'Burgundy', 'Emerald'],
        ],
        'material' => [
            'name' => 'Material',
            'values' => ['Cotton Blend', 'Microfiber', 'French Lace', 'Silk', 'Modal', 'Satin', 'Mesh'],
        ],

        // Bras & Intimates
        'band-size' => [
            'name' => 'Band Size',
            'values' => ['30', '32', '34', '36', '38', '40', '42', '44'],
        ],
        'cup-size' => [
            'name' => 'Cup Size',
            'values' => ['A', 'B', 'C', 'D', 'DD', 'E', 'F'],
        ],
        'underwire-type' => [
            'name' => 'Underwire Type',
            'values' => ['Wireless', 'Underwire', 'Soft Flex Wire'],
        ],
        'padding-level' => [
            'name' => 'Padding Level',
            'values' => ['Unlined', 'Lightly Lined', 'Push-Up', 'Removable Pads'],
        ],
        'strap-style' => [
            'name' => 'Strap Style',
            'values' => ['Adjustable', 'Convertible', 'Racerback', 'Strapless', 'Wide Comfort'],
        ],
    ];

    public function run(): void
    {
        $obsoleteSlugs = [
            'ram',
            'storage',
            'waist-size',
            'inseam-length',
            'fit',
            'rise',
            'fabric-composition',
            'shoe-size',
            'width',
            'heel-height',
            'closure-type',
            'upper-material',
            'length',
            'sleeve-style',
            'sleeve-length',
            'neckline',
            'fabric',
            'top-size',
            'bottom-size',
            'style',
            'padding',
        ];

        DB::transaction(function () use ($obsoleteSlugs): void {
            // Remove attributes unrelated to the store's actual product catalog
            $obsoleteIds = Attribute::query()->whereIn('slug', $obsoleteSlugs)->pluck('id');
            if ($obsoleteIds->isNotEmpty()) {
                $obsoleteValueIds = DB::table('attribute_values')
                    ->whereIn('attribute_id', $obsoleteIds)
                    ->pluck('id');
                if ($obsoleteValueIds->isNotEmpty()) {
                    DB::table('product_variant_attribute_value')
                        ->whereIn('attribute_value_id', $obsoleteValueIds)
                        ->delete();
                }
                Attribute::query()->whereIn('id', $obsoleteIds)->delete();
            }

            foreach (self::ATTRIBUTES as $slug => $definition) {
                $attribute = Attribute::query()->firstOrCreate(
                    ['slug' => $slug],
                    ['name' => $definition['name']]
                );

                if ($attribute->name !== $definition['name']) {
                    $attribute->update(['name' => $definition['name']]);
                }

                foreach ($definition['values'] as $valueLabel) {
                    $valueSlug = Str::slug($valueLabel) ?: Str::random(8);
                    $exists = $attribute->values()
                        ->whereRaw('LOWER(value) = ?', [strtolower($valueLabel)])
                        ->exists();

                    if (! $exists) {
                        $uniqueSlug = $valueSlug;
                        $suffix = 2;
                        while ($attribute->values()->where('slug', $uniqueSlug)->exists()) {
                            $uniqueSlug = "{$valueSlug}-{$suffix}";
                            $suffix++;
                        }

                        $attribute->values()->create([
                            'value' => $valueLabel,
                            'slug' => $uniqueSlug,
                        ]);
                    }
                }
            }
        });

        app(CatalogCacheService::class)->flushAll();
    }
}
