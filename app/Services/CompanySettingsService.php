<?php

namespace App\Services;

use App\Models\AgentExecution;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class CompanySettingsService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function forCompany(Company $company): CompanySetting
    {
        return CompanySetting::firstOrCreate(
            ['company_id' => $company->id],
            [
                'auto_analyze_tickets' => (bool) config('ai.auto_analyze_on_create', true),
                'auto_send_safe_replies' => false,
                'auto_send_min_confidence' => 0.85,
                'auto_send_require_citation' => true,
                'default_ai_model' => (string) config('ai.default_model', 'gemini-3.5-flash'),
                'escalation_confidence_threshold' => 0.70,
                'email_notifications_enabled' => true,
                'monthly_ai_token_limit' => null,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Company $company, User $actor, array $data): CompanySetting
    {
        $settings = $this->forCompany($company);
        $settings->update($data);

        $this->auditLogger->log($company, $actor, 'company.settings_updated', $settings, $data);

        return $settings->fresh();
    }

    public function monthlyTokensUsed(Company $company): int
    {
        $totals = AgentExecution::forCompany($company)
            ->where('created_at', '>=', now()->startOfMonth())
            ->selectRaw('COALESCE(SUM(input_tokens), 0) as input_sum, COALESCE(SUM(output_tokens), 0) as output_sum')
            ->first();

        return (int) (($totals->input_sum ?? 0) + ($totals->output_sum ?? 0));
    }

    public function ensureWithinTokenBudget(Company $company): void
    {
        $settings = $this->forCompany($company);

        if ($settings->monthly_ai_token_limit === null) {
            return;
        }

        $used = $this->monthlyTokensUsed($company);

        if ($used >= $settings->monthly_ai_token_limit) {
            throw new TooManyRequestsHttpException(
                null,
                "Monthly AI token budget ({$settings->monthly_ai_token_limit} tokens) has been reached for this company.",
            );
        }
    }
}
