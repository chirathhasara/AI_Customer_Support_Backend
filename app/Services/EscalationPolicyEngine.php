<?php

namespace App\Services;

use App\Enums\TicketPriority;
use App\Models\TicketAiAnalysis;

class EscalationPolicyEngine
{
    private const SENSITIVE_INTENT_KEYWORDS = [
        'refund',
        'security',
        'breach',
        'unauthorized',
        'fraud',
        'chargeback',
        'cancel_subscription',
        'delete_account',
    ];

    /**
     * Deterministically decide whether a ticket must be escalated to human staff.
     *
     * @param  array<string, mixed>|null  $investigationFindings
     * @return array{should_escalate: bool, reason: ?string, details: ?string}
     */
    public function evaluate(
        TicketAiAnalysis $analysis,
        ?array $investigationFindings = null,
        float $confidenceThreshold = 0.70,
    ): array {
        $reasons = [];

        if (! empty($investigationFindings['discrepancy_detected'])) {
            $type = $investigationFindings['discrepancy_type'] ?? 'record_discrepancy';
            $reasons[] = "Billing/record discrepancy detected ({$type}).";
        }

        $intentLower = strtolower($analysis->intent);
        foreach (self::SENSITIVE_INTENT_KEYWORDS as $keyword) {
            if (str_contains($intentLower, $keyword)) {
                $reasons[] = "Sensitive intent requires human approval ({$analysis->intent}).";
                break;
            }
        }

        if ($analysis->confidence !== null && $analysis->confidence < $confidenceThreshold) {
            $pct = (int) round($analysis->confidence * 100);
            $reasons[] = "Low AI classification confidence ({$pct}%).";
        }

        if (
            $analysis->needs_human_review
            && in_array($analysis->suggested_priority, [TicketPriority::High, TicketPriority::Urgent], true)
        ) {
            $reasons[] = $analysis->review_reason
                ?: 'High-priority ticket flagged for human review.';
        }

        if ($reasons === []) {
            return [
                'should_escalate' => false,
                'reason' => null,
                'details' => null,
            ];
        }

        return [
            'should_escalate' => true,
            'reason' => $reasons[0],
            'details' => implode(' ', $reasons),
        ];
    }
}
