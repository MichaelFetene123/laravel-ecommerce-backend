<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderStockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminOrderController extends Controller
{
    public function __construct(
        protected OrderStockService $orderStockService
    ) {}

    /**
     * List all customer orders with filtering, search, pagination, and status counts.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->integer('per_page', 15), 100));
        $status = trim((string) $request->query('status', 'all'));
        $search = trim((string) $request->query('search', ''));

        $query = Order::query()
            ->with(['user:id,name,email,phone', 'billingAddress', 'items.variant.attributeValues.attribute', 'payments'])
            ->latest();

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhere('tx_ref', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        $orders = $query->paginate($perPage);

        return response()->json(array_merge(
            $orders->toArray(),
            [
                'summary' => [
                    'all' => Order::count(),
                    'pending' => Order::where('status', 'pending')->count(),
                    'paid' => Order::whereIn('status', ['paid', 'completed'])->count(),
                    'cancelled' => Order::whereIn('status', ['cancelled', 'failed'])->count(),
                ],
            ]
        ));
    }

    /**
     * Show a single order by order_number or numeric ID.
     */
    public function show(string $orderNumber): JsonResponse
    {
        $order = Order::query()
            ->where(function ($query) use ($orderNumber) {
                $query->where('order_number', $orderNumber);
                if (ctype_digit($orderNumber)) {
                    $query->orWhere('id', (int) $orderNumber);
                }
            })
            ->with(['user:id,name,email,phone', 'billingAddress', 'items.variant.attributeValues.attribute', 'payments'])
            ->firstOrFail();

        return response()->json($order);
    }

    /**
     * Update an order's fulfillment/payment status.
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:pending,paid,completed,failed,cancelled'],
        ]);

        $order = Order::findOrFail($id);
        $order->status = $validated['status'];

        if (in_array($validated['status'], ['paid', 'completed'], true) && $order->paid_at === null) {
            $order->paid_at = now();
        }

        $order->save();

        if ($order->isPaid()) {
            $this->orderStockService->deductStockForPaidOrder($order);
        }

        $order->refresh()->load(['user:id,name,email,phone', 'billingAddress', 'items.variant.attributeValues.attribute', 'payments']);

        return response()->json([
            'message' => 'Order status updated successfully.',
            'order' => $order,
        ]);
    }
}
