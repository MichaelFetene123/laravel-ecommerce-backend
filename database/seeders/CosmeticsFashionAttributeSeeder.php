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

        // Women's Bras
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

        // Pants & Apparel
        'waist-size' => [
            'name' => 'Waist Size',
            'values' => ['24', '26', '28', '30', '32', '34', '36', '38'],
        ],
        'inseam-length' => [
            'name' => 'Inseam/Length',
            'values' => ['28" (Petite)', '30" (Regular)', '32" (Long)', '34" (Tall)', 'Ankle'],
        ],
        'fit' => [
            'name' => 'Fit',
            'values' => ['Slim', 'Regular', 'Relaxed', 'Tailored', 'Skinny', 'Wide-Leg', 'Oversized'],
        ],
        'rise' => [
            'name' => 'Rise',
            'values' => ['Low Rise', 'Mid Rise', 'High Rise'],
        ],
        'fabric-composition' => [
            'name' => 'Fabric Composition',
            'values' => ['100% Cotton', 'Cotton Elastane', 'Linen Blend', 'Denim', 'Polyester Viscose', 'Wool Blend'],
        ],

        // Shoes
        'shoe-size' => [
            'name' => 'Shoe Size',
            'values' => ['36', '37', '38', '39', '40', '41', '42', '43', '44'],
        ],
        'width' => [
            'name' => 'Width',
            'values' => ['Narrow', 'Standard (M)', 'Wide (W)'],
        ],
        'heel-height' => [
            'name' => 'Heel Height',
            'values' => ['Flat (0-1cm)', 'Low (2-4cm)', 'Mid (5-7cm)', 'High (8cm+)', 'Platform'],
        ],
        'closure-type' => [
            'name' => 'Closure Type',
            'values' => ['Slip-On', 'Lace-Up', 'Buckle', 'Zipper', 'Velcro'],
        ],
        'upper-material' => [
            'name' => 'Upper Material',
            'values' => ['Genuine Leather', 'Suede', 'Canvas', 'Mesh', 'Vegan Leather', 'Satin'],
        ],

        // Dresses & T-Shirts
        'length' => [
            'name' => 'Length',
            'values' => ['Mini', 'Knee-Length', 'Midi', 'Maxi'],
        ],
        'sleeve-style' => [
            'name' => 'Sleeve Style',
            'values' => ['Sleeveless', 'Cap Sleeve', 'Short Sleeve', '3/4 Sleeve', 'Long Sleeve', 'Puff Sleeve', 'Off-Shoulder'],
        ],
        'sleeve-length' => [
            'name' => 'Sleeve Length',
            'values' => ['Sleeveless', 'Short Sleeve', '3/4 Sleeve', 'Long Sleeve'],
        ],
        'neckline' => [
            'name' => 'Neckline',
            'values' => ['Crew Neck', 'V-Neck', 'Scoop Neck', 'Sweetheart', 'Square Neck', 'Halter', 'Turtleneck'],
        ],
        'fabric' => [
            'name' => 'Fabric',
            'values' => ['100% Cotton', 'Silk', 'Satin', 'Chiffon', 'Linen', 'Jersey', 'Ribbed Knit'],
        ],

        // Bikinis
        'top-size' => [
            'name' => 'Top Size',
            'values' => ['XS', 'S', 'M', 'L', 'XL'],
        ],
        'bottom-size' => [
            'name' => 'Bottom Size',
            'values' => ['XS', 'S', 'M', 'L', 'XL'],
        ],
        'style' => [
            'name' => 'Style',
            'values' => ['Triangle', 'Bandeau', 'Halter', 'Underwire', 'High-Waisted', 'Cheeky'],
        ],
        'padding' => [
            'name' => 'Padding',
            'values' => ['Unpadded', 'Removable Pads', 'Push-Up'],
        ],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            // Remove irrelevant electronics attributes
            Attribute::query()->whereIn('slug', ['ram', 'storage'])->delete();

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
