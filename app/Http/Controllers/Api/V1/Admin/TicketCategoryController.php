<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreTicketCategoryRequest;
use App\Http\Requests\Admin\UpdateTicketCategoryRequest;
use App\Http\Resources\TicketCategoryResource;
use App\Models\TicketCategory;
use App\Services\TenantContext;
use App\Services\TicketCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class TicketCategoryController extends Controller
{
    public function __construct(
        private readonly TicketCategoryService $categoryService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $onlyActive = $request->boolean('active_only', false);
        $categories = $this->categoryService->list($this->tenantContext->company(), $onlyActive);

        return TicketCategoryResource::collection($categories);
    }

    public function store(StoreTicketCategoryRequest $request): JsonResponse
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageCategories', $company);

        $category = $this->categoryService->create($company, $request->user(), $request->validated());

        return (new TicketCategoryResource($category))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateTicketCategoryRequest $request, TicketCategory $category): TicketCategoryResource
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageCategories', $company);

        if ($category->company_id !== $company->id) {
            abort(404);
        }

        $category = $this->categoryService->update($company, $category, $request->user(), $request->validated());

        return new TicketCategoryResource($category);
    }

    public function destroy(Request $request, TicketCategory $category): JsonResponse
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageCategories', $company);

        if ($category->company_id !== $company->id) {
            abort(404);
        }

        $this->categoryService->delete($company, $category, $request->user());

        return response()->json(['message' => 'Category deleted.']);
    }
}
