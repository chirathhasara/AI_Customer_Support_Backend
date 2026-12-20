<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreWebhookRequest;
use App\Http\Requests\Admin\UpdateWebhookRequest;
use App\Http\Resources\CompanyWebhookResource;
use App\Http\Resources\WebhookDeliveryResource;
use App\Models\CompanyWebhook;
use App\Services\TenantContext;
use App\Services\WebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class WebhookController extends Controller
{
    public function __construct(
        private readonly WebhookService $webhookService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageUsers', $company);

        return CompanyWebhookResource::collection($this->webhookService->list($company));
    }

    public function store(StoreWebhookRequest $request): JsonResponse
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageUsers', $company);

        $webhook = $this->webhookService->create($company, $request->user(), $request->validated());

        return (new CompanyWebhookResource($webhook))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateWebhookRequest $request, CompanyWebhook $webhook): CompanyWebhookResource
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageUsers', $company);

        $updated = $this->webhookService->update($company, $webhook, $request->user(), $request->validated());

        return new CompanyWebhookResource($updated);
    }

    public function destroy(Request $request, CompanyWebhook $webhook): JsonResponse
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageUsers', $company);

        $this->webhookService->delete($company, $webhook, $request->user());

        return response()->json(['message' => 'Webhook deleted.']);
    }

    public function deliveries(CompanyWebhook $webhook): AnonymousResourceCollection
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageUsers', $company);

        if ($webhook->company_id !== $company->id) {
            abort(404);
        }

        return WebhookDeliveryResource::collection(
            $webhook->deliveries()->limit(20)->get(),
        );
    }

    public function test(Request $request, CompanyWebhook $webhook): JsonResponse
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageUsers', $company);

        $delivery = $this->webhookService->sendTest($company, $webhook, $request->user());

        return response()->json([
            'data' => new WebhookDeliveryResource($delivery),
        ]);
    }
}
