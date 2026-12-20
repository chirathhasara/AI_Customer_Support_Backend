<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantContext
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $user->loadMissing('companies');

        $headerCompanyId = $request->header('X-Company-Id');
        $company = null;

        if ($headerCompanyId !== null && $headerCompanyId !== '') {
            if (! ctype_digit((string) $headerCompanyId)) {
                abort(400, 'Invalid X-Company-Id header.');
            }

            $companyId = (int) $headerCompanyId;

            if ($user->is_platform_admin) {
                $company = Company::find($companyId);
            } else {
                $company = $user->companies->firstWhere('id', $companyId);
            }

            if (! $company) {
                abort(403, 'You do not have access to this company.');
            }
        } else {
            $company = $user->companies->first();

            if (! $company) {
                abort(403, 'No active company membership found for this account.');
            }
        }

        if ($company->status !== 'active') {
            abort(403, 'This company account is not active.');
        }

        $role = $user->roleInCompany($company);

        $this->tenantContext->set($company, $role);

        return $next($request);
    }
}
