<?php

use App\Models\Address;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

test('non-admin customers cannot access admin management endpoints', function () {
    $customer = User::factory()->create(['role' => 'customer']);

    actingAs($customer)->getJson('/api/admin/dashboard')->assertForbidden();
    actingAs($customer)->getJson('/api/admin/orders')->assertForbidden();
    actingAs($customer)->getJson('/api/admin/customers')->assertForbidden();
    actingAs($customer)->getJson('/api/admin/payments')->assertForbidden();
    actingAs($customer)->getJson('/api/admin/categories')->assertForbidden();
});

test('unauthenticated users receive 401 on admin management endpoints', function () {
    getJson('/api/admin/dashboard')->assertUnauthorized();
    getJson('/api/admin/orders')->assertUnauthorized();
    getJson('/api/admin/customers')->assertUnauthorized();
    getJson('/api/admin/payments')->assertUnauthorized();
    getJson('/api/admin/categories')->assertUnauthorized();
});

test('admin dashboard returns live aggregated metrics and runtime config', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $customer = User::factory()->create(['role' => 'customer']);
    $address = Address::factory()->create(['user_id' => $customer->id]);
    $category = Category::factory()->create();
    Product::factory()->create(['category_id' => $category->id, 'is_active' => true]);

    Order::factory()->create(['user_id' => $customer->id, 'billing_address_id' => $address->id, 'status' => 'paid', 'total' => 1500.00]);
    Order::factory()->create(['user_id' => $customer->id, 'billing_address_id' => $address->id, 'status' => 'completed', 'total' => 500.00]);
    Order::factory()->create(['user_id' => $customer->id, 'billing_address_id' => $address->id, 'status' => 'pending', 'total' => 999.00]);

    $response = actingAs($admin)->getJson('/api/admin/dashboard');

    $response->assertSuccessful()
        ->assertJsonPath('metrics.total_orders', 3)
        ->assertJsonPath('metrics.pending_orders', 1)
        ->assertJsonPath('metrics.paid_orders', 2)
        ->assertJsonPath('metrics.total_products', 1)
        ->assertJsonPath('metrics.total_customers', 1)
        ->assertJsonPath('config.currency', 'ETB')
        ->assertJsonPath('config.shipping_city', 'Ethiopia / Arba Minch');

    expect((float) $response->json('metrics.total_revenue'))->toBe(2000.0);
});

test('admin orders endpoint filters, searches, shows details, and updates status', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $customer = User::factory()->create(['role' => 'customer', 'name' => 'Selamawit Bekele', 'email' => 'selam@example.com']);

    $pendingOrder = Order::factory()->create([
        'user_id' => $customer->id,
        'order_number' => 'ORD-PEND001',
        'status' => 'pending',
        'paid_at' => null,
        'total' => 1200.00,
    ]);
    Order::factory()->create([
        'user_id' => $customer->id,
        'order_number' => 'ORD-PAID002',
        'status' => 'paid',
        'total' => 2300.00,
    ]);

    $list = actingAs($admin)->getJson('/api/admin/orders?status=pending&search=Selamawit');
    $list->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.order_number', 'ORD-PEND001')
        ->assertJsonPath('summary.all', 2)
        ->assertJsonPath('summary.pending', 1)
        ->assertJsonPath('summary.paid', 1);

    actingAs($admin)->getJson('/api/admin/orders/ORD-PEND001')
        ->assertSuccessful()
        ->assertJsonPath('user.email', 'selam@example.com');

    actingAs($admin)->patchJson("/api/admin/orders/{$pendingOrder->id}/status", [
        'status' => 'paid',
    ])
        ->assertSuccessful()
        ->assertJsonPath('order.status', 'paid');

    $pendingOrder->refresh();
    expect($pendingOrder->status)->toBe('paid');
    expect($pendingOrder->paid_at)->not->toBeNull();
});

test('admin customers endpoint aggregates orders count and paid spend per user', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $customer = User::factory()->create(['role' => 'customer', 'name' => 'Abebe Tesfaye']);
    $address = Address::factory()->create(['user_id' => $customer->id]);

    Order::factory()->create(['user_id' => $customer->id, 'billing_address_id' => $address->id, 'status' => 'paid', 'total' => 1800.00]);
    Order::factory()->create(['user_id' => $customer->id, 'billing_address_id' => $address->id, 'status' => 'cancelled', 'total' => 700.00]);

    $response = actingAs($admin)->getJson('/api/admin/customers?role=customer&search=Abebe');

    $response->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.orders_count', 2)
        ->assertJsonPath('summary.customers', 1)
        ->assertJsonPath('summary.admins', 1);

    expect((float) $response->json('data.0.total_spent'))->toBe(1800.0);
});

test('admin payments endpoint lists transactions with gateway summary counts', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $order = Order::factory()->create(['order_number' => 'ORD-PAYTEST1']);

    Payment::factory()->create([
        'order_id' => $order->id,
        'tx_ref' => 'TX-SUCCESS99',
        'amount' => 3400.00,
        'status' => 'success',
        'channel' => 'Telebirr',
    ]);
    Payment::factory()->create([
        'order_id' => $order->id,
        'tx_ref' => 'TX-INIT01',
        'amount' => 950.00,
        'status' => 'initiated',
        'channel' => 'CBE Birr',
    ]);

    $response = actingAs($admin)->getJson('/api/admin/payments?search=TX-SUCCESS99');

    $response->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.order.order_number', 'ORD-PAYTEST1')
        ->assertJsonPath('summary.successful_count', 1)
        ->assertJsonPath('summary.initiated_count', 1);

    expect((float) $response->json('summary.total_volume'))->toBe(3400.0);
});

test('admin categories CRUD creates updates prevents cycles and blocks deleting occupied categories', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $createRoot = actingAs($admin)->postJson('/api/admin/categories', [
        'name' => 'Botanical Skincare',
        'description' => 'Natural facial serums and cleansers',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $createRoot->assertCreated()
        ->assertJsonPath('category.slug', 'botanical-skincare');

    $rootId = $createRoot->json('category.id');

    $createChild = actingAs($admin)->postJson('/api/admin/categories', [
        'name' => 'Night Serums',
        'parent_id' => $rootId,
    ])->assertCreated();

    $childId = $createChild->json('category.id');

    // Prevent cycle: cannot assign parent to its own child
    actingAs($admin)->putJson("/api/admin/categories/{$rootId}", [
        'parent_id' => $childId,
    ])->assertStatus(422);

    // Block deleting parent while subcategory exists
    actingAs($admin)->deleteJson("/api/admin/categories/{$rootId}")
        ->assertStatus(422);

    // Block deleting category while a product belongs to it
    $product = Product::factory()->create(['category_id' => $childId]);
    actingAs($admin)->deleteJson("/api/admin/categories/{$childId}")
        ->assertStatus(422);

    // Clean delete once empty
    $product->delete();
    actingAs($admin)->deleteJson("/api/admin/categories/{$childId}")->assertSuccessful();
    actingAs($admin)->deleteJson("/api/admin/categories/{$rootId}")->assertSuccessful();
});

test('admin categories auto-generate unique hyphenated slugs on create and rename', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $skinCare = actingAs($admin)->postJson('/api/admin/categories', [
        'name' => 'Skin Care',
    ])->assertCreated()
        ->assertJsonPath('category.slug', 'skin-care');

    $perfume = actingAs($admin)->postJson('/api/admin/categories', [
        'name' => 'Perfume',
    ])->assertCreated()
        ->assertJsonPath('category.slug', 'perfume');

    $duplicateSkinCare = actingAs($admin)->postJson('/api/admin/categories', [
        'name' => 'Skin Care',
    ])->assertCreated()
        ->assertJsonPath('category.slug', 'skin-care-2');

    $skinCareId = $skinCare->json('category.id');

    // Renaming a category automatically updates its slug uniquely
    actingAs($admin)->putJson("/api/admin/categories/{$skinCareId}", [
        'name' => 'Luxury Perfume',
    ])->assertOk()
        ->assertJsonPath('category.slug', 'luxury-perfume');

    $this->assertDatabaseHas('categories', [
        'id' => $skinCareId,
        'slug' => 'luxury-perfume',
    ]);

    actingAs($admin)->deleteJson('/api/admin/categories/'.$duplicateSkinCare->json('category.id'))->assertSuccessful();
    actingAs($admin)->deleteJson('/api/admin/categories/'.$perfume->json('category.id'))->assertSuccessful();
    actingAs($admin)->deleteJson('/api/admin/categories/'.$skinCareId)->assertSuccessful();
});
