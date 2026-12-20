<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterCustomerRequest;
use App\Http\Resources\CompanyResource;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function registerCustomer(RegisterCustomerRequest $request): JsonResponse
    {
        $result = $this->authService->registerCustomer($request->validated());

        return response()->json([
            'token' => $result['token'],
            'user' => new UserResource($result['user']),
            'active_company' => new CompanyResource($result['company']),
            'active_role' => $result['role'],
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->login($request->validated());

        return response()->json([
            'token' => $result['token'],
            'user' => new UserResource($result['user']),
            'active_company' => $result['company'] ? new CompanyResource($result['company']) : null,
            'active_role' => $result['role'],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('companies');
        $headerCompanyId = $request->header('X-Company-Id');
        $activeCompany = $headerCompanyId
            ? $user->companies->firstWhere('id', (int) $headerCompanyId)
            : $user->companies->first();

        return response()->json([
            'user' => new UserResource($user),
            'active_company' => $activeCompany ? new CompanyResource($activeCompany) : null,
            'active_role' => $activeCompany ? $user->roleInCompany($activeCompany)?->value : null,
        ]);
    }
}
