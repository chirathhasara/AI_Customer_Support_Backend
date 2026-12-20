<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketAttachmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ticket_id' => $this->ticket_id,
            'ticket_message_id' => $this->ticket_message_id,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'file_size' => $this->file_size,
            'uploader' => new UserResource($this->whenLoaded('uploader')),
            'download_url' => url("/api/v1/tickets/{$this->ticket_id}/attachments/{$this->id}"),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
