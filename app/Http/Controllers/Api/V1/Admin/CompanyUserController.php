<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCompanyUserRequest;
use App\Http\Requests\Admin\UpdateCompanyUserRoleRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\CompanyUserService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class CompanyUserController extends Controller
{
    public function __construct(
        private readonly CompanyUserService $companyUserService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageUsers', $company);

        return UserResource::collection($this->companyUserService->listMembers($company));
    }

    public function store(StoreCompanyUserRequest $request): JsonResponse
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageUsers', $company);

        $member = $this->companyUserService->addMember($company, $request->user(), $request->validated());

        return (new UserResource($member))
            ->response()
            ->setStatusCode(201);
    }

    public function updateRole(UpdateCompanyUserRoleRequest $request, User $user): UserResource
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageUsers', $company);

        $member = $this->companyUserService->updateRole(
            $company,
            $user,
            $request->user(),
            UserRole::from($request->validated('role')),
        );

        return new UserResource($member);
    }
}
