<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\HomepageVideoService;
use Illuminate\Http\JsonResponse;

class HomepageVideoController extends Controller
{
    public function __construct(
        protected HomepageVideoService $homepageVideoService
    ) {}

    /**
     * Return active homepage video slots for the public storefront.
     */
    public function index(): JsonResponse
    {
        $slots = $this->homepageVideoService->getAll();

        return response()->json([
            'data' => $slots,
            'map' => $slots->keyBy('key'),
        ]);
    }
}
