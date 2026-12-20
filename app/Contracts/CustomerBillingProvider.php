<?php

namespace App\Contracts;

use App\Models\Company;
use App\Models\User;

interface CustomerBillingProvider
{
    /**
     * @return array<string, mixed>
     */
    public function getCustomerSummary(Company $company, User $customer): array;

    /**
     * @return array<string, mixed>|null
     */
    public function getInvoiceStatus(Company $company, User $customer, ?string $invoiceNumber = null): ?array;

    /**
     * @return list<array<string, mixed>>
     */
    public function getPaymentHistory(Company $company, User $customer, int $limit = 5): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function getSubscriptionDetails(Company $company, User $customer): array;
}
