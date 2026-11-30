<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\HomepageImageService;
use Illuminate\Http\JsonResponse;

class HomepageImageController extends Controller
{
    public function __construct(
        protected HomepageImageService $homepageImageService
    ) {}

    /**
     * Return active hero banner and department images for the public storefront.
     */
    public function index(): JsonResponse
    {
        $slots = $this->homepageImageService->getAll();

        return response()->json([
            'data' => $slots,
            'map' => $slots->keyBy('key'),
        ]);
    }
}
