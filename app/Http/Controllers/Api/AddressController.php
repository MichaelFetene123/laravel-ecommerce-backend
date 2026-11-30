<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AddressController extends Controller
{
    /**
     * Display a listing of the authenticated user's addresses.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($user->addresses);
    }

    /**
     * Store a newly created address for the authenticated user.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateAddress($request);

        /** @var User $user */
        $user = $request->user();

        $address = $user->addresses()->create($validated);

        return response()->json($address, 201);
    }

    /**
     * Update an existing address belonging to the authenticated user.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $address = $user->addresses()->findOrFail($id);
        $address->update($this->validateAddress($request));

        return response()->json($address);
    }

    /**
     * Remove an address belonging to the authenticated user when not tied to an order.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $address = $user->addresses()->findOrFail($id);

        if ($address->orders()->exists()) {
            return response()->json([
                'message' => 'This address is linked to an existing order and cannot be deleted. You can update it instead.',
            ], 422);
        }

        $address->delete();

        return response()->json([
            'message' => 'Address deleted successfully.',
        ]);
    }

    /**
     * Shared validation rules for creating and updating customer addresses.
     */
    protected function validateAddress(Request $request): array
    {
        return $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'line1' => ['required', 'string', 'max:255'],
            'line2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'phone2' => ['nullable', 'string', 'max:30'],
        ]);
    }
}
