<?php

namespace App\Ai\Rag;

use Laravel\Ai\Embeddings;

class EmbeddingService
{
    /**
     * Generate normalized embedding vectors for a list of text inputs.
     *
     * @param  list<string>  $texts
     * @return list<list<float>>
     */
    public function embedMany(array $texts): array
    {
        if ($texts === []) {
            return [];
        }

        $provider = (string) config('ai.default_for_embeddings', 'gemini');
        $model = (string) config('ai.default_embeddings_model', 'gemini-embedding-001');
        $dimensions = (int) config('ai.embedding_dimensions', 1536);

        $allEmbeddings = [];

        foreach (array_chunk($texts, 20) as $batch) {
            $response = Embeddings::for($batch)
                ->dimensions($dimensions)
                ->generate(provider: $provider, model: $model);

            foreach ($response->embeddings as $vector) {
                $allEmbeddings[] = array_map('floatval', $vector);
            }
        }

        return $allEmbeddings;
    }

    /**
     * @return list<float>
     */
    public function embedOne(string $text): array
    {
        $vectors = $this->embedMany([$text]);

        return $vectors[0] ?? [];
    }
}
