<?php

namespace App\Services;

use App\Enums\AiDraftStatus;
use App\Enums\TicketStatus;
use App\Enums\WorkflowStatus;
use App\Models\AgentExecution;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\TicketAiDraft;
use App\Models\TicketFeedback;
use App\Models\WorkflowRun;
use Illuminate\Support\Carbon;

class AnalyticsService
{
    public function __construct(
        private readonly CompanySettingsService $settingsService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(Company $company, string $range = '30d'): array
    {
        $since = $this->resolveSince($range);

        $ticketsQuery = Ticket::forCompany($company)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since));

        $tickets = (clone $ticketsQuery)->with('category')->get();
        $totalTickets = $tickets->count();
        $resolvedTickets = $tickets->filter(
            fn (Ticket $t) => in_array($t->status, [TicketStatus::Resolved, TicketStatus::Closed], true),
        );
        $openTickets = $totalTickets - $resolvedTickets->count();

        $resolutionHours = $resolvedTickets
            ->filter(fn (Ticket $t) => $t->resolved_at !== null && $t->created_at !== null)
            ->map(fn (Ticket $t) => $t->created_at->diffInMinutes($t->resolved_at) / 60);

        $avgResolutionHours = $resolutionHours->isNotEmpty()
            ? round($resolutionHours->avg(), 1)
            : null;

        $feedbackQuery = TicketFeedback::forCompany($company)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since));
        $feedbackCount = (clone $feedbackQuery)->count();
        $avgCsat = $feedbackCount > 0 ? round((float) (clone $feedbackQuery)->avg('rating'), 2) : null;

        $byStatus = $tickets->groupBy(fn (Ticket $t) => $t->status->value)
            ->map->count()
            ->all();
        $byPriority = $tickets->groupBy(fn (Ticket $t) => $t->priority->value)
            ->map->count()
            ->all();
        $byCategory = $tickets->groupBy(fn (Ticket $t) => $t->category?->name ?? 'Uncategorized')
            ->map->count()
            ->all();

        // AI & Multi-Agent KPIs
        $runsQuery = WorkflowRun::forCompany($company)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since));
        $totalRuns = (clone $runsQuery)->count();
        $escalatedRuns = (clone $runsQuery)->where('status', WorkflowStatus::Escalated->value)->count();
        $escalationRate = $totalRuns > 0 ? round(($escalatedRuns / $totalRuns) * 100, 1) : 0.0;

        $draftsQuery = TicketAiDraft::forCompany($company)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since));
        $draftsApproved = (clone $draftsQuery)->where('status', AiDraftStatus::Approved->value)->count();
        $draftsAutoSent = (clone $draftsQuery)->where('status', AiDraftStatus::AutoSent->value)->count();
        $draftsRejected = (clone $draftsQuery)->where('status', AiDraftStatus::Rejected->value)->count();
        $reviewedDrafts = $draftsApproved + $draftsAutoSent + $draftsRejected;
        $draftAcceptanceRate = $reviewedDrafts > 0
            ? round((($draftsApproved + $draftsAutoSent) / $reviewedDrafts) * 100, 1)
            : null;

        $execs = AgentExecution::forCompany($company)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->get();

        $totalInputTokens = (int) $execs->sum('input_tokens');
        $totalOutputTokens = (int) $execs->sum('output_tokens');
        $avgDurationMs = $execs->whereNotNull('duration_ms')->isNotEmpty()
            ? (int) round((float) $execs->whereNotNull('duration_ms')->avg('duration_ms'))
            : null;

        $byAgent = $execs->groupBy('agent_name')
            ->map(function ($group, $agentName) {
                return [
                    'agent_name' => $agentName,
                    'runs' => $group->count(),
                    'input_tokens' => (int) $group->sum('input_tokens'),
                    'output_tokens' => (int) $group->sum('output_tokens'),
                    'avg_duration_ms' => (int) round((float) ($group->whereNotNull('duration_ms')->avg('duration_ms') ?? 0)),
                ];
            })
            ->values()
            ->all();

        $settings = $this->settingsService->forCompany($company);

        return [
            'range' => $range,
            'support' => [
                'total_tickets' => $totalTickets,
                'open_tickets' => $openTickets,
                'resolved_tickets' => $resolvedTickets->count(),
                'avg_resolution_hours' => $avgResolutionHours,
                'avg_csat_rating' => $avgCsat,
                'feedback_count' => $feedbackCount,
                'by_status' => $byStatus,
                'by_priority' => $byPriority,
                'by_category' => $byCategory,
            ],
            'ai' => [
                'total_workflow_runs' => $totalRuns,
                'escalated_runs' => $escalatedRuns,
                'escalation_rate_pct' => $escalationRate,
                'drafts_approved' => $draftsApproved,
                'drafts_auto_sent' => $draftsAutoSent,
                'drafts_rejected' => $draftsRejected,
                'draft_acceptance_rate_pct' => $draftAcceptanceRate,
                'total_input_tokens' => $totalInputTokens,
                'total_output_tokens' => $totalOutputTokens,
                'monthly_tokens_used' => $this->settingsService->monthlyTokensUsed($company),
                'monthly_token_limit' => $settings->monthly_ai_token_limit,
                'avg_agent_duration_ms' => $avgDurationMs,
                'by_agent' => $byAgent,
            ],
        ];
    }

    private function resolveSince(string $range): ?Carbon
    {
        return match ($range) {
            '7d' => now()->subDays(7),
            '30d' => now()->subDays(30),
            '90d' => now()->subDays(90),
            default => null,
        };
    }
}
