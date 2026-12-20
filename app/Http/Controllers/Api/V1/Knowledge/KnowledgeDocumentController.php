<?php

namespace App\Http\Controllers\Api\V1\Knowledge;

use App\Ai\Rag\KnowledgeRetriever;
use App\Http\Controllers\Controller;
use App\Http\Requests\Knowledge\SearchKnowledgeBaseRequest;
use App\Http\Requests\Knowledge\StoreKnowledgeDocumentRequest;
use App\Http\Requests\Knowledge\UpdateKnowledgeDocumentRequest;
use App\Http\Resources\KnowledgeDocumentResource;
use App\Models\KnowledgeDocument;
use App\Services\KnowledgeDocumentService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class KnowledgeDocumentController extends Controller
{
    public function __construct(
        private readonly KnowledgeDocumentService $documentService,
        private readonly KnowledgeRetriever $retriever,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        $documents = $this->documentService->list($this->tenantContext->company());

        return KnowledgeDocumentResource::collection($documents);
    }

    public function store(StoreKnowledgeDocumentRequest $request): JsonResponse
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageCategories', $company);

        $document = $this->documentService->upload(
            $company,
            $request->user(),
            $request->file('file'),
            $request->validated('title'),
        );

        return (new KnowledgeDocumentResource($document))
            ->response()
            ->setStatusCode(201);
    }

    public function show(KnowledgeDocument $document): KnowledgeDocumentResource
    {
        $company = $this->tenantContext->company();
        if ($document->company_id !== $company->id) {
            abort(404);
        }

        return new KnowledgeDocumentResource(
            $document->load(['uploader', 'chunks' => fn ($q) => $q->limit(25)]),
        );
    }

    public function update(UpdateKnowledgeDocumentRequest $request, KnowledgeDocument $document): KnowledgeDocumentResource
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageCategories', $company);

        $updated = $this->documentService->update($company, $document, $request->user(), $request->validated());

        return new KnowledgeDocumentResource($updated);
    }

    public function reindex(Request $request, KnowledgeDocument $document): KnowledgeDocumentResource
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageCategories', $company);

        $updated = $this->documentService->reindex($company, $document, $request->user());

        return new KnowledgeDocumentResource($updated);
    }

    public function destroy(Request $request, KnowledgeDocument $document): JsonResponse
    {
        $company = $this->tenantContext->company();
        Gate::authorize('manageCategories', $company);

        $this->documentService->delete($company, $document, $request->user());

        return response()->json(['message' => 'Knowledge document deleted.']);
    }

    public function search(SearchKnowledgeBaseRequest $request): JsonResponse
    {
        $results = $this->retriever->search(
            $this->tenantContext->company(),
            $request->validated('query'),
            (int) ($request->validated('top_k') ?? 4),
            minScore: 0.1,
        );

        return response()->json([
            'data' => $results,
            'driver' => $this->retriever->supportsNativePgvector() ? 'pgvector' : 'cosine_php',
        ]);
    }
}
