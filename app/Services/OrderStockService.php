<?php

namespace App\Services;

use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderStockService
{
    public function __construct(
        protected CatalogCacheService $catalogCache
    ) {}

    /**
     * Deduct variant stock once for a paid order and flush affected catalog caches.
     *
     * Returns true if stock was deducted in this call, false if skipped (not paid or already deducted).
     */
    public function deductStockForPaidOrder(Order|int $order): bool
    {
        $orderId = $order instanceof Order ? $order->id : $order;

        $affectedVariants = [];

        $deducted = DB::transaction(function () use ($orderId, &$affectedVariants): bool {
            $lockedOrder = Order::query()
                ->with('items')
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();

            if (! $lockedOrder) {
                Log::warning("OrderStockService: Order #{$orderId} not found.");

                return false;
            }

            if (! $lockedOrder->isPaid() || $lockedOrder->stock_deducted_at !== null) {
                return false;
            }

            foreach ($lockedOrder->items as $item) {
                if (! $item->product_variant_id) {
                    continue;
                }

                $variant = ProductVariant::query()
                    ->where('id', $item->product_variant_id)
                    ->lockForUpdate()
                    ->first();

                if (! $variant) {
                    continue;
                }

                $newQuantity = max(0, (int) $variant->stock_quantity - (int) $item->quantity);
                $variant->update(['stock_quantity' => $newQuantity]);
                $affectedVariants[] = $variant;
            }

            $lockedOrder->forceFill([
                'stock_deducted_at' => now(),
            ])->save();

            return true;
        });

        if (! $deducted) {
            return false;
        }

        DB::afterCommit(function () use ($affectedVariants): void {
            $flushedProductIds = [];

            foreach ($affectedVariants as $variant) {
                $this->catalogCache->flushVariant($variant);

                if ($variant->product_id && ! in_array($variant->product_id, $flushedProductIds, true)) {
                    $this->catalogCache->flushProduct((int) $variant->product_id);
                    $flushedProductIds[] = (int) $variant->product_id;
                }
            }
        });

        Log::info("OrderStockService: Deducted stock for paid Order ID {$orderId}.");

        return true;
    }
}
