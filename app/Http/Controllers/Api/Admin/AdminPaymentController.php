<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminPaymentController extends Controller
{
    /**
     * List Chapa gateway payment transactions with search, status filtering, and summary stats.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->integer('per_page', 15), 100));
        $status = trim((string) $request->query('status', 'all'));
        $search = trim((string) $request->query('search', ''));

        $query = Payment::query()
            ->with(['order:id,order_number,user_id,status,currency', 'order.user:id,name,email,phone'])
            ->latest();

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('tx_ref', 'like', "%{$search}%")
                    ->orWhere('chapa_reference', 'like', "%{$search}%")
                    ->orWhere('channel', 'like', "%{$search}%")
                    ->orWhereHas('order', function ($orderQuery) use ($search) {
                        $orderQuery->where('order_number', 'like', "%{$search}%")
                            ->orWhereHas('user', function ($userQuery) use ($search) {
                                $userQuery->where('name', 'like', "%{$search}%")
                                    ->orWhere('email', 'like', "%{$search}%");
                            });
                    });
            });
        }

        $payments = $query->paginate($perPage);

        return response()->json(array_merge(
            $payments->toArray(),
            [
                'summary' => [
                    'total_volume' => (float) Payment::where('status', 'success')->sum('amount'),
                    'successful_count' => Payment::where('status', 'success')->count(),
                    'initiated_count' => Payment::where('status', 'initiated')->count(),
                    'failed_count' => Payment::where('status', 'failed')->count(),
                    'chapa_configured' => filled(config('services.chapa.secret_key')),
                ],
            ]
        ));
    }
}
