<?php

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

uses(RefreshDatabase::class);

test('guest cannot access admin products endpoints', function () {
    getJson('/api/admin/products')->assertUnauthorized();
    postJson('/api/admin/products', [])->assertUnauthorized();
});

test('non-admin customer receives 403 forbidden on admin products endpoints', function () {
    $customer = User::factory()->create(['role' => 'customer']);
    Sanctum::actingAs($customer);

    getJson('/api/admin/products')->assertForbidden();
    postJson('/api/admin/products', [])->assertForbidden();
});

test('admin can list products with filters, sorting, and stats', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $category = Category::factory()->create(['name' => 'Laptops', 'slug' => 'laptops']);

    $product1 = Product::factory()->create([
        'category_id' => $category->id,
        'title' => 'Alpha Ultra Laptop',
        'slug' => 'alpha-ultra-laptop',
        'is_active' => true,
        'is_featured' => true,
    ]);
    ProductVariant::factory()->create([
        'product_id' => $product1->id,
        'sku' => 'ALPHA-001',
        'price' => 1999.00,
        'stock_quantity' => 10,
        'is_default' => true,
    ]);

    $product2 = Product::factory()->create([
        'category_id' => $category->id,
        'title' => 'Beta Budget Phone',
        'slug' => 'beta-budget-phone',
        'is_active' => false,
        'is_featured' => false,
    ]);
    ProductVariant::factory()->create([
        'product_id' => $product2->id,
        'sku' => 'BETA-002',
        'price' => 499.00,
        'stock_quantity' => 2,
        'is_default' => true,
    ]);

    // Admin listing returns both active and inactive
    $response = getJson('/api/admin/products');
    $response->assertSuccessful();
    expect($response->json('total'))->toBe(2);
    expect($response->json('stats.active'))->toBe(1);
    expect($response->json('stats.draft'))->toBe(1);

    // Search by title or sku
    $searchRes = getJson('/api/admin/products?search=ALPHA');
    $searchRes->assertSuccessful();
    expect($searchRes->json('total'))->toBe(1);
    expect($searchRes->json('data.0.title'))->toBe('Alpha Ultra Laptop');

    // Status filter
    $statusRes = getJson('/api/admin/products?status=inactive');
    $statusRes->assertSuccessful();
    expect($statusRes->json('total'))->toBe(1);
    expect($statusRes->json('data.0.slug'))->toBe('beta-budget-phone');
});

test('admin can create, update, toggle, and delete a product', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $category = Category::factory()->create(['name' => 'Monitors', 'slug' => 'monitors']);

    // 1. Create product
    $createPayload = [
        'title' => 'Studio Pro Monitor 27"',
        'slug' => 'studio-pro-monitor-27',
        'category_id' => $category->id,
        'description' => '4K Retina grade external display.',
        'is_active' => true,
        'is_featured' => true,
        'sku' => 'SPM-27-4K',
        'price' => 1299.00,
        'compare_at_price' => 1499.00,
        'stock_quantity' => 25,
        'weight' => 5.2,
    ];

    $createRes = postJson('/api/admin/products', $createPayload);
    $createRes->assertCreated();
    $productId = $createRes->json('data.id');
    expect($productId)->toBeGreaterThan(0);
    expect($createRes->json('data.default_variant.sku'))->toBe('SPM-27-4K');

    // 2. Update product
    $updateRes = putJson("/api/admin/products/{$productId}", [
        'title' => 'Studio Pro Monitor 27" Updated',
        'price' => 1199.00,
        'stock_quantity' => 30,
    ]);
    $updateRes->assertSuccessful();
    expect($updateRes->json('data.title'))->toBe('Studio Pro Monitor 27" Updated');
    expect(floatval($updateRes->json('data.default_variant.price')))->toBe(1199.0);

    // 3. Toggle status
    $toggleRes = patchJson("/api/admin/products/{$productId}/status");
    $toggleRes->assertSuccessful();
    expect($toggleRes->json('data.is_active'))->toBeFalse();

    // 4. Update stock fast
    $stockRes = patchJson("/api/admin/products/{$productId}/stock", ['stock_quantity' => 50]);
    $stockRes->assertSuccessful();
    expect($stockRes->json('data.stock_quantity'))->toBe(50);

    // 5. Delete product
    $deleteRes = deleteJson("/api/admin/products/{$productId}");
    $deleteRes->assertSuccessful();
    expect(Product::find($productId))->toBeNull();
});

test('admin can create product without slug and system auto-generates unique slug', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $category = Category::factory()->create(['name' => 'Tablets', 'slug' => 'tablets']);

    // 1. Create product without providing a slug
    $res1 = postJson('/api/admin/products', [
        'title' => 'iPad Pro 11 Inch M4',
        'category_id' => $category->id,
        'sku' => 'IPAD-PRO-11-M4',
        'price' => 999.00,
        'stock_quantity' => 15,
    ]);
    $res1->assertCreated();
    expect($res1->json('data.slug'))->toBe('ipad-pro-11-inch-m4');

    // 2. Create another product with the identical title; system auto-handles collision with unique suffix
    $res2 = postJson('/api/admin/products', [
        'title' => 'iPad Pro 11 Inch M4',
        'category_id' => $category->id,
        'sku' => 'IPAD-PRO-11-M4-CELL',
        'price' => 1199.00,
        'stock_quantity' => 10,
    ]);
    $res2->assertCreated();
    expect($res2->json('data.slug'))->toBe('ipad-pro-11-inch-m4-1');
});

test('admin product auto-generates seo meta title and description from title and description', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $category = Category::factory()->create(['name' => 'Skincare', 'slug' => 'skincare']);

    $created = postJson('/api/admin/products', [
        'title' => 'Botanical Radiance Body Oil',
        'description' => 'Cold-pressed botanical body oil for luminous skin.',
        'category_id' => $category->id,
        'sku' => 'BODY-OIL-META',
        'price' => 1250,
        'stock_quantity' => 10,
    ])->assertCreated();

    $productId = $created->json('data.id');
    expect($created->json('data.meta_title'))->toBe('Botanical Radiance Body Oil');
    expect($created->json('data.meta_description'))->toBe('Cold-pressed botanical body oil for luminous skin.');

    $updated = putJson("/api/admin/products/{$productId}", [
        'title' => 'Updated Radiance Body Oil',
        'description' => 'Updated botanical serum formula.',
    ])->assertOk();

    expect($updated->json('data.meta_title'))->toBe('Updated Radiance Body Oil');
    expect($updated->json('data.meta_description'))->toBe('Updated botanical serum formula.');
});

test('admin product automatically generates unique SKUs when omitted', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $category = Category::factory()->create(['name' => 'Fragrance', 'slug' => 'fragrance']);

    $first = postJson('/api/admin/products', [
        'title' => 'Saffron Oud',
        'category_id' => $category->id,
        'price' => 4200,
        'stock_quantity' => 5,
    ])->assertCreated();

    $second = postJson('/api/admin/products', [
        'title' => 'Saffron Oud',
        'category_id' => $category->id,
        'price' => 4500,
        'stock_quantity' => 8,
    ])->assertCreated();

    $sku1 = $first->json('data.variants.0.sku');
    $sku2 = $second->json('data.variants.0.sku');

    expect($sku1)->toBe('SKU-SAFFRON-OUD');
    expect($sku2)->toBe('SKU-SAFFRON-OUD-2');
    expect($sku1)->not->toBe($sku2);
});

function makeTestImage(string $filename, string $type = 'png'): UploadedFile
{
    if (function_exists('imagecreatetruecolor')) {
        return UploadedFile::fake()->image($filename, 600, 600);
    }

    if ($type === 'jpg') {
        // Minimal valid 1x1 JPEG bytes
        $jpg = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=');

        return UploadedFile::fake()->createWithContent($filename, $jpg);
    }

    if ($type === 'webp') {
        // Minimal valid 1x1 lossless WEBP bytes
        $webp = base64_decode('UklGRh4AAABXRUJQVlA4TBEAAAAvAAAAAAfQ//73v/+BiOh/AAA=');

        return UploadedFile::fake()->createWithContent($filename, $webp);
    }

    // Minimal valid 1x1 PNG bytes
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

    return UploadedFile::fake()->createWithContent($filename, $png);
}

test('admin can upload images via file-based storage during product creation and via images endpoint', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $category = Category::factory()->create(['name' => 'Audio', 'slug' => 'audio']);

    // 1. Create product with uploaded images
    $file1 = makeTestImage('headphone_front.jpg', 'jpg');
    $file2 = makeTestImage('headphone_side.png', 'png');

    $response = postJson('/api/admin/products', [
        'title' => 'Wireless ANC Headphones',
        'category_id' => $category->id,
        'sku' => 'ANC-HP-001',
        'price' => 299.00,
        'stock_quantity' => 20,
        'image_files' => [$file1, $file2],
    ]);

    $response->assertCreated();
    $images = $response->json('data.images');
    expect($images)->toHaveCount(2);

    $firstImagePath = $images[0]['path'];
    expect($firstImagePath)->toStartWith('uploads/products/prod_');
    expect(File::exists(public_path($firstImagePath)))->toBeTrue();
    expect($images[0]['url'])->toContain($firstImagePath);

    $productId = $response->json('data.id');
    $firstImageId = $images[0]['id'];

    // 2. Upload additional image to existing product
    $file3 = makeTestImage('headphone_case.webp', 'webp');
    $uploadRes = postJson("/api/admin/products/{$productId}/images", [
        'images' => [$file3],
    ]);
    $uploadRes->assertCreated();
    $newImages = $uploadRes->json('data');
    expect($newImages)->toHaveCount(1);
    $newImagePath = $newImages[0]['path'];
    expect($newImagePath)->toStartWith('uploads/products/prod_');
    expect(File::exists(public_path($newImagePath)))->toBeTrue();

    // 3. Validation: reject non-image file
    $invalidFile = UploadedFile::fake()->create('exploit.txt', 100, 'text/plain');
    $badRes = postJson("/api/admin/products/{$productId}/images", [
        'images' => [$invalidFile],
    ]);
    $badRes->assertUnprocessable();

    // 4. Delete single image and verify physical file cleanup
    $delImageRes = deleteJson("/api/admin/products/{$productId}/images/{$firstImageId}");
    $delImageRes->assertSuccessful();
    expect(File::exists(public_path($firstImagePath)))->toBeFalse();

    // 5. Delete entire product and verify all remaining images deleted from disk
    $delProdRes = deleteJson("/api/admin/products/{$productId}");
    $delProdRes->assertSuccessful();
    expect(File::exists(public_path($newImagePath)))->toBeFalse();
});

test('admin can add, edit, and persist product attributes and invalidate storefront cache', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $category = Category::factory()->create(['name' => 'Skincare', 'slug' => 'skincare']);
    $colorAttr = Attribute::create(['name' => 'Color', 'slug' => 'color']);
    $silver = $colorAttr->values()->create(['value' => 'Silver', 'slug' => 'silver']);
    $gold = $colorAttr->values()->create(['value' => 'Champagne Gold', 'slug' => 'champagne-gold']);

    $created = postJson('/api/admin/products', [
        'title' => 'Radiance Body Oil',
        'category_id' => $category->id,
        'price' => 1250,
        'stock_quantity' => 15,
        'attribute_value_ids' => [$silver->id],
    ])->assertCreated();

    $productId = $created->json('data.id');
    $slug = $created->json('data.slug');
    expect(collect($created->json('data.variants.0.attribute_values'))->pluck('id')->all())->toBe([$silver->id]);

    // Warm storefront product cache
    getJson("/api/products/{$slug}")->assertOk();

    // Update attributes only (replacing Silver with Champagne Gold)
    $updated = putJson("/api/admin/products/{$productId}", [
        'attribute_value_ids' => [$gold->id],
    ])->assertOk();

    expect(collect($updated->json('data.variants.0.attribute_values'))->pluck('id')->all())->toBe([$gold->id]);

    // Storefront cache should immediately reflect the updated attribute
    $storefront = getJson("/api/products/{$slug}")->assertOk();
    expect(collect($storefront->json('variants.0.attribute_values'))->pluck('id')->all())->toBe([$gold->id]);
});

test('admin can reorder product images and new order persists across admin and storefront', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $category = Category::factory()->create(['name' => 'Skincare', 'slug' => 'skincare']);
    $file1 = makeTestImage('first.png', 'png');
    $file2 = makeTestImage('second.png', 'png');

    $created = postJson('/api/admin/products', [
        'title' => 'Ordered Gallery Product',
        'category_id' => $category->id,
        'price' => 950,
        'stock_quantity' => 10,
        'is_active' => true,
        'image_files' => [$file1, $file2],
    ])->assertCreated();

    $productId = $created->json('data.id');
    $slug = $created->json('data.slug');
    $img1Id = $created->json('data.images.0.id');
    $img2Id = $created->json('data.images.1.id');

    // Warm storefront cache before reorder
    getJson("/api/products/{$slug}")->assertOk();

    // Reverse image order
    patchJson("/api/admin/products/{$productId}/images/reorder", [
        'image_ids' => [$img2Id, $img1Id],
    ])->assertOk();

    $adminShow = getJson("/api/admin/products/{$productId}")->assertOk();
    expect(collect($adminShow->json('data.images'))->pluck('id')->all())->toBe([$img2Id, $img1Id]);

    $storefrontShow = getJson("/api/products/{$slug}")->assertOk();
    expect(collect($storefrontShow->json('images'))->pluck('id')->all())->toBe([$img2Id, $img1Id]);

    deleteJson("/api/admin/products/{$productId}")->assertSuccessful();
});

test('admin can clear product description to null and invalidate storefront cache', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $category = Category::factory()->create(['name' => 'Skincare', 'slug' => 'skincare']);

    $created = postJson('/api/admin/products', [
        'title' => 'Clearable Description Product',
        'description' => 'Initial description text',
        'category_id' => $category->id,
        'price' => 500,
        'stock_quantity' => 5,
        'is_active' => true,
    ])->assertCreated();

    $productId = $created->json('data.id');
    $slug = $created->json('data.slug');

    // Warm storefront cache
    getJson("/api/products/{$slug}")
        ->assertOk()
        ->assertJsonPath('description', 'Initial description text');

    // Clear description by sending null
    $updated = putJson("/api/admin/products/{$productId}", [
        'description' => null,
    ])->assertOk();

    expect($updated->json('data.description'))->toBeNull();
    expect($updated->json('data.meta_description'))->toBeNull();

    // Storefront cache should reflect cleared description
    $storefront = getJson("/api/products/{$slug}")->assertOk();
    expect($storefront->json('description'))->toBeNull();
});

test('similar titles and title updates always produce unique slugs and SKUs without clashing', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $category = Category::factory()->create(['name' => 'Body Care']);

    $first = postJson('/api/admin/products', [
        'title' => 'Body Cream Scrubs Original',
        'category_id' => $category->id,
        'price' => 950,
        'stock_quantity' => 10,
    ])->assertCreated();

    $second = postJson('/api/admin/products', [
        'title' => 'Body Cream Scrubs Deluxe',
        'category_id' => $category->id,
        'price' => 1100,
        'stock_quantity' => 10,
    ])->assertCreated();

    expect($first->json('data.slug'))->toBe('body-cream-scrubs-original');
    expect($second->json('data.slug'))->toBe('body-cream-scrubs-deluxe');
    expect($first->json('data.default_variant.sku'))->toBe('SKU-BODY-CREAM-SCRUBS');
    expect($second->json('data.default_variant.sku'))->toBe('SKU-BODY-CREAM-SCRUBS-2');

    // Updating second product to the exact same title as first must still yield unique slug & SKU
    $updated = putJson('/api/admin/products/'.$second->json('data.id'), [
        'title' => 'Body Cream Scrubs Original',
    ])->assertOk();

    expect($updated->json('data.slug'))->toBe('body-cream-scrubs-original-1');
    expect($updated->json('data.default_variant.sku'))->toBe('SKU-BODY-CREAM-SCRUBS-2');
    expect($updated->json('data.slug'))->not->toBe($first->json('data.slug'));
    expect($updated->json('data.default_variant.sku'))->not->toBe($first->json('data.default_variant.sku'));
});

test('long titles with filler words generate concise unique 3-word SKUs', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $category = Category::factory()->create(['name' => 'Hair Extensions']);

    $longTitle = 'Long Deep Curl Water Wave Drawstring Ponytail Hair Extension Copper Ginger Natural Black';

    $first = postJson('/api/admin/products', [
        'title' => $longTitle,
        'category_id' => $category->id,
        'price' => 1500,
        'stock_quantity' => 5,
    ])->assertCreated();

    $duplicate = postJson('/api/admin/products', [
        'title' => $longTitle,
        'category_id' => $category->id,
        'price' => 1500,
        'stock_quantity' => 5,
    ])->assertCreated();

    $withStopWords = postJson('/api/admin/products', [
        'title' => 'The Silk and Cotton Scarf with Gold Trim',
        'category_id' => $category->id,
        'price' => 800,
        'stock_quantity' => 8,
    ])->assertCreated();

    expect($first->json('data.default_variant.sku'))->toBe('SKU-LONG-DEEP-CURL');
    expect($duplicate->json('data.default_variant.sku'))->toBe('SKU-LONG-DEEP-CURL-2');
    expect($withStopWords->json('data.default_variant.sku'))->toBe('SKU-SILK-COTTON-SCARF');
});
