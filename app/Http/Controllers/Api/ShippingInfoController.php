<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ShippingInfo;
use Illuminate\Http\JsonResponse;

class ShippingInfoController extends Controller
{
    /**
     * List active shipping information entries for the storefront.
     */
    public function index(): JsonResponse
    {
        $items = ShippingInfo::query()
            ->active()
            ->ordered()
            ->get();

        return response()->json([
            'data' => $items,
        ]);
    }
}
