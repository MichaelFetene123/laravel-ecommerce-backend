<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\HomepageImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class AdminHomepageImageController extends Controller
{
    public function __construct(
        protected HomepageImageService $homepageImageService
    ) {}

    /**
     * List all managed homepage image slots grouped cleanly by order.
     */
    public function index(): JsonResponse
    {
        $slots = $this->homepageImageService->getAll();

        return response()->json([
            'data' => $slots,
            'map' => $slots->keyBy('key'),
        ]);
    }

    /**
     * Upload or replace the image and/or overlay text for a homepage slot.
     */
    public function update(Request $request, string $key): JsonResponse
    {
        $validated = $request->validate([
            'image' => [
                'nullable',
                'file',
                'image',
                'mimes:jpeg,png,jpg,webp,gif,svg',
                'max:5120',
                'required_without_all:staged_path,alt_text,eyebrow,title,subtitle,primary_cta_label,secondary_cta_label',
            ],
            'staged_path' => [
                'nullable',
                'string',
                'regex:#^uploads/(homepage|videos|products)/[a-zA-Z0-9_.-]+$#',
            ],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'eyebrow' => ['nullable', 'string', 'max:120'],
            'title' => ['nullable', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:1000'],
            'primary_cta_label' => ['nullable', 'string', 'max:100'],
            'secondary_cta_label' => ['nullable', 'string', 'max:100'],
        ]);

        $slot = $this->homepageImageService->updateSlot(
            key: $key,
            file: $request->file('image'),
            attributes: Arr::except($validated, ['image'])
        );

        return response()->json([
            'message' => 'Homepage content updated successfully.',
            'data' => $slot,
        ]);
    }

    /**
     * Reset a homepage slot back to its curated default image and copy.
     */
    public function reset(string $key): JsonResponse
    {
        $slot = $this->homepageImageService->resetSlot($key);

        return response()->json([
            'message' => 'Homepage slot reset to default successfully.',
            'data' => $slot,
        ]);
    }
}
