<?php

namespace App\Ai\Tools;

use App\Ai\Rag\KnowledgeRetriever;
use App\Ai\Tools\Concerns\LogsToolCalls;
use App\Models\AgentExecution;
use App\Models\Company;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SearchKnowledgeBaseTool implements Tool
{
    use LogsToolCalls;

    public function __construct(
        private readonly Company $company,
        private readonly AgentExecution $execution,
        private readonly KnowledgeRetriever $retriever,
    ) {}

    public function description(): Stringable|string
    {
        return 'Search approved tenant-scoped company documentation and troubleshooting guides.';
    }

    public function handle(Request $request): Stringable|string
    {
        $query = (string) ($request['query'] ?? '');

        return $this->recordToolCall(
            $this->company,
            $this->execution,
            'searchKnowledgeBase',
            ['query' => $query],
            fn () => ['results' => $this->retriever->search($this->company, $query, topK: 3)],
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Search query for company documentation.')->required(),
        ];
    }
}
