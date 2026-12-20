<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'company_id',
    'uploaded_by',
    'title',
    'original_name',
    'file_path',
    'mime_type',
    'file_size',
    'version',
    'status',
    'is_active',
    'chunk_count',
    'error_message',
    'indexed_at',
])]
class KnowledgeDocument extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'is_active' => 'boolean',
            'file_size' => 'integer',
            'version' => 'integer',
            'chunk_count' => 'integer',
            'indexed_at' => 'datetime',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentChunk::class, 'document_id')->orderBy('chunk_index');
    }
}
