<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterCompanyRequest;
use App\Http\Resources\CompanyResource;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;

class CompanyRegistrationController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function __invoke(RegisterCompanyRequest $request): JsonResponse
    {
        $result = $this->authService->registerCompany($request->validated());

        return response()->json([
            'token' => $result['token'],
            'user' => new UserResource($result['user']),
            'active_company' => new CompanyResource($result['company']),
            'active_role' => $result['role'],
        ], 201);
    }
}
