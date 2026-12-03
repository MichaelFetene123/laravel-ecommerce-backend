<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ShippingInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminShippingInfoController extends Controller
{
    /**
     * List all shipping information entries for admin management.
     */
    public function index(): JsonResponse
    {
        $items = ShippingInfo::query()
            ->ordered()
            ->get();

        return response()->json([
            'data' => $items,
        ]);
    }

    /**
     * Create a new shipping information entry.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:2000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $nextOrder = $validated['sort_order']
            ?? ((int) ShippingInfo::query()->max('sort_order') + 1);

        $item = ShippingInfo::create([
            'title' => trim($validated['title']),
            'description' => trim($validated['description']),
            'sort_order' => $nextOrder,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'message' => 'Shipping information created successfully.',
            'data' => $item,
        ], 201);
    }

    /**
     * Update an existing shipping information entry.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $item = ShippingInfo::findOrFail($id);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:2000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $item->update([
            'title' => trim($validated['title']),
            'description' => trim($validated['description']),
            'sort_order' => $validated['sort_order'] ?? $item->sort_order,
            'is_active' => $validated['is_active'] ?? $item->is_active,
        ]);

        return response()->json([
            'message' => 'Shipping information updated successfully.',
            'data' => $item->fresh(),
        ]);
    }

    /**
     * Delete a shipping information entry.
     */
    public function destroy(int $id): JsonResponse
    {
        $item = ShippingInfo::findOrFail($id);
        $item->delete();

        return response()->json([
            'message' => 'Shipping information deleted successfully.',
        ]);
    }
}
