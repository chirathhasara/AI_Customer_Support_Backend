<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketAttachmentService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function store(
        Company $company,
        Ticket $ticket,
        User $uploader,
        UploadedFile $file,
        ?TicketMessage $message = null,
    ): TicketAttachment {
        $directory = "tenants/{$company->id}/tickets/{$ticket->id}";
        $path = $file->store($directory, 'local');

        $attachment = TicketAttachment::create([
            'company_id' => $company->id,
            'ticket_id' => $ticket->id,
            'ticket_message_id' => $message?->id,
            'uploaded_by' => $uploader->id,
            'original_name' => $file->getClientOriginalName(),
            'file_path' => $path,
            'mime_type' => $file->getClientMimeType() ?: 'application/octet-stream',
            'file_size' => $file->getSize() ?: 0,
        ]);

        $this->auditLogger->log($company, $uploader, 'ticket.attachment_uploaded', $ticket, [
            'attachment_id' => $attachment->id,
            'original_name' => $attachment->original_name,
        ]);

        return $attachment->load('uploader');
    }

    public function download(TicketAttachment $attachment): StreamedResponse
    {
        if (! Storage::disk('local')->exists($attachment->file_path)) {
            abort(404, 'Attachment file not found.');
        }

        return Storage::disk('local')->download(
            $attachment->file_path,
            $attachment->original_name,
            ['Content-Type' => $attachment->mime_type],
        );
    }
}
