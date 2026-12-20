<?php

namespace App\Services;

use App\Ai\Rag\DocumentTextExtractor;
use App\Ai\Rag\EmbeddingService;
use App\Ai\Rag\KnowledgeRetriever;
use App\Ai\Rag\TextChunker;
use App\Enums\DocumentStatus;
use App\Jobs\IngestKnowledgeDocumentJob;
use App\Models\Company;
use App\Models\DocumentChunk;
use App\Models\KnowledgeDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class KnowledgeDocumentService
{
    public function __construct(
        private readonly DocumentTextExtractor $extractor,
        private readonly TextChunker $chunker,
        private readonly EmbeddingService $embeddingService,
        private readonly KnowledgeRetriever $retriever,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return Collection<int, KnowledgeDocument>
     */
    public function list(Company $company): Collection
    {
        return KnowledgeDocument::forCompany($company)
            ->with('uploader')
            ->latest()
            ->get();
    }

    public function upload(Company $company, User $actor, UploadedFile $file, ?string $title = null): KnowledgeDocument
    {
        $directory = "tenants/{$company->id}/knowledge";
        $path = $file->store($directory, 'local');

        $resolvedTitle = trim((string) $title) !== ''
            ? trim((string) $title)
            : pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

        $document = KnowledgeDocument::create([
            'company_id' => $company->id,
            'uploaded_by' => $actor->id,
            'title' => $resolvedTitle,
            'original_name' => $file->getClientOriginalName(),
            'file_path' => $path,
            'mime_type' => $file->getClientMimeType() ?: 'application/octet-stream',
            'file_size' => $file->getSize() ?: 0,
            'version' => 1,
            'status' => DocumentStatus::Pending,
            'is_active' => true,
        ]);

        $this->auditLogger->log($company, $actor, 'knowledge.uploaded', $document, [
            'title' => $document->title,
            'original_name' => $document->original_name,
        ]);

        if (config('ai.ingest_sync', true)) {
            $document = $this->ingest($document);
        } else {
            IngestKnowledgeDocumentJob::dispatch($document->id);
        }

        return $document->fresh('uploader');
    }

    public function ingest(KnowledgeDocument $document): KnowledgeDocument
    {
        $document->update([
            'status' => DocumentStatus::Processing,
            'error_message' => null,
        ]);

        try {
            $text = $this->extractor->extract($document->file_path, $document->original_name);
            $chunks = $this->chunker->chunk($text);

            if ($chunks === []) {
                throw new \RuntimeException('Document did not produce any text chunks.');
            }

            $vectors = $this->embeddingService->embedMany(
                array_map(fn (array $c) => $c['text'], $chunks),
            );

            $usePgvector = $this->retriever->supportsNativePgvector();

            DB::transaction(function () use ($document, $chunks, $vectors, $usePgvector) {
                $document->chunks()->delete();

                foreach ($chunks as $i => $chunk) {
                    $vector = $vectors[$i] ?? [];

                    $record = DocumentChunk::create([
                        'company_id' => $document->company_id,
                        'document_id' => $document->id,
                        'chunk_index' => $chunk['index'],
                        'chunk_text' => $chunk['text'],
                        'token_estimate' => $chunk['token_estimate'],
                        'embedding' => $vector,
                        'metadata' => [
                            'title' => $document->title,
                            'version' => $document->version,
                            'original_name' => $document->original_name,
                        ],
                    ]);

                    if ($usePgvector && $vector !== []) {
                        $literal = '['.implode(',', $vector).']';
                        DB::update(
                            'UPDATE document_chunks SET embedding_vector = ?::vector WHERE id = ?',
                            [$literal, $record->id],
                        );
                    }
                }

                $document->update([
                    'status' => DocumentStatus::Indexed,
                    'chunk_count' => count($chunks),
                    'indexed_at' => now(),
                    'error_message' => null,
                ]);
            });
        } catch (Throwable $e) {
            $document->update([
                'status' => DocumentStatus::Failed,
                'error_message' => mb_substr($e->getMessage(), 0, 2000),
            ]);
        }

        return $document->fresh('uploader');
    }

    /**
     * @param  array{title?: string, is_active?: bool}  $data
     */
    public function update(Company $company, KnowledgeDocument $document, User $actor, array $data): KnowledgeDocument
    {
        if ($document->company_id !== $company->id) {
            abort(404);
        }

        $document->update($data);

        $this->auditLogger->log($company, $actor, 'knowledge.updated', $document, [
            'title' => $document->title,
            'is_active' => $document->is_active,
        ]);

        return $document->fresh('uploader');
    }

    public function reindex(Company $company, KnowledgeDocument $document, User $actor): KnowledgeDocument
    {
        if ($document->company_id !== $company->id) {
            abort(404);
        }

        $document->update([
            'version' => $document->version + 1,
            'status' => DocumentStatus::Pending,
            'error_message' => null,
        ]);

        $this->auditLogger->log($company, $actor, 'knowledge.reindexed', $document, [
            'version' => $document->version,
        ]);

        if (config('ai.ingest_sync', true)) {
            return $this->ingest($document);
        }

        IngestKnowledgeDocumentJob::dispatch($document->id);

        return $document->fresh('uploader');
    }

    public function delete(Company $company, KnowledgeDocument $document, User $actor): void
    {
        if ($document->company_id !== $company->id) {
            abort(404);
        }

        $title = $document->title;
        $filePath = $document->file_path;

        $document->delete();

        if (Storage::disk('local')->exists($filePath)) {
            Storage::disk('local')->delete($filePath);
        }

        $this->auditLogger->log($company, $actor, 'knowledge.deleted', null, [
            'document_id' => $document->id,
            'title' => $title,
        ]);
    }
}
