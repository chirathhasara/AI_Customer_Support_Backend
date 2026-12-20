<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained('knowledge_documents')->cascadeOnDelete();
            $table->unsignedInteger('chunk_index');
            $table->text('chunk_text');
            $table->unsignedInteger('token_estimate')->default(0);
            $table->json('embedding')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'document_id']);
            $table->index(['document_id', 'chunk_index']);
        });

        // Automatically enable pgvector native column & HNSW index when PostgreSQL has pgvector installed
        if (DB::getDriverName() === 'pgsql') {
            $available = DB::select("SELECT 1 FROM pg_available_extensions WHERE name = 'vector'");
            if ($available !== []) {
                $dimensions = (int) config('ai.embedding_dimensions', 1536);
                DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
                DB::statement("ALTER TABLE document_chunks ADD COLUMN embedding_vector vector({$dimensions})");
                DB::statement('CREATE INDEX document_chunks_embedding_vector_hnsw_idx ON document_chunks USING hnsw (embedding_vector vector_cosine_ops)');
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_chunks');
    }
};
