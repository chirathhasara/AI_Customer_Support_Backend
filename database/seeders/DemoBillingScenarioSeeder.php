<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\CustomerSubscription;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoBillingScenarioSeeder extends Seeder
{
    public function run(): void
    {
        $acme = Company::where('slug', 'acme-erp')->first();
        $alex = User::where('email', 'customer@acme.test')->first();

        if (! $acme || ! $alex) {
            return;
        }

        $subscription = CustomerSubscription::firstOrCreate(
            ['company_id' => $acme->id, 'reference' => 'SUB-2026-01'],
            [
                'customer_id' => $alex->id,
                'plan_name' => 'Professional Monthly',
                'status' => 'active',
                'amount_cents' => 9900,
                'currency' => 'USD',
                'renews_at' => now()->addDays(29),
            ],
        );

        // Signature scenario: Invoice INV-1025 shows UNPAID even though payment PAY-9001 SUCCEEDED
        $invoiceUnpaid = CustomerInvoice::firstOrCreate(
            ['company_id' => $acme->id, 'invoice_number' => 'INV-1025'],
            [
                'customer_id' => $alex->id,
                'subscription_id' => $subscription->id,
                'status' => 'unpaid',
                'amount_cents' => 9900,
                'currency' => 'USD',
                'issued_at' => now()->subDays(2),
                'due_at' => now()->addDays(5),
                'paid_at' => null,
            ],
        );

        CustomerPayment::firstOrCreate(
            ['company_id' => $acme->id, 'transaction_reference' => 'PAY-9001'],
            [
                'customer_id' => $alex->id,
                'invoice_id' => $invoiceUnpaid->id,
                'status' => 'succeeded',
                'amount_cents' => 9900,
                'currency' => 'USD',
                'provider' => 'stripe_sandbox',
                'paid_at' => now()->subHours(4),
            ],
        );

        // Previous month paid invoice for realistic history
        $invoicePaid = CustomerInvoice::firstOrCreate(
            ['company_id' => $acme->id, 'invoice_number' => 'INV-1012'],
            [
                'customer_id' => $alex->id,
                'subscription_id' => $subscription->id,
                'status' => 'paid',
                'amount_cents' => 9900,
                'currency' => 'USD',
                'issued_at' => now()->subMonth(),
                'due_at' => now()->subMonth()->addDays(7),
                'paid_at' => now()->subMonth()->addHours(2),
            ],
        );

        CustomerPayment::firstOrCreate(
            ['company_id' => $acme->id, 'transaction_reference' => 'PAY-8840'],
            [
                'customer_id' => $alex->id,
                'invoice_id' => $invoicePaid->id,
                'status' => 'succeeded',
                'amount_cents' => 9900,
                'currency' => 'USD',
                'provider' => 'stripe_sandbox',
                'paid_at' => now()->subMonth()->addHours(2),
            ],
        );
    }
}
