<?php

namespace Tests\Unit\Services;

use App\Enums\TicketPriority;
use App\Models\TicketAiAnalysis;
use App\Services\EscalationPolicyEngine;
use PHPUnit\Framework\TestCase;

class EscalationPolicyEngineTest extends TestCase
{
    public function test_escalates_when_billing_discrepancy_is_detected(): void
    {
        $engine = new EscalationPolicyEngine;
        $analysis = new TicketAiAnalysis([
            'intent' => 'payment_status_mismatch',
            'suggested_priority' => TicketPriority::Medium,
            'confidence' => 0.95,
            'needs_human_review' => false,
        ]);

        $decision = $engine->evaluate($analysis, [
            'discrepancy_detected' => true,
            'discrepancy_type' => 'payment_invoice_sync_mismatch',
        ]);

        $this->assertTrue($decision['should_escalate']);
        $this->assertStringContainsString('payment_invoice_sync_mismatch', (string) $decision['reason']);
    }

    public function test_escalates_on_low_confidence_or_sensitive_intent(): void
    {
        $engine = new EscalationPolicyEngine;

        $lowConfidence = new TicketAiAnalysis([
            'intent' => 'general_question',
            'suggested_priority' => TicketPriority::Low,
            'confidence' => 0.55,
            'needs_human_review' => false,
        ]);
        $this->assertTrue($engine->evaluate($lowConfidence)['should_escalate']);

        $refund = new TicketAiAnalysis([
            'intent' => 'refund_request',
            'suggested_priority' => TicketPriority::Medium,
            'confidence' => 0.96,
            'needs_human_review' => false,
        ]);
        $this->assertTrue($engine->evaluate($refund)['should_escalate']);
    }

    public function test_does_not_escalate_high_confidence_routine_question(): void
    {
        $engine = new EscalationPolicyEngine;
        $routine = new TicketAiAnalysis([
            'intent' => 'general_product_question',
            'suggested_priority' => TicketPriority::Low,
            'confidence' => 0.94,
            'needs_human_review' => false,
        ]);

        $decision = $engine->evaluate($routine, ['discrepancy_detected' => false]);

        $this->assertFalse($decision['should_escalate']);
    }
}
