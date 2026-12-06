<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PasswordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    /**
     * Handle an incoming authentication request.
     *
     * @throws ValidationException
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string'], // Sent by mobile apps (e.g. Flutter)
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials do not match our records.'],
            ]);
        }

        // Mobile Handshake: Issue PlainText Token
        if ($request->filled('device_name')) {
            $token = $user->createToken((string) $request->input('device_name'))->plainTextToken;

            return response()->json([
                'data' => $user,
                'user' => $user,
                'token' => $token,
                'token_type' => 'Bearer',
            ]);
        }

        // Web Handshake: Stateful Session Login
        Auth::login($user, $request->boolean('remember'));

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return response()->json([
            'data' => $user,
            'user' => $user,
            'message' => 'Authenticated successfully.',
        ]);
    }

    /**
     * Destroy an authenticated session or revoke Sanctum token.
     */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        } else {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    /**
     * Get the authenticated user.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return response()->json(array_merge($user->toArray(), ['data' => $user]));
    }

    /**
     * Handle an incoming registration request.
     */
    public function register(Request $request): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'phone' => [
                'required',
                'string',
                'max:30',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $raw = trim((string) $value);
                    if (! preg_match('/^[0-9+\-\s()]+$/', $raw)) {
                        $fail('Phone number may only contain digits, spaces, +, -, and parentheses.');

                        return;
                    }

                    $normalized = preg_replace('/[\s\-()]+/', '', $raw) ?? '';
                    if (preg_match('/^0[79]\d{8}$/', $normalized)) {
                        $normalized = '+251'.substr($normalized, 1);
                    }

                    if (! preg_match('/^\+[1-9]/', $normalized)) {
                        $fail('Enter an Ethiopian number (e.g. 0911121314) or include a country code (e.g. +251 911 121 314).');

                        return;
                    }

                    if (! preg_match('/^\+[1-9]\d{7,14}$/', $normalized)) {
                        $fail('Enter a valid Ethiopian number (e.g. 0911121314) or international number (8-15 digits).');
                    }
                },
            ],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'device_name' => ['nullable', 'string'],
        ], [
            'phone.required' => 'Phone number is required.',
        ]);

        $normalizedPhone = preg_replace('/[\s\-()]+/', '', trim((string) $request->phone)) ?? '';
        if (preg_match('/^0[79]\d{8}$/', $normalizedPhone)) {
            $normalizedPhone = '+251'.substr($normalizedPhone, 1);
        }

        $user = User::create([
            'name' => trim((string) $request->name),
            'email' => trim((string) $request->email),
            'phone' => $normalizedPhone,
            'password' => Hash::make($request->password),
        ]);

        // Mobile Handshake: Issue PlainText Token
        if ($request->filled('device_name')) {
            $token = $user->createToken((string) $request->input('device_name'))->plainTextToken;

            return response()->json([
                'data' => $user,
                'token' => $token,
                'token_type' => 'Bearer',
            ]);
        }

        // Web Handshake: Stateful Session Login
        Auth::login($user);

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return response()->json([
            'data' => $user,
            'message' => 'Registered successfully.',
        ], 201);
    }

    /**
     * Update the authenticated user's password.
     */
    public function updatePassword(Request $request, PasswordService $passwordService): JsonResponse
    {
        return $passwordService->updateForRequest($request);
    }
}
