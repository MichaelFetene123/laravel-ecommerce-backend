<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class PasswordService
{
    /**
     * Validate current password and update the authenticated user's password.
     */
    public function updateForRequest(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        // Revoke any older Sanctum personal access tokens while preserving the active session/token.
        $currentToken = $user->currentAccessToken();
        $user->tokens()
            ->when(
                $currentToken instanceof PersonalAccessToken,
                fn ($query) => $query->where('id', '!=', $currentToken->id)
            )
            ->delete();

        if ($request->hasSession()) {
            $request->session()->put('password_hash_web', $user->getAuthPassword());
            $request->session()->regenerate();
        }

        return response()->json([
            'message' => 'Password updated successfully.',
        ]);
    }
}
