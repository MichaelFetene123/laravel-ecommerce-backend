<?php

use App\Models\HomepageImage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Map legacy Unsplash photo IDs to local files stored under public/uploads/.
     *
     * @var array<string, string>
     */
    private const array PRODUCT_AND_CATEGORY_PATH_MAP = [
        'photo-1598440947619-2c35fc9aa908' => 'uploads/products/seed-skincare-cream.jpg',
        'photo-1592945403244-b3fbafd7f539' => 'uploads/products/seed-perfume-oud.jpg',
        'photo-1516762689617-e1cffcef479d' => 'uploads/products/seed-bra-lace.jpg',
        'photo-1608248543803-ba4f8c70ae0b' => 'uploads/products/seed-body-lotion.jpg',
        'photo-1620916566398-39f1143ab7be' => 'uploads/products/seed-skincare-serum.jpg',
        'photo-1556228720-195a672e8a03' => 'uploads/products/seed-skincare-cleanser.jpg',
        'photo-1547887537-6158d64c35b3' => 'uploads/products/seed-perfume-rose.jpg',
        'photo-1594035910387-fea47794261f' => 'uploads/products/seed-perfume-mist.jpg',
        'photo-1583846783214-7229a91b20ed' => 'uploads/products/seed-bra-cloud.jpg',
        'photo-1618354691373-d851c5c3a990' => 'uploads/products/seed-bra-seamless.jpg',
        'photo-1571781926291-c477ebfd024b' => 'uploads/products/seed-body-scrub.jpg',
    ];

    public function up(): void
    {
        foreach (HomepageImage::DEFAULT_SLOTS as $slot) {
            DB::table('homepage_images')
                ->where('key', $slot['key'])
                ->update([
                    'default_image_path' => $slot['default_image_path'],
                    'updated_at' => now(),
                ]);

            DB::table('homepage_images')
                ->where('key', $slot['key'])
                ->where('image_path', 'like', '%unsplash.com%')
                ->update([
                    'image_path' => $slot['default_image_path'],
                    'updated_at' => now(),
                ]);
        }

        foreach (self::PRODUCT_AND_CATEGORY_PATH_MAP as $photoId => $localPath) {
            DB::table('categories')
                ->where('image_path', 'like', "%{$photoId}%")
                ->update(['image_path' => $localPath]);

            DB::table('product_images')
                ->where('path', 'like', "%{$photoId}%")
                ->update(['path' => $localPath]);
        }
    }

    public function down(): void
    {
        // Local uploads paths remain valid and do not need to revert to external URLs.
    }
};
