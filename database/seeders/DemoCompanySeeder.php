<?php

namespace Database\Seeders;

use App\Enums\MessageSenderType;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoCompanySeeder extends Seeder
{
    public function run(): void
    {
        $this->seedCompany(
            name: 'Acme Cloud ERP',
            slug: 'acme-erp',
            domain: 'acme.test',
        );

        $this->seedCompany(
            name: 'Beta Billing SaaS',
            slug: 'beta-billing',
            domain: 'beta.test',
        );
    }

    private function seedCompany(string $name, string $slug, string $domain): void
    {
        $company = Company::firstOrCreate(
            ['slug' => $slug],
            ['name' => $name, 'status' => 'active'],
        );

        $admin = User::firstOrCreate(
            ['email' => "admin@{$domain}"],
            ['name' => "{$name} Admin", 'password' => 'password'],
        );
        $manager = User::firstOrCreate(
            ['email' => "manager@{$domain}"],
            ['name' => "{$name} Manager", 'password' => 'password'],
        );
        $agent = User::firstOrCreate(
            ['email' => "agent@{$domain}"],
            ['name' => "{$name} Support Agent", 'password' => 'password'],
        );
        $customer1 = User::firstOrCreate(
            ['email' => "customer@{$domain}"],
            ['name' => 'Alex Rivera', 'password' => 'password'],
        );
        $customer2 = User::firstOrCreate(
            ['email' => "customer2@{$domain}"],
            ['name' => 'Priya Nair', 'password' => 'password'],
        );

        $company->users()->syncWithoutDetaching([
            $admin->id => ['role' => UserRole::CompanyAdmin->value],
            $manager->id => ['role' => UserRole::SupportManager->value],
            $agent->id => ['role' => UserRole::SupportAgent->value],
            $customer1->id => ['role' => UserRole::Customer->value],
            $customer2->id => ['role' => UserRole::Customer->value],
        ]);

        $categoryNames = [
            'Payment & Billing' => 'Payment processing, charges, and reconciliation issues',
            'Invoice Issue' => 'Unpaid invoices, PDF receipts, and tax details',
            'Authentication' => 'Login, SSO, MFA, and password reset issues',
            'Subscription' => 'Plan upgrades, renewals, and seat changes',
            'Technical Issue' => 'Application errors, integrations, and API issues',
            'General Question' => 'Product usage and feature guidance',
        ];

        $categories = [];
        foreach ($categoryNames as $catName => $description) {
            $categories[$catName] = TicketCategory::firstOrCreate(
                ['company_id' => $company->id, 'name' => $catName],
                ['description' => $description, 'is_active' => true],
            );
        }

        if ($company->tickets()->exists()) {
            return;
        }

        $ticket1 = Ticket::create([
            'company_id' => $company->id,
            'ticket_number' => 'TCK-0001',
            'customer_id' => $customer1->id,
            'assigned_to' => $agent->id,
            'category_id' => $categories['Payment & Billing']->id,
            'subject' => 'Subscription payment succeeded but invoice still shows unpaid',
            'description' => 'I paid for my monthly subscription this morning and received a card charge alert, but invoice #INV-1025 still shows as Unpaid in my billing tab.',
            'priority' => TicketPriority::High,
            'status' => TicketStatus::InProgress,
        ]);

        TicketMessage::create([
            'company_id' => $company->id,
            'ticket_id' => $ticket1->id,
            'sender_id' => $customer1->id,
            'sender_type' => MessageSenderType::Customer,
            'body' => $ticket1->description,
            'is_internal' => false,
        ]);

        TicketMessage::create([
            'company_id' => $company->id,
            'ticket_id' => $ticket1->id,
            'sender_id' => $agent->id,
            'sender_type' => MessageSenderType::SupportAgent,
            'body' => 'Checked webhook logs — looks like a delayed payment reconciliation event. Verifying with billing.',
            'is_internal' => true,
        ]);

        TicketMessage::create([
            'company_id' => $company->id,
            'ticket_id' => $ticket1->id,
            'sender_id' => $agent->id,
            'sender_type' => MessageSenderType::SupportAgent,
            'body' => 'Thanks for reaching out! We can see your payment went through and are investigating why invoice #INV-1025 has not synced yet. We will update you shortly.',
            'is_internal' => false,
        ]);

        $ticket2 = Ticket::create([
            'company_id' => $company->id,
            'ticket_number' => 'TCK-0002',
            'customer_id' => $customer2->id,
            'assigned_to' => null,
            'category_id' => $categories['Authentication']->id,
            'subject' => 'Unable to enable 2FA authenticator app',
            'description' => 'When scanning the QR code on the security settings page, the 6-digit verification code always returns invalid.',
            'priority' => TicketPriority::Medium,
            'status' => TicketStatus::Open,
        ]);

        TicketMessage::create([
            'company_id' => $company->id,
            'ticket_id' => $ticket2->id,
            'sender_id' => $customer2->id,
            'sender_type' => MessageSenderType::Customer,
            'body' => $ticket2->description,
            'is_internal' => false,
        ]);

        $ticket3 = Ticket::create([
            'company_id' => $company->id,
            'ticket_number' => 'TCK-0003',
            'customer_id' => $customer1->id,
            'assigned_to' => $agent->id,
            'category_id' => $categories['Invoice Issue']->id,
            'subject' => 'Need VAT number added to last month invoice PDF',
            'description' => 'Could you please regenerate last month invoice with our updated VAT registration number?',
            'priority' => TicketPriority::Low,
            'status' => TicketStatus::Resolved,
            'resolved_at' => now()->subDay(),
        ]);

        TicketMessage::create([
            'company_id' => $company->id,
            'ticket_id' => $ticket3->id,
            'sender_id' => $customer1->id,
            'sender_type' => MessageSenderType::Customer,
            'body' => $ticket3->description,
            'is_internal' => false,
        ]);

        TicketMessage::create([
            'company_id' => $company->id,
            'ticket_id' => $ticket3->id,
            'sender_id' => $agent->id,
            'sender_type' => MessageSenderType::SupportAgent,
            'body' => 'Your VAT number has been added to your billing profile and the updated invoice PDF is now available in your Billing History.',
            'is_internal' => false,
        ]);
    }
}
