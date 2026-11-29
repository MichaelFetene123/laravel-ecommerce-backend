<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class AdminDashboardController extends Controller
{
    /**
     * Return live storefront operational metrics and runtime configuration summary.
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'metrics' => [
                'total_revenue' => (float) Order::whereIn('status', ['paid', 'completed'])->sum('total'),
                'total_orders' => Order::count(),
                'pending_orders' => Order::where('status', 'pending')->count(),
                'paid_orders' => Order::whereIn('status', ['paid', 'completed'])->count(),
                'cancelled_orders' => Order::whereIn('status', ['cancelled', 'failed'])->count(),
                'total_products' => Product::count(),
                'active_products' => Product::where('is_active', true)->count(),
                'total_categories' => Category::count(),
                'total_customers' => User::where('role', 'customer')->count(),
            ],
            'config' => [
                'store_name' => 'Wende Cosmetics',
                'app_name' => config('app.name'),
                'frontend_url' => config('app.frontend_url'),
                'currency' => 'ETB',
                'timezone' => config('app.timezone'),
                'payment_gateway' => 'Chapa',
                'chapa_configured' => filled(config('services.chapa.secret_key')),
                'chapa_webhook_configured' => filled(config('services.chapa.webhook_secret')),
                'shipping_city' => 'Ethiopia / Arba Minch',
            ],
        ]);
    }
}
