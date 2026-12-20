<?php

namespace App\Services\Billing;

use App\Contracts\CustomerBillingProvider;
use App\Models\Company;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\CustomerSubscription;
use App\Models\User;

class LocalDemoBillingProvider implements CustomerBillingProvider
{
    public function getCustomerSummary(Company $company, User $customer): array
    {
        return [
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'company_name' => $company->name,
            'active_subscriptions_count' => CustomerSubscription::forCompany($company)
                ->where('customer_id', $customer->id)
                ->where('status', 'active')
                ->count(),
            'open_invoices_count' => CustomerInvoice::forCompany($company)
                ->where('customer_id', $customer->id)
                ->whereIn('status', ['unpaid', 'overdue'])
                ->count(),
        ];
    }

    public function getInvoiceStatus(Company $company, User $customer, ?string $invoiceNumber = null): ?array
    {
        $query = CustomerInvoice::forCompany($company)
            ->where('customer_id', $customer->id)
            ->with(['payments', 'subscription']);

        if ($invoiceNumber !== null && trim($invoiceNumber) !== '') {
            $normalized = ltrim(trim($invoiceNumber), '#');
            $query->where('invoice_number', $normalized);
        } else {
            $query->latest('issued_at');
        }

        $invoice = $query->first();

        if (! $invoice) {
            return null;
        }

        return [
            'invoice_number' => $invoice->invoice_number,
            'status' => $invoice->status,
            'amount' => number_format($invoice->amount_cents / 100, 2).' '.$invoice->currency,
            'issued_at' => $invoice->issued_at?->toDateString(),
            'due_at' => $invoice->due_at?->toDateString(),
            'paid_at' => $invoice->paid_at?->toISOString(),
            'subscription_reference' => $invoice->subscription?->reference,
            'linked_payments' => $invoice->payments->map(fn (CustomerPayment $p) => [
                'transaction_reference' => $p->transaction_reference,
                'status' => $p->status,
                'amount' => number_format($p->amount_cents / 100, 2).' '.$p->currency,
                'provider' => $p->provider,
                'paid_at' => $p->paid_at?->toISOString(),
            ])->all(),
        ];
    }

    public function getPaymentHistory(Company $company, User $customer, int $limit = 5): array
    {
        return CustomerPayment::forCompany($company)
            ->where('customer_id', $customer->id)
            ->with('invoice')
            ->latest('paid_at')
            ->limit(max(1, min($limit, 10)))
            ->get()
            ->map(fn (CustomerPayment $p) => [
                'transaction_reference' => $p->transaction_reference,
                'status' => $p->status,
                'amount' => number_format($p->amount_cents / 100, 2).' '.$p->currency,
                'provider' => $p->provider,
                'invoice_number' => $p->invoice?->invoice_number,
                'invoice_status' => $p->invoice?->status,
                'paid_at' => $p->paid_at?->toISOString(),
            ])
            ->all();
    }

    public function getSubscriptionDetails(Company $company, User $customer): array
    {
        return CustomerSubscription::forCompany($company)
            ->where('customer_id', $customer->id)
            ->latest()
            ->get()
            ->map(fn (CustomerSubscription $s) => [
                'reference' => $s->reference,
                'plan_name' => $s->plan_name,
                'status' => $s->status,
                'amount' => number_format($s->amount_cents / 100, 2).' '.$s->currency,
                'renews_at' => $s->renews_at?->toDateString(),
            ])
            ->all();
    }
}
