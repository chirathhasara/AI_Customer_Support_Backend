<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_ai_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('execution_id')->nullable()->constrained('agent_executions')->nullOnDelete();
            $table->string('intent', 120);
            $table->foreignId('suggested_category_id')->nullable()->constrained('ticket_categories')->nullOnDelete();
            $table->string('suggested_category_name', 120)->nullable();
            $table->string('suggested_priority', 24)->nullable();
            $table->text('summary');
            $table->json('extracted_entities')->nullable();
            $table->decimal('confidence', 4, 3)->nullable();
            $table->boolean('needs_human_review')->default(true);
            $table->string('review_reason')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'ticket_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_ai_analyses');
    }
};
