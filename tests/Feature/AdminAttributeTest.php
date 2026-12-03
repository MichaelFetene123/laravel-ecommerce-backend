<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

test('guest and non-admin customers cannot manage attributes', function () {
    getJson('/api/admin/attributes')->assertUnauthorized();
    postJson('/api/admin/attributes', ['name' => 'Bottle Volume'])->assertUnauthorized();

    $customer = User::factory()->create(['role' => 'customer']);

    actingAs($customer)->getJson('/api/admin/attributes')->assertForbidden();
    actingAs($customer)->postJson('/api/admin/attributes', ['name' => 'Bottle Volume'])->assertForbidden();
});

test('admin can create, edit, add values, update values, and delete attributes safely', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    // Create attribute with initial values
    $created = actingAs($admin)->postJson('/api/admin/attributes', [
        'name' => 'Bottle Volume',
        'values' => ['30ml', '50ml'],
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Bottle Volume')
        ->assertJsonPath('data.slug', 'bottle-volume')
        ->assertJsonCount(2, 'data.values');

    $attrId = $created->json('data.id');
    $firstValId = $created->json('data.values.0.id');

    // Rename attribute
    actingAs($admin)->putJson("/api/admin/attributes/{$attrId}", [
        'name' => 'Fragrance Volume',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Fragrance Volume')
        ->assertJsonPath('data.slug', 'fragrance-volume');

    // Add option value
    $addedVal = actingAs($admin)->postJson("/api/admin/attributes/{$attrId}/values", [
        'value' => '100ml',
    ])->assertCreated()
        ->assertJsonPath('data.value', '100ml');

    $addedValId = $addedVal->json('data.id');

    // Rename option value
    actingAs($admin)->putJson("/api/admin/attributes/{$attrId}/values/{$addedValId}", [
        'value' => '100 ml',
    ])->assertOk()
        ->assertJsonPath('data.value', '100 ml');

    // Attach first value to a product variant and verify delete attribute is blocked (422)
    $category = Category::factory()->create(['name' => 'Perfume', 'slug' => 'perfume']);
    $product = Product::factory()->create(['category_id' => $category->id]);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'is_default' => true]);
    $variant->attributeValues()->sync([$firstValId]);

    actingAs($admin)->deleteJson("/api/admin/attributes/{$attrId}")->assertStatus(422);

    // Deleting the option value detaches it cleanly, then attribute can be deleted
    actingAs($admin)->deleteJson("/api/admin/attributes/{$attrId}/values/{$firstValId}")->assertOk();
    actingAs($admin)->deleteJson("/api/admin/attributes/{$attrId}")->assertOk();

    $this->assertDatabaseMissing('attributes', ['id' => $attrId]);
});
