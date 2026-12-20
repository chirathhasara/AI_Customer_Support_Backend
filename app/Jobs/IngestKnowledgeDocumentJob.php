<?php

namespace App\Jobs;

use App\Models\KnowledgeDocument;
use App\Services\KnowledgeDocumentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class IngestKnowledgeDocumentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30];

    public function __construct(
        public readonly int $documentId,
    ) {}

    public function handle(KnowledgeDocumentService $documentService): void
    {
        $document = KnowledgeDocument::find($this->documentId);

        if (! $document) {
            return;
        }

        $documentService->ingest($document);
    }
}
