<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_ai_drafts', function (Blueprint $table) {
            $table->json('citations')->nullable()->after('uncertainty_notes');
        });
    }

    public function down(): void
    {
        Schema::table('ticket_ai_drafts', function (Blueprint $table) {
            $table->dropColumn('citations');
        });
    }
};
