<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;

uses(RefreshDatabase::class);

function makeOrderAtAge(array $orderOverrides, int $daysOld, string $paymentStatus = 'initiated'): Order
{
    $user = User::factory()->create();
    $createdAt = now()->subDays($daysOld);

    $order = Order::create(array_merge([
        'user_id' => $user->id,
        'order_number' => 'ORD-PRUNE-'.uniqid(),
        'tx_ref' => 'TX-PRUNE-'.uniqid(),
        'status' => 'pending',
        'subtotal' => 500,
        'total' => 500,
        'currency' => 'ETB',
    ], $orderOverrides));

    $order->forceFill([
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ])->saveQuietly();

    OrderItem::create([
        'order_id' => $order->id,
        'product_variant_id' => null,
        'product_title_snapshot' => 'Test Product',
        'variant_sku_snapshot' => 'SKU-TEST',
        'unit_price_snapshot' => 500,
        'quantity' => 1,
        'line_total' => 500,
    ]);

    Payment::create([
        'order_id' => $order->id,
        'tx_ref' => $order->tx_ref,
        'amount' => 500,
        'currency' => 'ETB',
        'status' => $paymentStatus,
    ]);

    return $order->fresh();
}

test('model:prune removes stale pending, failed, and cancelled orders while preserving paid, completed, and recent orders', function () {
    Config::set('orders.stale_prune_days', 30);

    // Should be pruned (> 30 days, unpaid, no stock deducted)
    $stalePending = makeOrderAtAge(['status' => 'pending'], 35, 'initiated');
    $staleFailed = makeOrderAtAge(['status' => 'failed'], 45, 'failed');
    $staleCancelled = makeOrderAtAge(['status' => 'cancelled'], 60, 'initiated');

    // Should be preserved (recent < 30 days)
    $recentPending = makeOrderAtAge(['status' => 'pending'], 10, 'initiated');
    $recentFailed = makeOrderAtAge(['status' => 'failed'], 20, 'failed');

    // Should NEVER be pruned even if very old
    $oldPaid = makeOrderAtAge(['status' => 'paid', 'paid_at' => now()->subDays(120)], 120, 'success');
    $oldCompleted = makeOrderAtAge(['status' => 'completed', 'paid_at' => now()->subDays(200)], 200, 'success');

    // Safety guards: even if status were pending/cancelled, never prune if paid_at, stock_deducted_at, or success payment exists
    $pendingWithSuccessPayment = makeOrderAtAge(['status' => 'pending'], 40, 'success');
    $cancelledWithStockDeducted = makeOrderAtAge([
        'status' => 'cancelled',
        'stock_deducted_at' => now()->subDays(40),
    ], 40, 'initiated');

    Artisan::call('model:prune', [
        '--model' => [Order::class],
    ]);

    // Pruned orders and their cascaded items/payments are removed
    assertDatabaseMissing('orders', ['id' => $stalePending->id]);
    assertDatabaseMissing('order_items', ['order_id' => $stalePending->id]);
    assertDatabaseMissing('payments', ['order_id' => $stalePending->id]);

    assertDatabaseMissing('orders', ['id' => $staleFailed->id]);
    assertDatabaseMissing('orders', ['id' => $staleCancelled->id]);

    // Preserved orders remain intact
    assertDatabaseHas('orders', ['id' => $recentPending->id]);
    assertDatabaseHas('orders', ['id' => $recentFailed->id]);
    assertDatabaseHas('orders', ['id' => $oldPaid->id]);
    assertDatabaseHas('orders', ['id' => $oldCompleted->id]);
    assertDatabaseHas('orders', ['id' => $pendingWithSuccessPayment->id]);
    assertDatabaseHas('orders', ['id' => $cancelledWithStockDeducted->id]);
});
