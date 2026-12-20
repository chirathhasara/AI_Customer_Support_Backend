<?php

namespace App\Services;

use App\Enums\MessageSenderType;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Notifications\TicketRepliedNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class TicketMessageService
{
    public function __construct(
        private readonly TicketAttachmentService $attachmentService,
        private readonly CompanySettingsService $settingsService,
        private readonly WebhookService $webhookService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function postCustomerMessage(
        Company $company,
        Ticket $ticket,
        User $customer,
        string $body,
        ?UploadedFile $attachment = null,
    ): TicketMessage {
        return DB::transaction(function () use ($company, $ticket, $customer, $body, $attachment) {
            $message = TicketMessage::create([
                'company_id' => $company->id,
                'ticket_id' => $ticket->id,
                'sender_id' => $customer->id,
                'sender_type' => MessageSenderType::Customer,
                'body' => $body,
                'is_internal' => false,
            ]);

            if ($attachment) {
                $this->attachmentService->store($company, $ticket, $customer, $attachment, $message);
            }

            if (in_array($ticket->status, [TicketStatus::WaitingCustomer, TicketStatus::Resolved], true)) {
                $ticket->update([
                    'status' => TicketStatus::Open,
                    'resolved_at' => null,
                ]);
            }

            $this->auditLogger->log($company, $customer, 'ticket.customer_replied', $ticket, [
                'message_id' => $message->id,
            ]);

            return $message->load(['sender', 'attachments']);
        });
    }

    public function postSupportReply(
        Company $company,
        Ticket $ticket,
        User $staff,
        string $body,
        bool $isInternal = false,
        ?UploadedFile $attachment = null,
    ): TicketMessage {
        return DB::transaction(function () use ($company, $ticket, $staff, $body, $isInternal, $attachment) {
            $message = TicketMessage::create([
                'company_id' => $company->id,
                'ticket_id' => $ticket->id,
                'sender_id' => $staff->id,
                'sender_type' => MessageSenderType::SupportAgent,
                'body' => $body,
                'is_internal' => $isInternal,
            ]);

            if ($attachment) {
                $this->attachmentService->store($company, $ticket, $staff, $attachment, $message);
            }

            if (! $isInternal && in_array($ticket->status, [TicketStatus::Open, TicketStatus::InProgress], true)) {
                $ticket->update(['status' => TicketStatus::WaitingCustomer]);
            }

            $this->auditLogger->log(
                $company,
                $staff,
                $isInternal ? 'ticket.internal_note_added' : 'ticket.support_replied',
                $ticket,
                ['message_id' => $message->id],
            );

            if (! $isInternal) {
                $settings = $this->settingsService->forCompany($company);
                if ($settings->email_notifications_enabled && $ticket->customer) {
                    $ticket->customer->notify(new TicketRepliedNotification($ticket, $message));
                }

                $this->webhookService->dispatchEvent($company, 'ticket.replied', [
                    'ticket_id' => $ticket->id,
                    'ticket_number' => $ticket->ticket_number,
                    'message_id' => $message->id,
                    'sender_name' => $staff->name,
                ]);
            }

            return $message->load(['sender', 'attachments']);
        });
    }

    public function postAiAutoReply(
        Company $company,
        Ticket $ticket,
        string $body,
    ): TicketMessage {
        return DB::transaction(function () use ($company, $ticket, $body) {
            $message = TicketMessage::create([
                'company_id' => $company->id,
                'ticket_id' => $ticket->id,
                'sender_id' => null,
                'sender_type' => MessageSenderType::AiAgent,
                'body' => $body,
                'is_internal' => false,
            ]);

            if (in_array($ticket->status, [TicketStatus::Open, TicketStatus::InProgress], true)) {
                $ticket->update(['status' => TicketStatus::WaitingCustomer]);
            }

            $this->auditLogger->log($company, null, 'ticket.ai_auto_replied', $ticket, [
                'message_id' => $message->id,
            ]);

            $settings = $this->settingsService->forCompany($company);
            if ($settings->email_notifications_enabled && $ticket->customer) {
                $ticket->customer->notify(new TicketRepliedNotification($ticket, $message));
            }

            $this->webhookService->dispatchEvent($company, 'ticket.replied', [
                'ticket_id' => $ticket->id,
                'ticket_number' => $ticket->ticket_number,
                'message_id' => $message->id,
                'sender_name' => 'AI Assistant',
                'auto_sent' => true,
            ]);

            return $message->load(['sender', 'attachments']);
        });
    }
}
