<?php

use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

test('public categories endpoint returns active root categories with active children ordered by sort order', function () {
    // Root categories with sort_order
    $rootCat2 = Category::factory()->create([
        'parent_id' => null,
        'name' => 'Root Category 2',
        'sort_order' => 20,
        'is_active' => true,
    ]);

    $rootCat1 = Category::factory()->create([
        'parent_id' => null,
        'name' => 'Root Category 1',
        'sort_order' => 10,
        'is_active' => true,
    ]);

    // Inactive root category
    Category::factory()->create([
        'parent_id' => null,
        'name' => 'Inactive Root Category',
        'sort_order' => 5,
        'is_active' => false,
    ]);

    // Active and inactive children under rootCat1
    $activeChild = Category::factory()->create([
        'parent_id' => $rootCat1->id,
        'name' => 'Active Child Category',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    Category::factory()->create([
        'parent_id' => $rootCat1->id,
        'name' => 'Inactive Child Category',
        'sort_order' => 2,
        'is_active' => false,
    ]);

    $response = getJson('/api/categories');

    $response->assertSuccessful()
        ->assertJsonCount(2);

    $data = $response->json();
    expect($data[0]['id'])->toBe($rootCat1->id)
        ->and($data[1]['id'])->toBe($rootCat2->id)
        ->and($data[0]['children'])->toHaveCount(1)
        ->and($data[0]['children'][0]['id'])->toBe($activeChild->id);
});

test('public products endpoint returns active products with default variant and images paginated', function () {
    // Create 25 active products
    $activeProducts = Product::factory()->count(25)->create([
        'is_active' => true,
    ]);

    // Create 3 inactive products
    Product::factory()->count(3)->create([
        'is_active' => false,
    ]);

    foreach ($activeProducts as $product) {
        ProductVariant::factory()->create([
            'product_id' => $product->id,
            'is_default' => true,
            'price' => 99.99,
        ]);

        ProductImage::factory()->create([
            'product_id' => $product->id,
            'path' => 'products/sample.png',
        ]);
    }

    $response = getJson('/api/products');

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'title',
                    'slug',
                    'is_active',
                    'default_variant' => ['id', 'price', 'is_default'],
                    'images' => [
                        '*' => ['id', 'path'],
                    ],
                ],
            ],
            'current_page',
            'per_page',
            'total',
        ]);

    expect($response->json('per_page'))->toBe(20)
        ->and($response->json('total'))->toBe(25)
        ->and($response->json('data'))->toHaveCount(20);
});

test('public product show endpoint returns product details with relations', function () {
    $category = Category::factory()->create(['name' => 'Smartphones']);

    /** @var Product $product */
    $product = Product::factory()->create([
        'category_id' => $category->id,
        'title' => 'Flagship Phone 15',
        'slug' => 'flagship-phone-15',
        'is_active' => true,
    ]);

    $image = ProductImage::factory()->create([
        'product_id' => $product->id,
        'path' => 'products/phone.png',
    ]);

    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
        'sku' => 'PHONE-15-BLK',
        'price' => 999.00,
        'is_default' => true,
    ]);

    $colorAttribute = Attribute::factory()->create(['name' => 'Color']);
    $colorValue = AttributeValue::factory()->create([
        'attribute_id' => $colorAttribute->id,
        'value' => 'Midnight Black',
        'slug' => 'midnight-black',
    ]);

    $variant->attributeValues()->attach($colorValue->id);

    $response = getJson('/api/products/flagship-phone-15');

    $response->assertSuccessful()
        ->assertJson([
            'id' => $product->id,
            'title' => 'Flagship Phone 15',
            'slug' => 'flagship-phone-15',
            'category' => [
                'id' => $category->id,
                'name' => 'Smartphones',
            ],
            'images' => [
                ['id' => $image->id, 'path' => 'products/phone.png'],
            ],
            'variants' => [
                [
                    'id' => $variant->id,
                    'sku' => 'PHONE-15-BLK',
                    'attribute_values' => [
                        [
                            'id' => $colorValue->id,
                            'value' => 'Midnight Black',
                            'attribute' => [
                                'id' => $colorAttribute->id,
                                'name' => 'Color',
                            ],
                        ],
                    ],
                ],
            ],
        ]);
});

test('public product show endpoint returns 404 for non-existent product', function () {
    getJson('/api/products/non-existent-product')
        ->assertNotFound();
});

test('public product show endpoint returns 404 for inactive product', function () {
    Product::factory()->create([
        'title' => 'Inactive Product',
        'slug' => 'inactive-product',
        'is_active' => false,
    ]);

    getJson('/api/products/inactive-product')
        ->assertNotFound();
});

test('filtering products by parent category includes products assigned to its subcategories', function () {
    $parent = Category::factory()->create(['name' => 'Skincare', 'is_active' => true]);
    $child = Category::factory()->create([
        'name' => 'Serums',
        'parent_id' => $parent->id,
        'is_active' => true,
    ]);
    $other = Category::factory()->create(['name' => 'Fragrances', 'is_active' => true]);

    $parentProduct = Product::factory()->create([
        'category_id' => $parent->id,
        'title' => 'Parent Cleanser',
        'is_active' => true,
    ]);
    $childProduct = Product::factory()->create([
        'category_id' => $child->id,
        'title' => 'Vitamin C Serum',
        'is_active' => true,
    ]);
    Product::factory()->create([
        'category_id' => $other->id,
        'title' => 'Oud Perfume',
        'is_active' => true,
    ]);

    $parentResponse = getJson("/api/products?category_id={$parent->id}")
        ->assertSuccessful();

    $parentTitles = collect($parentResponse->json('data'))->pluck('title')->all();
    expect($parentTitles)->toContain($parentProduct->title, $childProduct->title);
    expect($parentTitles)->not->toContain('Oud Perfume');

    $childResponse = getJson("/api/products?category_id={$child->id}")
        ->assertSuccessful();

    $childTitles = collect($childResponse->json('data'))->pluck('title')->all();
    expect($childTitles)->toBe([$childProduct->title]);
});

test('creating a product with a subcategory saves it under both the subcategory and its direct parent only', function () {
    $admin = \App\Models\User::factory()->create(['role' => 'admin']);
    $parent = Category::factory()->create(['name' => 'Skincare', 'is_active' => true]);
    $selectedSub = Category::factory()->create([
        'name' => 'Serums',
        'parent_id' => $parent->id,
        'is_active' => true,
    ]);
    $siblingSub = Category::factory()->create([
        'name' => 'Cleansers',
        'parent_id' => $parent->id,
        'is_active' => true,
    ]);
    $unrelated = Category::factory()->create(['name' => 'Perfumes', 'is_active' => true]);

    \Pest\Laravel\actingAs($admin, 'sanctum');

    $response = \Pest\Laravel\postJson('/api/admin/products', [
        'title' => 'Niacinamide Glow Serum',
        'category_id' => $selectedSub->id,
        'price' => 1200,
        'stock_quantity' => 15,
        'is_active' => true,
    ])->assertCreated();

    $productId = $response->json('data.id');
    $assignedCategoryIds = Product::findOrFail($productId)->categories()->pluck('categories.id')->all();

    expect($assignedCategoryIds)->toContain($selectedSub->id, $parent->id);
    expect($assignedCategoryIds)->not->toContain($siblingSub->id, $unrelated->id);

    // Storefront filtering matches parent & selected subcategory, not sibling or unrelated
    expect(collect(getJson("/api/products?category_id={$parent->id}")->json('data'))->pluck('id')->all())
        ->toContain($productId);
    expect(collect(getJson("/api/products?category_id={$selectedSub->id}")->json('data'))->pluck('id')->all())
        ->toContain($productId);
    expect(collect(getJson("/api/products?category_id={$siblingSub->id}")->json('data'))->pluck('id')->all())
        ->not->toContain($productId);
    expect(collect(getJson("/api/products?category_id={$unrelated->id}")->json('data'))->pluck('id')->all())
        ->not->toContain($productId);
});

test('hiding a subcategory hides its products from both the subcategory and root category on storefront', function () {
    $admin = \App\Models\User::factory()->create(['role' => 'admin']);
    $root = Category::factory()->create(['name' => 'Body Care & Lotions', 'is_active' => true]);
    $sub = Category::factory()->create([
        'name' => 'Body Cream Scrubs',
        'parent_id' => $root->id,
        'is_active' => true,
    ]);

    \Pest\Laravel\actingAs($admin, 'sanctum');

    $created = \Pest\Laravel\postJson('/api/admin/products', [
        'title' => 'Sugar Whipped Scrub',
        'category_id' => $sub->id,
        'price' => 800,
        'stock_quantity' => 5,
        'is_active' => true,
    ])->assertCreated();

    $productId = $created->json('data.id');
    $slug = $created->json('data.slug');

    // Visible initially under root, subcategory, all products, and detail
    expect(collect(getJson("/api/products?category_id={$root->id}")->json('data'))->pluck('id')->all())
        ->toContain($productId);
    expect(collect(getJson("/api/products?category_id={$sub->id}")->json('data'))->pluck('id')->all())
        ->toContain($productId);
    getJson("/api/products/{$slug}")->assertOk();

    // Hide the subcategory
    \Pest\Laravel\putJson("/api/admin/categories/{$sub->id}", [
        'name' => $sub->name,
        'is_active' => false,
    ])->assertOk();

    // Hidden from root category, subcategory, all products, and detail
    expect(collect(getJson("/api/products?category_id={$root->id}")->json('data'))->pluck('id')->all())
        ->not->toContain($productId);
    expect(collect(getJson("/api/products?category_id={$sub->id}")->json('data'))->pluck('id')->all())
        ->not->toContain($productId);
    expect(collect(getJson('/api/products')->json('data'))->pluck('id')->all())
        ->not->toContain($productId);
    getJson("/api/products/{$slug}")->assertNotFound();

    // Re-activate the subcategory -> visible again
    \Pest\Laravel\putJson("/api/admin/categories/{$sub->id}", [
        'name' => $sub->name,
        'is_active' => true,
    ])->assertOk();

    expect(collect(getJson("/api/products?category_id={$root->id}")->json('data'))->pluck('id')->all())
        ->toContain($productId);
});
