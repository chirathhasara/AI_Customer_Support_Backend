<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('auto_analyze_tickets')->default(true);
            $table->string('default_ai_model', 100)->default('gemini-2.5-flash');
            $table->decimal('escalation_confidence_threshold', 3, 2)->default(0.70);
            $table->boolean('email_notifications_enabled')->default(true);
            $table->unsignedInteger('monthly_ai_token_limit')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
