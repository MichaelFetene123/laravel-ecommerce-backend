<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminCustomerController extends Controller
{
    /**
     * List registered accounts with order counts and paid spend totals.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->integer('per_page', 15), 100));
        $role = trim((string) $request->query('role', 'all'));
        $search = trim((string) $request->query('search', ''));

        $query = User::query()
            ->select(['id', 'name', 'email', 'phone', 'role', 'email_verified_at', 'created_at', 'updated_at'])
            ->with([
                'addresses',
                'orders' => fn ($q) => $q
                    ->select(['id', 'user_id', 'order_number', 'status', 'total', 'currency', 'paid_at', 'created_at'])
                    ->latest()
                    ->limit(5),
            ])
            ->withCount('orders')
            ->withSum(
                ['orders as total_spent' => fn ($q) => $q->whereIn('status', ['paid', 'completed'])],
                'total'
            )
            ->latest();

        if (in_array($role, ['customer', 'admin'], true)) {
            $query->where('role', $role);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $customers = $query->paginate($perPage);

        return response()->json(array_merge(
            $customers->toArray(),
            [
                'summary' => [
                    'total_users' => User::count(),
                    'customers' => User::where('role', 'customer')->count(),
                    'admins' => User::where('role', 'admin')->count(),
                ],
            ]
        ));
    }
}
