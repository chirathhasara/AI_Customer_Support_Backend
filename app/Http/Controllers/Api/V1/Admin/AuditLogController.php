<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $company = $this->tenantContext->company();
        Gate::authorize('viewAuditLogs', $company);

        $logs = AuditLog::forCompany($company)
            ->with('actor')
            ->latest('created_at')
            ->paginate((int) $request->integer('per_page', 25));

        return AuditLogResource::collection($logs);
    }
}
