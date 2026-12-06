<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

class Order extends Model
{
    use HasFactory, Prunable;

    protected $fillable = [
        'user_id',
        'order_number',
        'tx_ref',
        'status',
        'billing_address_id',
        'subtotal',
        'total',
        'currency',
        'paid_at',
        'stock_deducted_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_at' => 'datetime',
            'stock_deducted_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function billingAddress()
    {
        return $this->belongsTo(Address::class, 'billing_address_id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid' || $this->status === 'completed';
    }

    /**
     * Get the prunable model query for stale unpaid/abandoned orders.
     * Paid and completed orders are never pruned.
     */
    public function prunable(): Builder
    {
        $days = max(1, (int) config('orders.stale_prune_days', 30));

        return static::query()
            ->whereIn('status', ['pending', 'failed', 'cancelled'])
            ->whereNull('paid_at')
            ->whereNull('stock_deducted_at')
            ->where('created_at', '<=', now()->subDays($days))
            ->whereDoesntHave('payments', fn (Builder $query) => $query->where('status', 'success'));
    }
}
