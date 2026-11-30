<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\PasswordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAccountController extends Controller
{
    public function __construct(protected PasswordService $passwordService) {}

    /**
     * Update the authenticated administrator's password.
     */
    public function updatePassword(Request $request): JsonResponse
    {
        return $this->passwordService->updateForRequest($request);
    }
}
