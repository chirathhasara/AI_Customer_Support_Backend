<?php

namespace App\Ai\Rag;

use App\Enums\DocumentStatus;
use App\Models\Company;
use App\Models\DocumentChunk;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class KnowledgeRetriever
{
    public function __construct(
        private readonly EmbeddingService $embeddingService,
    ) {}

    /**
     * Search tenant-scoped active indexed documents by semantic similarity.
     *
     * @return list<array{
     *     chunk_id: int,
     *     document_id: int,
     *     document_title: string,
     *     version: int,
     *     chunk_index: int,
     *     similarity: float,
     *     chunk_text: string,
     *     excerpt: string
     * }>
     */
    public function search(Company $company, string $query, int $topK = 4, float $minScore = 0.25): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $queryVector = $this->embeddingService->embedOne($query);
        if ($queryVector === []) {
            return [];
        }

        if ($this->supportsNativePgvector()) {
            return $this->searchWithPgvector($company, $queryVector, $topK, $minScore);
        }

        return $this->searchInPhp($company, $queryVector, $topK, $minScore);
    }

    public function supportsNativePgvector(): bool
    {
        return DB::getDriverName() === 'pgsql'
            && Schema::hasColumn('document_chunks', 'embedding_vector');
    }

    /**
     * @param  list<float>  $queryVector
     * @return list<array<string, mixed>>
     */
    private function searchWithPgvector(Company $company, array $queryVector, int $topK, float $minScore): array
    {
        $vectorLiteral = '['.implode(',', $queryVector).']';

        $rows = DB::select(
            'SELECT c.id AS chunk_id, c.document_id, d.title AS document_title, d.version,
                    c.chunk_index, c.chunk_text,
                    1 - (c.embedding_vector <=> ?::vector) AS similarity
             FROM document_chunks c
             INNER JOIN knowledge_documents d ON d.id = c.document_id
             WHERE c.company_id = ?
               AND d.company_id = ?
               AND d.is_active = true
               AND d.status = ?
               AND c.embedding_vector IS NOT NULL
             ORDER BY c.embedding_vector <=> ?::vector ASC
             LIMIT ?',
            [$vectorLiteral, $company->id, $company->id, DocumentStatus::Indexed->value, $vectorLiteral, $topK],
        );

        $results = [];
        foreach ($rows as $row) {
            $score = round((float) $row->similarity, 4);
            if ($score < $minScore) {
                continue;
            }
            $results[] = [
                'chunk_id' => (int) $row->chunk_id,
                'document_id' => (int) $row->document_id,
                'document_title' => (string) $row->document_title,
                'version' => (int) $row->version,
                'chunk_index' => (int) $row->chunk_index,
                'similarity' => $score,
                'chunk_text' => (string) $row->chunk_text,
                'excerpt' => $this->makeExcerpt((string) $row->chunk_text),
            ];
        }

        return $results;
    }

    /**
     * Portable tenant-scoped exact cosine similarity (used on SQLite tests and PostgreSQL without pgvector).
     *
     * @param  list<float>  $queryVector
     * @return list<array<string, mixed>>
     */
    private function searchInPhp(Company $company, array $queryVector, int $topK, float $minScore): array
    {
        $chunks = DocumentChunk::query()
            ->select([
                'document_chunks.id',
                'document_chunks.document_id',
                'document_chunks.chunk_index',
                'document_chunks.chunk_text',
                'document_chunks.embedding',
                'knowledge_documents.title as document_title',
                'knowledge_documents.version as document_version',
            ])
            ->join('knowledge_documents', 'knowledge_documents.id', '=', 'document_chunks.document_id')
            ->where('document_chunks.company_id', $company->id)
            ->where('knowledge_documents.company_id', $company->id)
            ->where('knowledge_documents.is_active', true)
            ->where('knowledge_documents.status', DocumentStatus::Indexed->value)
            ->whereNotNull('document_chunks.embedding')
            ->get();

        $scored = [];
        foreach ($chunks as $chunk) {
            $vector = $chunk->embedding;
            if (! is_array($vector) || $vector === []) {
                continue;
            }

            $score = round($this->cosineSimilarity($queryVector, $vector), 4);
            if ($score < $minScore) {
                continue;
            }

            $scored[] = [
                'chunk_id' => (int) $chunk->id,
                'document_id' => (int) $chunk->document_id,
                'document_title' => (string) $chunk->document_title,
                'version' => (int) $chunk->document_version,
                'chunk_index' => (int) $chunk->chunk_index,
                'similarity' => $score,
                'chunk_text' => (string) $chunk->chunk_text,
                'excerpt' => $this->makeExcerpt((string) $chunk->chunk_text),
            ];
        }

        usort($scored, fn (array $a, array $b) => $b['similarity'] <=> $a['similarity']);

        return array_slice($scored, 0, $topK);
    }

    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    private function cosineSimilarity(array $a, array $b): float
    {
        $len = min(count($a), count($b));
        if ($len === 0) {
            return 0.0;
        }

        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        for ($i = 0; $i < $len; $i++) {
            $va = (float) $a[$i];
            $vb = (float) $b[$i];
            $dot += $va * $vb;
            $normA += $va * $va;
            $normB += $vb * $vb;
        }

        $denom = sqrt($normA) * sqrt($normB);

        return $denom > 0.0 ? ($dot / $denom) : 0.0;
    }

    private function makeExcerpt(string $text, int $maxLength = 220): string
    {
        $clean = preg_replace('/\s+/', ' ', trim($text)) ?? $text;
        if (mb_strlen($clean) <= $maxLength) {
            return $clean;
        }

        return rtrim(mb_substr($clean, 0, $maxLength)).'...';
    }
}
