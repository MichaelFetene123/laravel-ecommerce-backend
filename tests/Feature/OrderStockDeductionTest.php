<?php

use App\Jobs\ProcessPaidOrder;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\OrderStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    Config::set('services.chapa.secret_key', 'CHASECK_TEST-1234567890');
    Config::set('services.chapa.base_url', 'https://api.chapa.co/v1');
    Config::set('services.chapa.webhook_secret', 'CHASECK_TEST-1234567890');
});

function createPendingOrderWithStock(int $initialStock = 10, int $orderQty = 3): array
{
    $user = User::factory()->create();
    $category = Category::factory()->create(['name' => 'Skincare']);
    $product = Product::factory()->create([
        'category_id' => $category->id,
        'title' => 'Botanical Serum',
    ]);
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
        'stock_quantity' => $initialStock,
        'price' => 500,
    ]);

    $txRef = 'TX-STOCK-'.uniqid();
    $order = Order::create([
        'user_id' => $user->id,
        'order_number' => 'ORD-STOCK-'.uniqid(),
        'tx_ref' => $txRef,
        'status' => 'pending',
        'subtotal' => 500 * $orderQty,
        'total' => 500 * $orderQty,
        'currency' => 'ETB',
    ]);

    OrderItem::create([
        'order_id' => $order->id,
        'product_variant_id' => $variant->id,
        'product_title_snapshot' => $product->title,
        'variant_sku_snapshot' => $variant->sku,
        'unit_price_snapshot' => 500,
        'quantity' => $orderQty,
        'line_total' => 500 * $orderQty,
    ]);

    Payment::create([
        'order_id' => $order->id,
        'tx_ref' => $txRef,
        'amount' => 500 * $orderQty,
        'currency' => 'ETB',
        'status' => 'initiated',
    ]);

    return [$user, $variant, $order, $txRef];
}

test('payment verification immediately deducts stock and prevents duplicate deductions', function () {
    Queue::fake();

    [$user, $variant, $order, $txRef] = createPendingOrderWithStock(10, 3);

    Http::fake([
        "https://api.chapa.co/v1/transaction/verify/{$txRef}" => Http::response([
            'status' => 'success',
            'data' => [
                'status' => 'success',
                'reference' => 'CHAPA-REF-1',
                'payment_method' => 'telebirr',
            ],
        ], 200),
    ]);

    actingAs($user, 'sanctum');

    // First verify: stock should drop immediately from 10 to 7 (even with Queue::fake())
    postJson('/api/checkout/verify', ['tx_ref' => $txRef])
        ->assertOk()
        ->assertJsonPath('status', 'success');

    expect($variant->fresh()->stock_quantity)->toBe(7);
    expect($order->fresh()->stock_deducted_at)->not->toBeNull();

    // Repeat verify & queued job execution must NOT deduct stock again
    postJson('/api/checkout/verify', ['tx_ref' => $txRef])->assertOk();
    app(OrderStockService::class)->deductStockForPaidOrder($order->id);
    (new ProcessPaidOrder($order->id))->handle(app(OrderStockService::class));

    expect($variant->fresh()->stock_quantity)->toBe(7);
});

test('chapa webhook immediately deducts stock once and ignores duplicate webhooks', function () {
    Queue::fake();

    [$user, $variant, $order, $txRef] = createPendingOrderWithStock(8, 2);

    $payload = json_encode([
        'tx_ref' => $txRef,
        'status' => 'success',
        'reference' => 'CHAPA-WH-1',
        'payment_method' => 'cbebirr',
    ]);
    $signature = hash_hmac('sha256', $payload, 'CHASECK_TEST-1234567890');

    $this->call(
        'POST',
        '/api/webhooks/chapa',
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CHAPA_SIGNATURE' => $signature,
        ],
        $payload
    )->assertOk();

    expect($variant->fresh()->stock_quantity)->toBe(6);
    expect($order->fresh()->stock_deducted_at)->not->toBeNull();

    // Duplicate webhook must not deduct again
    $this->call(
        'POST',
        '/api/webhooks/chapa',
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CHAPA_SIGNATURE' => $signature,
        ],
        $payload
    )->assertOk();

    expect($variant->fresh()->stock_quantity)->toBe(6);
});

test('admin marking order as paid deducts stock once without duplicating on subsequent status changes', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    [, $variant, $order] = createPendingOrderWithStock(12, 4);

    actingAs($admin, 'sanctum');

    patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'paid'])
        ->assertOk();

    expect($variant->fresh()->stock_quantity)->toBe(8);
    expect($order->fresh()->stock_deducted_at)->not->toBeNull();

    // Moving from paid -> completed must not deduct again
    patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'completed'])
        ->assertOk();

    expect($variant->fresh()->stock_quantity)->toBe(8);
});
