<?php

namespace App\Notifications;

use App\Models\Escalation;
use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TicketEscalatedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Ticket $ticket,
        public readonly Escalation $escalation,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("[ESCALATED {$this->ticket->ticket_number}] {$this->ticket->subject}")
            ->greeting("Hi {$notifiable->name},")
            ->line("Ticket {$this->ticket->ticket_number} has been escalated for human review.")
            ->line("Reason: {$this->escalation->reason}")
            ->when($this->escalation->details, fn (MailMessage $mail) => $mail->line($this->escalation->details));
    }
}
