<?php

namespace App\Jobs;

use App\Services\OrderStockService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessPaidOrder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct(public int $orderId) {}

    /**
     * Execute the job to ensure stock is deducted idempotently and run post-payment tasks.
     */
    public function handle(?OrderStockService $orderStockService = null): void
    {
        ($orderStockService ?? app(OrderStockService::class))->deductStockForPaidOrder($this->orderId);
    }
}
