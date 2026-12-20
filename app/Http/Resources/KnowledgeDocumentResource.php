<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KnowledgeDocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'title' => $this->title,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'file_size' => $this->file_size,
            'version' => $this->version,
            'status' => $this->status?->value ?? $this->status,
            'is_active' => (bool) $this->is_active,
            'chunk_count' => $this->chunk_count,
            'error_message' => $this->error_message,
            'uploader' => new UserResource($this->whenLoaded('uploader')),
            'chunks' => DocumentChunkResource::collection($this->whenLoaded('chunks')),
            'indexed_at' => $this->indexed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
