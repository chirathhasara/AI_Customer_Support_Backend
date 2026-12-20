<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateCompanySettingsRequest;
use App\Http\Resources\CompanySettingsResource;
use App\Services\CompanySettingsService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CompanySettingsController extends Controller
{
    public function __construct(
        private readonly CompanySettingsService $settingsService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function show(): JsonResponse
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageUsers', $company);

        $settings = $this->settingsService->forCompany($company);

        return response()->json([
            'data' => new CompanySettingsResource($settings),
            'usage' => [
                'monthly_tokens_used' => $this->settingsService->monthlyTokensUsed($company),
                'monthly_ai_token_limit' => $settings->monthly_ai_token_limit,
            ],
        ]);
    }

    public function update(UpdateCompanySettingsRequest $request): JsonResponse
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageUsers', $company);

        $settings = $this->settingsService->update($company, $request->user(), $request->validated());

        return response()->json([
            'data' => new CompanySettingsResource($settings),
            'usage' => [
                'monthly_tokens_used' => $this->settingsService->monthlyTokensUsed($company),
                'monthly_ai_token_limit' => $settings->monthly_ai_token_limit,
            ],
        ]);
    }
}
